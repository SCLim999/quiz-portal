<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin('../admin/login.php');
$pdo = get_pdo();

$quizId = (int) ($_POST['quiz_id'] ?? 0);
$stmt = $pdo->prepare('SELECT id FROM quizzes WHERE id = ?');
$stmt->execute([$quizId]);
if (!$stmt->fetch()) {
    http_response_code(404);
    die('Quiz not found.');
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE quiz_id = ?');
$stmt->execute([$quizId]);
if ((int) $stmt->fetchColumn() === 0) {
    http_response_code(400);
    die('This quiz has no questions yet.');
}

$pin = generate_unique_pin($pdo);
$requireId = !empty($_POST['require_id']) ? 1 : 0;
$teamCount = max(0, min(6, (int) ($_POST['team_count'] ?? 0)));
if ($teamCount === 1) {
    $teamCount = 2;
}
$timed = ($_POST['timed'] ?? '1') === '0' ? 0 : 1;
$stmt = $pdo->prepare("INSERT INTO games (quiz_id, pin, status, current_question_index, require_id, team_count, timed) VALUES (?, ?, 'lobby', -1, ?, ?, ?)");
$stmt->execute([$quizId, $pin, $requireId, $teamCount, $timed]);
$gameId = (int) $pdo->lastInsertId();

header('Location: ../host/play.php?game=' . $gameId);
exit;
