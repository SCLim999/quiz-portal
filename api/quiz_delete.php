<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$pdo = get_pdo();
$input = json_decode(file_get_contents('php://input'), true);
$quizId = (int) ($input['quiz_id'] ?? 0);
if (!$quizId) {
    json_error('quiz_id is required');
}

$stmt = $pdo->prepare('DELETE FROM quizzes WHERE id = ?');
$stmt->execute([$quizId]);

json_response(['success' => true]);
