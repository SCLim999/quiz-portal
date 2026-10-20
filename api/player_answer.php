<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/gameplay.php';

$pdo = get_pdo();
if (empty($_SESSION['player_id']) || empty($_SESSION['player_game_id'])) {
    json_error('Not authorized', 401);
}

$playerId = (int) $_SESSION['player_id'];
$gameId = (int) $_SESSION['player_game_id'];

$stmt = $pdo->prepare('SELECT * FROM games WHERE id = ?');
$stmt->execute([$gameId]);
$game = $stmt->fetch();
if (!$game || $game['status'] !== 'question') {
    json_error('No question is currently active.');
}
if (!empty($game['paused_at'])) {
    json_error('The game is paused.');
}

if (game_lead_in($game) > 0.3) {
    json_error('Get ready: the question has not started yet.');
}

$stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index');
$stmt->execute([$game['quiz_id']]);
$questions = $stmt->fetchAll();
$idx = (int) $game['current_question_index'];
if ($idx < 0 || $idx >= count($questions)) {
    json_error('No question is currently active.');
}
$q = $questions[$idx];

$selected = normalize_selection((string) ($_POST['selected_option'] ?? ''), $q);
if ($selected === null) {
    json_error('Invalid answer.');
}

$stmt = $pdo->prepare('SELECT id FROM answers WHERE player_id = ? AND question_id = ?');
$stmt->execute([$playerId, $q['id']]);
if ($stmt->fetch()) {
    json_error('You already answered this question.');
}

$elapsed = $game['question_started_at'] ? game_elapsed($game) : (float) $q['time_limit_seconds'];
// 2s grace covers network delay and the start time being stored in whole seconds.
$timed = game_is_timed($game);
if ($timed && $elapsed > (float) $q['time_limit_seconds'] + 2.0) {
    json_error('Time is up for this question.');
}
$elapsed = max(0.0, min($elapsed, $timed ? (float) $q['time_limit_seconds'] : 3600.0));
$isCorrect = $selected === question_correct_letters($q);

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('SELECT streak, best_streak FROM players WHERE id = ? FOR UPDATE');
    $stmt->execute([$playerId]);
    $player = $stmt->fetch();
    if (!$player) {
        throw new RuntimeException('Player not found');
    }

    // No-timer games pay a flat 1000 for a correct answer (no speed bonus); the streak bonus still applies.
    $base = $timed ? calculate_points($isCorrect, (int) $q['time_limit_seconds'], $elapsed) : ($isCorrect ? 1000 : 0);
    $bonus = $isCorrect ? streak_bonus((int) $player['streak']) : 0;
    $points = $base + $bonus;
    $newStreak = $isCorrect ? (int) $player['streak'] + 1 : 0;

    $pdo->prepare(
        'INSERT INTO answers (game_id, player_id, question_id, selected_option, is_correct, answer_time_ms, points_awarded, bonus_points)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$gameId, $playerId, $q['id'], $selected, $isCorrect ? 1 : 0, (int) round($elapsed * 1000), $points, $bonus]);

    $pdo->prepare('UPDATE players SET score = score + ?, streak = ?, best_streak = GREATEST(best_streak, ?) WHERE id = ?')
        ->execute([$points, $newStreak, $newStreak, $playerId]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error('Failed to record answer', 500);
}

json_response(['success' => true, 'locked_in' => true]);
