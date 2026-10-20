<?php
// Saves a student's progress on the server while they work, so a timed test can still be marked if the browser closes.
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/tests.php';

$pdo = get_pdo();
if (empty($_SESSION['test_attempt_id'])) {
    json_error('Your test session has ended.', 401);
}

$stmt = $pdo->prepare('SELECT a.*, t.time_limit_minutes FROM test_attempts a JOIN tests t ON t.id = a.test_id WHERE a.id = ?');
$stmt->execute([(int) $_SESSION['test_attempt_id']]);
$attempt = $stmt->fetch();
if (!$attempt || $attempt['submitted_at'] !== null) {
    json_response(['success' => true, 'submitted' => true]);
}

$now = time();
$deadline = test_attempt_deadline($attempt, $attempt);
if ($deadline !== null && $now > $deadline + TEST_TIME_GRACE_SECONDS) {
    json_response(['success' => false, 'timed_out' => true]); // too late: changes after the deadline are not kept
}

$input = json_decode((string) file_get_contents('php://input'), true);
$answers = test_clean_draft(is_array($input) ? ($input['answers'] ?? null) : null);
$pdo->prepare('UPDATE test_attempts SET draft = ? WHERE id = ? AND submitted_at IS NULL')->execute([json_encode((object) $answers), $attempt['id']]);

// The reply carries the server's idea of the time left, so the page's countdown always follows the server's clock.
json_response(['success' => true, 'seconds_left' => $deadline === null ? null : max(0, $deadline - $now)]);
