<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/tests.php';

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

$passMark = max(1, min(100, (int) ($_POST['pass_mark'] ?? 50)));
$requireId = !empty($_POST['require_id']) ? 1 : 0;
$code = test_generate_code($pdo);

$pdo->prepare('INSERT INTO tests (quiz_id, code, require_id, pass_mark) VALUES (?, ?, ?, ?)')->execute([$quizId, $code, $requireId, $passMark]);

header('Location: ../admin/test_results.php?id=' . (int) $pdo->lastInsertId() . '&new=1');
exit;
