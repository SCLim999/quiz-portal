<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/students.php';

$pdo = get_pdo();
$studentId = student_normalize_id((string) ($_POST['student_id'] ?? ''));
if ($studentId === null) {
    json_error('Enter your student ID.');
}

[$student, $error] = student_authenticate($pdo, $studentId, (string) ($_POST['password'] ?? ''));
if ($student === null) {
    json_error($error, 401);
}
if ((int) $student['must_change'] === 1) {
    json_response(['must_change' => true]);
}

session_regenerate_id(true);
$_SESSION['student_ref'] = $student['student_id'];
json_response(['success' => true]);
