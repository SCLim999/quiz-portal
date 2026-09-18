<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$pdo = get_pdo();
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    json_error('Invalid request body');
}

$title = trim((string) ($input['title'] ?? ''));
$questions = $input['questions'] ?? [];
$quizId = !empty($input['quiz_id']) ? (int) $input['quiz_id'] : null;

if ($title === '') {
    json_error('Quiz title is required');
}
if (!is_array($questions) || count($questions) === 0) {
    json_error('At least one question is required');
}

foreach ($questions as $i => $q) {
    foreach (['question_text', 'option_a', 'option_b', 'option_c', 'option_d', 'correct_option'] as $field) {
        if (trim((string) ($q[$field] ?? '')) === '') {
            json_error('Question ' . ($i + 1) . " is missing '$field'");
        }
    }
    if (!in_array($q['correct_option'], ['a', 'b', 'c', 'd'], true)) {
        json_error('Question ' . ($i + 1) . ' has an invalid correct option');
    }
}

$pdo->beginTransaction();
try {
    if ($quizId) {
        $stmt = $pdo->prepare('SELECT id FROM quizzes WHERE id = ?');
        $stmt->execute([$quizId]);
        if (!$stmt->fetch()) {
            throw new RuntimeException('Quiz not found');
        }
        $stmt = $pdo->prepare('UPDATE quizzes SET title = ? WHERE id = ?');
        $stmt->execute([$title, $quizId]);
        $pdo->prepare('DELETE FROM questions WHERE quiz_id = ?')->execute([$quizId]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO quizzes (title, created_by) VALUES (?, ?)');
        $stmt->execute([$title, (int) $_SESSION['admin_id']]);
        $quizId = (int) $pdo->lastInsertId();
    }

    $stmt = $pdo->prepare(
        'INSERT INTO questions (quiz_id, question_text, option_a, option_b, option_c, option_d, correct_option, time_limit_seconds, order_index)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($questions as $i => $q) {
        $timeLimit = (int) ($q['time_limit_seconds'] ?? 20);
        $timeLimit = max(5, min(120, $timeLimit));
        $stmt->execute([
            $quizId,
            trim((string) $q['question_text']),
            trim((string) $q['option_a']),
            trim((string) $q['option_b']),
            trim((string) $q['option_c']),
            trim((string) $q['option_d']),
            $q['correct_option'],
            $timeLimit,
            $i,
        ]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error('Failed to save quiz: ' . $e->getMessage(), 500);
}

json_response(['success' => true, 'quiz_id' => $quizId]);
