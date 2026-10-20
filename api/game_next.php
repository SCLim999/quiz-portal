<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/gameplay.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$pdo = get_pdo();
$gameId = (int) ($_POST['game_id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM games WHERE id = ?');
$stmt->execute([$gameId]);
$game = $stmt->fetch();
if (!$game) {
    json_error('Game not found', 404);
}

$stmt = $pdo->prepare('SELECT id FROM questions WHERE quiz_id = ? ORDER BY order_index');
$stmt->execute([$game['quiz_id']]);
$questionIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
$totalQuestions = count($questionIds);

$newIndex = (int) $game['current_question_index'];
switch ($game['status']) {
    case 'lobby':
        $newStatus = 'question';
        $newIndex = 0;
        break;
    case 'question':
        $newStatus = 'reveal';
        break;
    case 'reveal':
        $newStatus = 'leaderboard';
        break;
    case 'leaderboard':
        if ($newIndex + 1 >= $totalQuestions) {
            $newStatus = 'ended';
        } else {
            $newStatus = 'question';
            $newIndex++;
        }
        break;
    default:
        json_error('Game has already ended');
}

// Students who did not answer lose their streak when the question closes.
if ($game['status'] === 'question' && isset($questionIds[$newIndex])) {
    $pdo->prepare(
        'UPDATE players SET streak = 0 WHERE game_id = ?
         AND id NOT IN (SELECT player_id FROM answers WHERE game_id = ? AND question_id = ?)'
    )->execute([$gameId, $gameId, $questionIds[$newIndex]]);
}

$questionStartedAt = $newStatus === 'question' ? question_start_time(game_is_timed($game)) : $game['question_started_at'];
$stmt = $pdo->prepare('UPDATE games SET status = ?, current_question_index = ?, question_started_at = ?, paused_at = NULL WHERE id = ?');
$stmt->execute([$newStatus, $newIndex, $questionStartedAt, $gameId]);

json_response(['success' => true, 'status' => $newStatus]);
