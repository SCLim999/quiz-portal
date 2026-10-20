<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/students.php';

$pdo = get_pdo();
$studentId = student_normalize_id((string) ($_POST['student_id'] ?? ''));
$current = (string) ($_POST['current'] ?? '');
$new = (string) ($_POST['new'] ?? '');

if ($studentId === null) {
    json_error('Enter your student ID.');
}
if (strlen($new) < STUDENT_MIN_PASSWORD) {
    json_error('The new password must be at least ' . STUDENT_MIN_PASSWORD . ' characters.');
}
if ($new === $current) {
    json_error('The new password must be different from the current one.');
}

[$student, $error] = student_authenticate($pdo, $studentId, $current, 'password');
if ($student === null) {
    json_error($error === 'Student ID or password is not correct.' ? 'Your student ID or current password is not correct.' : $error);
}

$pdo->prepare('UPDATE students SET password_hash = ?, must_change = 0 WHERE id = ?')
    ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $student['id']]);

json_response(['success' => true]);
