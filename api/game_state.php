<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/gameplay.php';

$pdo = get_pdo();
$gameId = (int) ($_GET['game'] ?? 0);
if (!$gameId) {
    json_error('game is required');
}

$stmt = $pdo->prepare('SELECT * FROM games WHERE id = ?');
$stmt->execute([$gameId]);
$game = $stmt->fetch();
if (!$game) {
    json_error('Game not found', 404);
}

$isHost = !empty($_SESSION['admin_id']);
$isPlayer = !empty($_SESSION['player_id']) && !empty($_SESSION['player_game_id'])
    && (int) $_SESSION['player_game_id'] === $gameId;

if (!$isHost && !$isPlayer) {
    json_error('Not authorized', 403);
}

$stmt = $pdo->prepare('SELECT id, nickname, score, team, streak, avatar FROM players WHERE game_id = ? ORDER BY score DESC, id ASC');
$stmt->execute([$gameId]);
$players = add_ranks($stmt->fetchAll());

$myId = $isPlayer ? (int) $_SESSION['player_id'] : 0;
$me = null;
$meIndex = null;
foreach ($players as $i => $p) {
    if ((int) $p['id'] === $myId) {
        $me = $p;
        $meIndex = $i;
    }
}
if ($isPlayer && !$isHost && $me === null) {
    unset($_SESSION['player_id'], $_SESSION['player_game_id']);
    json_error('You were removed from this game by the host.', 403);
}

$stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index');
$stmt->execute([$game['quiz_id']]);
$questions = $stmt->fetchAll();
$totalQuestions = count($questions);
$teamCount = (int) $game['team_count'];
$status = $game['status'];

$response = [
    'status' => $status,
    'pin' => $game['pin'],
    'current_question_index' => (int) $game['current_question_index'],
    'total_questions' => $totalQuestions,
    'require_id' => (int) $game['require_id'] === 1,
    'timed' => game_is_timed($game),
    'team_count' => $teamCount,
    'locked' => (int) $game['locked'] === 1,
    'paused' => !empty($game['paused_at']),
];

$showBoard = in_array($status, ['lobby', 'leaderboard', 'ended'], true);
if ($isHost || $showBoard) {
    $response['players'] = array_map(fn($p) => [
        'id' => (int) $p['id'],
        'nickname' => $p['nickname'],
        'score' => (int) $p['score'],
        'rank' => (int) $p['rank'],
        'team' => $p['team'] !== null ? (int) $p['team'] : null,
        'streak' => (int) $p['streak'],
        'avatar' => avatar_or_default($p['avatar'], (int) $p['id']),
    ], $players);
}
if ($teamCount > 0 && ($isHost || $showBoard)) {
    $response['teams'] = team_standings($pdo, $gameId, $teamCount);
}
if ($status === 'ended') {
    $response['badges'] = (object) compute_game_badges($pdo, $gameId);
}

$idx = (int) $game['current_question_index'];
if (in_array($status, ['question', 'reveal'], true) && $idx >= 0 && $idx < $totalQuestions) {
    $q = $questions[$idx];
    // A no-timer game never runs out of time; clients are told the full limit and hide the timer.
    $remaining = game_is_timed($game) ? max(0.0, (float) $q['time_limit_seconds'] - game_elapsed($game)) : (float) $q['time_limit_seconds'];
    $type = $q['type'] ?? 'mcq';

    $payload = [
        'id' => (int) $q['id'],
        'type' => $type,
        'image_url' => $q['image_url'] ?: null,
        'question_text' => $q['question_text'],
        'option_a' => $q['option_a'],
        'option_b' => $q['option_b'],
        'option_c' => $q['option_c'],
        'option_d' => $q['option_d'],
        'time_limit_seconds' => (int) $q['time_limit_seconds'],
        'remaining_seconds' => round($remaining, 1),
        'starts_in' => $status === 'question' ? round(game_lead_in($game), 1) : 0,
    ];

    if ($status === 'reveal') {
        $correct = question_correct_letters($q);
        $payload['correct_set'] = $correct;
        $payload['correct_option'] = $correct[0] ?? 'a';
        $payload['explanation'] = ($q['explanation'] ?? '') !== '' ? $q['explanation'] : null;
        $stmt = $pdo->prepare('SELECT selected_option FROM answers WHERE game_id = ? AND question_id = ?');
        $stmt->execute([$gameId, $q['id']]);
        $dist = ['a' => 0, 'b' => 0, 'c' => 0, 'd' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $sel) {
            foreach (str_split((string) $sel) as $letter) {
                if (isset($dist[$letter])) {
                    $dist[$letter]++;
                }
            }
        }
        $payload['answer_distribution'] = $dist;
    }
    $response['question'] = $payload;

    if ($isHost) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM answers WHERE game_id = ? AND question_id = ?');
        $stmt->execute([$gameId, $q['id']]);
        $response['answered_count'] = (int) $stmt->fetchColumn();
        $response['player_count'] = count($players);
    }

    if ($isPlayer) {
        $stmt = $pdo->prepare('SELECT * FROM answers WHERE player_id = ? AND question_id = ?');
        $stmt->execute([$myId, $q['id']]);
        $mine = $stmt->fetch();
        $response['my_answer'] = $mine ? [
            'selected_option' => $mine['selected_option'],
            'is_correct' => $status === 'reveal' ? (bool) $mine['is_correct'] : null,
            'points_awarded' => $status === 'reveal' ? (int) $mine['points_awarded'] : null,
            'bonus_points' => $status === 'reveal' ? (int) $mine['bonus_points'] : null,
        ] : null;
    }
}

if ($isPlayer && $me !== null) {
    $info = [
        'id' => (int) $me['id'],
        'nickname' => $me['nickname'],
        'score' => (int) $me['score'],
        'team' => $me['team'] !== null ? (int) $me['team'] : null,
        'team_name' => $me['team'] !== null ? TEAM_NAMES[(int) $me['team'] - 1] : null,
        'streak' => (int) $me['streak'],
        'avatar' => avatar_or_default($me['avatar'], (int) $me['id']),
    ];
    if (in_array($status, ['reveal', 'leaderboard', 'ended'], true)) {
        $info['rank'] = (int) $me['rank'];
        $info['total_players'] = count($players);
        if ($meIndex > 0) {
            $ahead = $players[$meIndex - 1];
            $info['behind_points'] = max(0, (int) $ahead['score'] - (int) $me['score']);
            $info['ahead_name'] = $ahead['nickname'];
        }
    }
    $response['me'] = $info;
}

json_response($response);
