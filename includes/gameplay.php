<?php
declare(strict_types=1);

const TEAM_NAMES = ['Red', 'Blue', 'Yellow', 'Green', 'Purple', 'Orange'];
const STREAK_BONUS_STEP = 100;
const STREAK_BONUS_CAP = 5;

/** Letters of the correct answer(s), sorted, e.g. "b" or "ac". */
function question_correct_letters(array $q): string
{
    $set = (string) ($q['correct_set'] ?? '');
    if ($set === '') {
        $set = (string) ($q['correct_option'] ?? '');
    }
    $letters = array_unique(str_split($set));
    sort($letters);
    return implode('', $letters);
}

/** Option letters a question actually offers (true/false has only two). */
function question_valid_letters(array $q): array
{
    return ($q['type'] ?? 'mcq') === 'tf' ? ['a', 'b'] : ['a', 'b', 'c', 'd'];
}

/** Cleans a student's selection; null if it is not valid for this question type. */
function normalize_selection(string $raw, array $q): ?string
{
    $letters = array_unique(str_split(strtolower(trim($raw))));
    sort($letters);
    if (!$letters || array_diff($letters, question_valid_letters($q))) {
        return null;
    }
    if (($q['type'] ?? 'mcq') !== 'multi' && count($letters) !== 1) {
        return null;
    }
    return implode('', $letters);
}

function streak_bonus(int $streakBefore): int
{
    return min($streakBefore, STREAK_BONUS_CAP) * STREAK_BONUS_STEP;
}

/** Seconds since the current question started; frozen while the host has paused the game. */
function game_elapsed(array $game): float
{
    if (empty($game['question_started_at'])) {
        return 0.0;
    }
    $until = !empty($game['paused_at']) ? strtotime($game['paused_at']) : microtime(true);
    return max(0.0, $until - strtotime($game['question_started_at']));
}

/** Seconds of "Get ready!" shown before each question's timer starts. */
const QUESTION_LEAD_IN = 4;

/** Games are timed unless the host chose "No timer" (older games and a not-yet-updated database count as timed). */
function game_is_timed(array $game): bool
{
    return (int) ($game['timed'] ?? 1) === 1;
}

/** Start time to store for a question that is being shown now (a timed game starts its timer after the lead-in). */
function question_start_time(bool $timed = true): string
{
    return date('Y-m-d H:i:s', time() + ($timed ? QUESTION_LEAD_IN : 0));
}

/** Seconds still left of the "Get ready!" countdown for the current question (0 once the timer is running). */
function game_lead_in(array $game): float
{
    if (empty($game['question_started_at']) || !game_is_timed($game)) {
        return 0.0;
    }
    $now = !empty($game['paused_at']) ? strtotime($game['paused_at']) : microtime(true);
    return max(0.0, strtotime($game['question_started_at']) - $now);
}

/** Adds rank (1-based, ties share a rank) to players already sorted by score. */
function add_ranks(array $players): array
{
    $rank = 0;
    $prev = null;
    foreach ($players as $i => &$p) {
        if ($prev === null || (int) $p['score'] !== $prev) {
            $rank = $i + 1;
        }
        $p['rank'] = $rank;
        $prev = (int) $p['score'];
    }
    return $players;
}

/** Team leaderboard, best average score first. */
function team_standings(PDO $pdo, int $gameId, int $teamCount): array
{
    if ($teamCount < 1) {
        return [];
    }
    $stmt = $pdo->prepare('SELECT team, COUNT(*) AS members, COALESCE(SUM(score), 0) AS total FROM players WHERE game_id = ? AND team IS NOT NULL GROUP BY team');
    $stmt->execute([$gameId]);
    $by = [];
    foreach ($stmt->fetchAll() as $row) {
        $by[(int) $row['team']] = $row;
    }
    $out = [];
    for ($t = 1; $t <= $teamCount; $t++) {
        $members = (int) ($by[$t]['members'] ?? 0);
        $total = (int) ($by[$t]['total'] ?? 0);
        $out[] = [
            'team' => $t,
            'name' => TEAM_NAMES[$t - 1],
            'members' => $members,
            'total' => $total,
            'avg' => $members > 0 ? (int) round($total / $members) : 0,
        ];
    }
    usort($out, fn($a, $b) => [$b['avg'], $b['total']] <=> [$a['avg'], $a['total']]);
    return $out;
}

