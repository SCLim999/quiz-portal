<?php
// Student sign-in with a Google account (for "My results"). The student is found by the Google email on the class list.
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/students.php';

$pdo = get_pdo();
$credential = (string) ($_POST['credential'] ?? '');
[$student, $error, $status] = student_from_google($pdo, $credential);
if ($student === null) {
    json_error($error, $status);
}

login_clear_failures($pdo);
session_regenerate_id(true);
$_SESSION['student_ref'] = $student['student_id'];
json_response(['success' => true, 'name' => $student['name']]);
