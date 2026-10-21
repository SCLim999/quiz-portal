<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/tests.php';

$pdo = get_pdo();
if (empty($_SESSION['test_attempt_id'])) {
    json_error('Your test session has ended. Enter the test code again to continue.', 401);
}

$stmt = $pdo->prepare(
    'SELECT a.*, t.quiz_id, t.status AS test_status, t.time_limit_minutes, t.leave_action FROM test_attempts a JOIN tests t ON t.id = a.test_id WHERE a.id = ?'
);
$stmt->execute([(int) $_SESSION['test_attempt_id']]);
$attempt = $stmt->fetch();
if (!$attempt) {
    json_error('Test not found.', 404);
}
if ($attempt['submitted_at'] !== null) {
    json_response(['success' => true, 'already' => true]);
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE quiz_id = ?');
$stmt->execute([$attempt['quiz_id']]);
if ((int) $stmt->fetchColumn() === 0) {
    json_error('This test has no questions.');
}

$input = json_decode((string) file_get_contents('php://input'), true);
$given = test_clean_draft(is_array($input) ? ($input['answers'] ?? null) : null);
$auto = !empty($input['auto']); // the page's timer reached zero
// The page ends the test itself when the student left the test window (only when the teacher turned that control on).
$reason = is_array($input) && ($input['reason'] ?? '') === 'left' && (int) $attempt['leave_action'] > 0 ? 'left' : null;

$now = time();
$deadline = test_attempt_deadline($attempt, $attempt);

try {
    if ($deadline !== null && $now > $deadline + TEST_TIME_GRACE_SECONDS) {
        // Too late: the answers sent now are not accepted, the last progress saved before time ran out is marked instead.
        $saved = test_clean_draft(json_decode((string) $attempt['draft'], true));
        test_mark_attempt($pdo, $attempt, $saved, true, date('Y-m-d H:i:s', $deadline), 'time');
        json_response(['success' => true, 'timed_out' => true]);
    }
    if ($deadline !== null && $auto && $now < $deadline - 5) {
        // The page thought time was up but the server says there is still time (the teacher gave more): carry on.
        json_response(['success' => false, 'extended' => true, 'seconds_left' => $deadline - $now]);
    }
    if ($attempt['test_status'] !== 'open') {
        json_error('This test has been closed by your teacher.');
    }
    test_mark_attempt($pdo, $attempt, $given, $deadline !== null && $now >= $deadline, null, $reason);
} catch (Throwable $e) {
    json_error('Could not save your answers. Please try again.', 500);
}

json_response(['success' => true, 'timed_out' => $deadline !== null && $now >= $deadline]);