/** Smallest team gets the next player, so teams stay balanced. */
function pick_team(PDO $pdo, int $gameId, int $teamCount): ?int
{
    if ($teamCount < 1) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT team, COUNT(*) FROM players WHERE game_id = ? AND team IS NOT NULL GROUP BY team');
    $stmt->execute([$gameId]);
    $counts = array_fill(1, $teamCount, 0);
    foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$team, $n]) {
        if (isset($counts[(int) $team])) {
            $counts[(int) $team] = (int) $n;
        }
    }
    asort($counts);
    return (int) array_key_first($counts);
}

/** Badges earned in one game: map of player id => list of badge labels. */
function compute_game_badges(PDO $pdo, int $gameId): array
{
    $stmt = $pdo->prepare('SELECT * FROM games WHERE id = ?');
    $stmt->execute([$gameId]);
    $gameRow = $stmt->fetch() ?: [];
    $quizId = (int) ($gameRow['quiz_id'] ?? 0);
    $timed = game_is_timed($gameRow);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE quiz_id = ?');
    $stmt->execute([$quizId]);
    $qCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        'SELECT p.id, p.score, p.best_streak, COUNT(a.id) AS answered, COALESCE(SUM(a.is_correct), 0) AS correct,
                AVG(CASE WHEN a.is_correct = 1 THEN a.answer_time_ms END) AS avg_ms
         FROM players p LEFT JOIN answers a ON a.player_id = p.id
         WHERE p.game_id = ? GROUP BY p.id ORDER BY p.score DESC, p.id ASC'
    );
    $stmt->execute([$gameId]);
    $rows = $stmt->fetchAll();

    $badges = [];
    foreach ($rows as $r) {
        $badges[(int) $r['id']] = [];
    }
    if ($rows && (int) $rows[0]['score'] > 0) {
        $badges[(int) $rows[0]['id']][] = 'Champion';
    }

    $fastest = null;
    foreach ($rows as $r) {
        if ($r['avg_ms'] !== null && (int) $r['correct'] >= min(3, max(1, $qCount))) {
            if ($fastest === null || (float) $r['avg_ms'] < (float) $fastest['avg_ms']) {
                $fastest = $r;
            }
        }
    }
    if ($timed && $fastest && count($rows) >= 2) {
        $badges[(int) $fastest['id']][] = 'Speedster';
    }

    foreach ($rows as $r) {
        $id = (int) $r['id'];
        if ((int) $r['best_streak'] >= 3) {
            $badges[$id][] = 'On fire x' . (int) $r['best_streak'];
        }
        if ($qCount >= 3 && (int) $r['correct'] === $qCount && (int) $r['answered'] === $qCount) {
            $badges[$id][] = 'Sharpshooter';
        }
    }
    return $badges;
}

// Cute built-in avatars; the artwork lives in assets/avatars.js and must list the same keys in the same order.
const AVATAR_KEYS = ['cat', 'dog', 'panda', 'bunny', 'fox', 'bear', 'frog', 'owl', 'penguin', 'koala', 'lion', 'pig',
    'chick', 'monkey', 'unicorn', 'dino', 'robot', 'alien', 'ghost', 'hamster', 'octopus', 'whale', 'tiger', 'sheep'];

function avatar_valid($key): bool
{
    return is_string($key) && in_array($key, AVATAR_KEYS, true);
}

function avatar_random(): string
{
    return AVATAR_KEYS[array_rand(AVATAR_KEYS)];
}

/** The stored avatar, or a stable one derived from the id for people who joined before avatars existed. */
function avatar_or_default($key, int $id): string
{
    return avatar_valid($key) ? $key : AVATAR_KEYS[$id % count(AVATAR_KEYS)];
}
