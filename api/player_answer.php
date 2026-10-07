<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = get_pdo();
if (empty($_SESSION['player_id']) || empty($_SESSION['player_game_id'])) {
    json_error('Not authorized', 401);
}

$playerId = (int) $_SESSION['player_id'];
$gameId = (int) $_SESSION['player_game_id'];
$selected = (string) ($_POST['selected_option'] ?? '');
if (!in_array($selected, ['a', 'b', 'c', 'd'], true)) {
    json_error('Invalid option');
}

$stmt = $pdo->prepare('SELECT * FROM games WHERE id = ?');
$stmt->execute([$gameId]);
$game = $stmt->fetch();
if (!$game || $game['status'] !== 'question') {
    json_error('No question is currently active.');
}

$stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index');
$stmt->execute([$game['quiz_id']]);
$questions = $stmt->fetchAll();
$idx = (int) $game['current_question_index'];
if ($idx < 0 || $idx >= count($questions)) {
    json_error('No question is currently active.');
}
$q = $questions[$idx];

$stmt = $pdo->prepare('SELECT id FROM answers WHERE player_id = ? AND question_id = ?');
$stmt->execute([$playerId, $q['id']]);
if ($stmt->fetch()) {
    json_error('You already answered this question.');
}

$elapsed = $game['question_started_at'] ? (microtime(true) - strtotime($game['question_started_at'])) : (float) $q['time_limit_seconds'];
// 2s grace covers network delay and the start time being stored in whole seconds.
if ($elapsed > (float) $q['time_limit_seconds'] + 2.0) {
    json_error('Time is up for this question.');
}
$elapsed = max(0.0, min($elapsed, (float) $q['time_limit_seconds']));
$isCorrect = $selected === $q['correct_option'];
$points = calculate_points($isCorrect, (int) $q['time_limit_seconds'], $elapsed);

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare(
        'INSERT INTO answers (game_id, player_id, question_id, selected_option, is_correct, answer_time_ms, points_awarded)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$gameId, $playerId, $q['id'], $selected, $isCorrect ? 1 : 0, (int) round($elapsed * 1000), $points]);
    if ($points > 0) {
        $pdo->prepare('UPDATE players SET score = score + ? WHERE id = ?')->execute([$points, $playerId]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error('Failed to record answer', 500);
}

json_response(['success' => true, 'locked_in' => true]);
