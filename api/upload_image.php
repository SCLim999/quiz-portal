<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$file = $_FILES['image'] ?? null;
if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
    json_error($file && $file['error'] === UPLOAD_ERR_INI_SIZE ? 'That picture is too large.' : 'No picture was uploaded.');
}
if ($file['size'] > 2 * 1024 * 1024) {
    json_error('Pictures can be at most 2 MB.');
}

// Decide the type from the file's real contents, never from the name the browser sent.
$info = @getimagesize($file['tmp_name']);
$types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
if (!$info || !isset($types[$info[2]])) {
    json_error('Please upload a PNG, JPG, GIF or WebP picture.');
}
if ($info[0] > 4000 || $info[1] > 4000) {
    json_error('That picture is too large (maximum 4000 pixels on a side).');
}

$dir = __DIR__ . '/../uploads';
if (!is_dir($dir) && !@mkdir($dir, 0755)) {
    json_error('The uploads folder is missing and could not be created.', 500);
}
$name = bin2hex(random_bytes(10)) . '.' . $types[$info[2]];
if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
    json_error('The picture could not be saved. Check that the uploads folder is writable.', 500);
}

json_response(['success' => true, 'url' => 'uploads/' . $name]);
