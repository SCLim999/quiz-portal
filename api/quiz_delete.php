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

// Deleting a quiz also deletes its games, so refuse while a recent game of it is still open.
$stmt = $pdo->prepare("SELECT COUNT(*) FROM games WHERE quiz_id = ? AND status != 'ended' AND created_at > (NOW() - INTERVAL 2 DAY)");
$stmt->execute([$quizId]);
if ((int) $stmt->fetchColumn() > 0) {
    json_error('A game of this quiz is still in progress. End it first (under Games in progress), then delete the quiz.', 409);
}

$stmt = $pdo->prepare('DELETE FROM quizzes WHERE id = ?');
$stmt->execute([$quizId]);
if ($stmt->rowCount() === 0) {
    json_error('That quiz no longer exists.', 404);
}

json_response(['success' => true]);
