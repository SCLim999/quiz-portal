<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/students.php';
require_once __DIR__ . '/../includes/joinlimit.php';
require_once __DIR__ . '/../includes/tests.php';

$pdo = get_pdo();
$code = preg_replace('/\D/', '', trim((string) ($_POST['pin'] ?? '')));
$name = trim((string) ($_POST['nickname'] ?? ''));

if (strlen($code) !== 6) {
    json_error('Enter the 6-digit test code.');
}

join_guard($pdo);
$stmt = $pdo->prepare('SELECT * FROM tests WHERE code = ?');
$stmt->execute([$code]);
$test = $stmt->fetch();
if (!$test) {
    join_record_failure($pdo);
    json_error('No test with that code.');
}
if ($test['status'] !== 'open') {
    json_error('This test has been closed by your teacher.');
}

$studentId = null;
if ((int) $test['require_id'] === 1) {
    $studentId = student_normalize_id((string) ($_POST['student_id'] ?? ''));
    if ($studentId === null) {
        json_error('Enter your student ID.');
    }
    [$student, $authError] = student_authenticate($pdo, $studentId, (string) ($_POST['password'] ?? ''));
    if ($student === null) {
        json_error($authError, 401);
    }
    if ((int) $student['must_change'] === 1) {
        json_response(['must_change' => true]);
    }
    $name = (string) $student['name'];

    // Logging in again (new device, lost connection) continues the same attempt, or shows its result.
    $stmt = $pdo->prepare('SELECT id FROM test_attempts WHERE test_id = ? AND student_id = ?');
    $stmt->execute([$test['id'], $studentId]);
    $existing = $stmt->fetchColumn();
    if ($existing !== false) {
        session_regenerate_id(true);
        $_SESSION['test_attempt_id'] = (int) $existing;
        json_response(['success' => true, 'kind' => 'test']);
    }
} else {
    if ($name === '' || mb_strlen($name) > 60) {
        json_error('Enter your name (max 60 characters).');
    }
    // A guest who enters the code again on the same device carries on with the unfinished attempt.
    if (!empty($_SESSION['test_attempt_id'])) {
        $stmt = $pdo->prepare('SELECT id FROM test_attempts WHERE id = ? AND test_id = ? AND submitted_at IS NULL');
        $stmt->execute([(int) $_SESSION['test_attempt_id'], $test['id']]);
        if ($stmt->fetchColumn() !== false) {
            json_response(['success' => true, 'kind' => 'test']);
        }
    }
}

try {
    $pdo->prepare('INSERT INTO test_attempts (test_id, student_id, name) VALUES (?, ?, ?)')->execute([$test['id'], $studentId, mb_substr($name, 0, 60)]);
} catch (PDOException $e) {
    json_error('You have already started this test.');
}

session_regenerate_id(true);
$_SESSION['test_attempt_id'] = (int) $pdo->lastInsertId();
json_response(['success' => true, 'kind' => 'test']);
