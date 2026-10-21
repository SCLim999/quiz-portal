<?php
// The student's page reports leaving the test window, or a blocked copy/paste/print attempt.
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/tests.php';

$pdo = get_pdo();
if (empty($_SESSION['test_attempt_id'])) {
    json_error('Your test session has ended.', 401);
}

$stmt = $pdo->prepare('SELECT a.*, t.leave_action FROM test_attempts a JOIN tests t ON t.id = a.test_id WHERE a.id = ?');
$stmt->execute([(int) $_SESSION['test_attempt_id']]);
$attempt = $stmt->fetch();
if (!$attempt || $attempt['submitted_at'] !== null) {
    json_response(['success' => true, 'submitted' => true]);
}

$input = json_decode((string) file_get_contents('php://input'), true);
$kind = is_array($input) ? (string) ($input['kind'] ?? '') : '';
if (!isset(TEST_EVENT_LABELS[$kind])) {
    json_error('Unknown event.');
}
$detail = is_array($input) && isset($input['detail']) ? (string) $input['detail'] : null;

// Keep the log small however often a page sends events.
$stmt = $pdo->prepare('SELECT COUNT(*) FROM test_events WHERE attempt_id = ?');
$stmt->execute([$attempt['id']]);
if ((int) $stmt->fetchColumn() < 300) {
    test_log_event($pdo, (int) $attempt['id'], $kind, $detail);
}

$count = (int) $attempt['leave_count'];
if ($kind === 'left' && (int) $attempt['leave_action'] > 0) {
    $count++;
    $pdo->prepare('UPDATE test_attempts SET leave_count = ? WHERE id = ? AND submitted_at IS NULL')->execute([$count, $attempt['id']]);
}
json_response(['success' => true, 'leave_count' => $count, 'leave_action' => (int) $attempt['leave_action']]);
