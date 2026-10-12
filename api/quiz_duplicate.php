<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$pdo = get_pdo();
$input = json_decode(file_get_contents('php://input'), true);
$quizId = (int) ($input['quiz_id'] ?? 0);

$stmt = $pdo->prepare('SELECT title FROM quizzes WHERE id = ?');
$stmt->execute([$quizId]);
$title = $stmt->fetchColumn();
if ($title === false) {
    json_error('Quiz not found', 404);
}

$pdo->beginTransaction();
try {
    $pdo->prepare('INSERT INTO quizzes (title, created_by) VALUES (?, ?)')
        ->execute([mb_substr('Copy of ' . $title, 0, 150), (int) $_SESSION['admin_id']]);
    $newId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO questions (quiz_id, type, question_text, image_url, option_a, option_b, option_c, option_d, correct_option, correct_set, time_limit_seconds, order_index, explanation)
         SELECT ?, type, question_text, image_url, option_a, option_b, option_c, option_d, correct_option, correct_set, time_limit_seconds, order_index, explanation
         FROM questions WHERE quiz_id = ?'
    )->execute([$newId, $quizId]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error('Could not duplicate the quiz.', 500);
}

json_response(['success' => true, 'quiz_id' => $newId]);
