<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/google.php';

if (GOOGLE_CLIENT_ID === '') {
    json_error('Google sign-in is not set up on this server.', 503);
}

$pdo = get_pdo();
if (login_is_locked($pdo)) {
    login_log($pdo, 'admin', 'google', null, false, 'Blocked: too many failed attempts from this address');
    json_error('Too many failed attempts. Please wait 15 minutes and try again.', 429);
}

$input = json_decode(file_get_contents('php://input'), true);
$credential = is_array($input) ? (string) ($input['credential'] ?? '') : '';
if (strlen($credential) > 4096 || !preg_match('/^[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+$/', $credential)) {
    json_error('Invalid sign-in.');
}

try {
    $claims = google_verify_credential($credential);
} catch (RuntimeException $e) {
    login_record_failure($pdo);
    login_log($pdo, 'admin', 'google', null, false, $e->getMessage());
    json_error($e->getMessage(), 401);
}

$problem = google_check_claims($claims, GOOGLE_CLIENT_ID, time());
if ($problem !== null) {
    login_record_failure($pdo);
    login_log($pdo, 'admin', 'google', (string) ($claims['email'] ?? ''), false, $problem);
    json_error($problem, 401);
}

// Only existing instructor accounts can sign in; the account's username must be the Google email address.
$email = strtolower(trim((string) $claims['email']));
$stmt = $pdo->prepare('SELECT * FROM admins WHERE LOWER(username) = ?');
$stmt->execute([$email]);
$admin = $stmt->fetch();
if (!$admin) {
    login_record_failure($pdo);
    login_log($pdo, 'admin', 'google', $email, false, 'Not a teacher account');
    json_error("$email is not an instructor account. This page is for teachers. If you are a student, go back to the main page and enter your game or test code, or use \"Students: sign in with Google\" there. Teachers: ask an existing instructor to add you, or sign in with a username and password.", 403);
}

login_clear_failures($pdo);
login_log($pdo, 'admin', 'google', $email, true);
session_regenerate_id(true);
$_SESSION['admin_id'] = (int) $admin['id'];
$_SESSION['admin_username'] = $admin['username'];

json_response(['success' => true]);
