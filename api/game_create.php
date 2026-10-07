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
$stmt = $pdo->prepare("INSERT INTO games (quiz_id, pin, status, current_question_index, require_id) VALUES (?, ?, 'lobby', -1, ?)");
$stmt->execute([$quizId, $pin, $requireId]);
$gameId = (int) $pdo->lastInsertId();

header('Location: ../host/play.php?game=' . $gameId);
exit;
