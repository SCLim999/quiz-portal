<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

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

$stmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE quiz_id = ?');
$stmt->execute([$game['quiz_id']]);
$totalQuestions = (int) $stmt->fetchColumn();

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

$questionStartedAt = $newStatus === 'question' ? date('Y-m-d H:i:s') : $game['question_started_at'];
$stmt = $pdo->prepare('UPDATE games SET status = ?, current_question_index = ?, question_started_at = ? WHERE id = ?');
$stmt->execute([$newStatus, $newIndex, $questionStartedAt, $gameId]);

json_response(['success' => true, 'status' => $newStatus]);
