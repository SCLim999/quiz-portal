<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/tests.php';

$pdo = get_pdo();
if (empty($_SESSION['test_attempt_id'])) {
    json_error('Your test session has ended. Enter the test code again to continue.', 401);
}

$stmt = $pdo->prepare('SELECT a.*, t.quiz_id, t.status AS test_status FROM test_attempts a JOIN tests t ON t.id = a.test_id WHERE a.id = ?');
$stmt->execute([(int) $_SESSION['test_attempt_id']]);
$attempt = $stmt->fetch();
if (!$attempt) {
    json_error('Test not found.', 404);
}
if ($attempt['submitted_at'] !== null) {
    json_response(['success' => true, 'already' => true]);
}
if ($attempt['test_status'] !== 'open') {
    json_error('This test has been closed by your teacher.');
}

$input = json_decode((string) file_get_contents('php://input'), true);
$given = is_array($input['answers'] ?? null) ? $input['answers'] : [];

$stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index');
$stmt->execute([$attempt['quiz_id']]);
$questions = $stmt->fetchAll();
if (!$questions) {
    json_error('This test has no questions.');
}

$pdo->beginTransaction();
try {
    $insert = $pdo->prepare(
        'INSERT INTO test_answers (attempt_id, position, question_text, type, image_url, options, correct_set, selected, is_correct, explanation)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $score = 0;
    foreach ($questions as $i => $q) {
        $selected = test_clean_selection((string) ($given[(string) $q['id']] ?? ''), $q);
        $correct = question_correct_letters($q);
        $isCorrect = $selected !== '' && $selected === $correct ? 1 : 0;
        $score += $isCorrect;
        $options = json_encode(['a' => $q['option_a'], 'b' => $q['option_b'], 'c' => $q['option_c'], 'd' => $q['option_d']]);
        $insert->execute([
            $attempt['id'], $i, $q['question_text'], $q['type'] ?? 'mcq', $q['image_url'] ?: null, $options, $correct, $selected, $isCorrect,
            ($q['explanation'] ?? '') !== '' ? $q['explanation'] : null,
        ]);
    }
    $pdo->prepare('UPDATE test_attempts SET submitted_at = ?, score = ?, total = ? WHERE id = ? AND submitted_at IS NULL')
        ->execute([date('Y-m-d H:i:s'), $score, count($questions), $attempt['id']]);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error('Could not save your answers. Please try again.', 500);
}

json_response(['success' => true]);
