<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/gameplay.php';

if (empty($_SESSION['student_ref'])) {
    json_error('Not logged in', 401);
}
$avatar = (string) ($_POST['avatar'] ?? '');
if (!avatar_valid($avatar)) {
    json_error('Unknown avatar.');
}

get_pdo()->prepare('UPDATE students SET avatar = ? WHERE student_id = ?')->execute([$avatar, $_SESSION['student_ref']]);
json_response(['success' => true, 'avatar' => $avatar]);
