<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/students.php';
require_once __DIR__ . '/../includes/joinlimit.php';
require_once __DIR__ . '/../includes/tests.php';
require_once __DIR__ . '/../includes/google.php';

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
$email = null;
$mode = test_login_mode($test);
if ($mode === 'google') {
    // Students sign in with their Google (school) account; the token is checked with Google on the server.
    if (GOOGLE_CLIENT_ID === '') {
        json_error('Google sign-in is not set up on this server. Ask your teacher.', 503);
    }
    $credential = (string) ($_POST['credential'] ?? '');
    if (strlen($credential) > 4096 || !preg_match('/^[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+$/', $credential)) {
        json_error('Please sign in with Google to start this test.');
    }
    try {
        $claims = google_verify_credential($credential);
    } catch (RuntimeException $e) {
        login_log($pdo, 'test', 'google', null, false, $e->getMessage());
        json_error($e->getMessage(), 401);
    }
    $problem = google_check_claims($claims, GOOGLE_CLIENT_ID, time());
    if ($problem !== null) {
        login_log($pdo, 'test', 'google', (string) ($claims['email'] ?? ''), false, $problem);
        json_error($problem, 401);
    }
    $googleEmail = strtolower(trim((string) ($claims['email'] ?? '')));
    $result = test_google_start($pdo, $test, $claims);
    if ($result['error'] !== null) {
        login_log($pdo, 'test', 'google', $googleEmail, false, $result['error']);
        json_error($result['error'], $result['status']);
    }
    login_log($pdo, 'test', 'google', $googleEmail, true);
    session_regenerate_id(true);
    $_SESSION['test_attempt_id'] = $result['attempt_id'];
    json_response(['success' => true, 'kind' => 'test']);
} elseif ($mode === 'id') {
    $studentId = student_normalize_id((string) ($_POST['student_id'] ?? ''));
    if ($studentId === null) {
        json_error('Enter your student ID.');
    }
    [$student, $authError] = student_authenticate($pdo, $studentId, (string) ($_POST['password'] ?? ''), 'test');
    if ($student === null) {
        json_error($authError, 401);
    }
    if ((int) $student['must_change'] === 1) {
        json_response(['must_change' => true]);
    }
    // A test limited to chosen students: a valid login is not enough, the student must be on the teacher's list.
    if (!test_student_allowed($pdo, $test, $studentId)) {
        login_log($pdo, 'test', 'password', $studentId, false, 'Not on the list of students for this test');
        json_error(TEST_NOT_ALLOWED_MESSAGE, 403);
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
    $pdo->prepare('INSERT INTO test_attempts (test_id, student_id, email, name, started_at, shuffle_seed, shuffle_mode) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute(array_merge([$test['id'], $studentId, $email, mb_substr($name, 0, 60), date('Y-m-d H:i:s')], test_new_shuffle($test)));
} catch (PDOException $e) {
    json_error('You have already started this test.');
}

session_regenerate_id(true);
$_SESSION['test_attempt_id'] = (int) $pdo->lastInsertId();
json_response(['success' => true, 'kind' => 'test']);
