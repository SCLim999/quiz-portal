<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

foreach (['import.php', 'zipfile.php'] as $needed) {
    if (!is_file(__DIR__ . '/../includes/' . $needed)) {
        json_error('The file includes/' . $needed . ' is missing on the server. Upload it and try again.', 500);
    }
}
require_once __DIR__ . '/../includes/import.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valid()) {
    json_error('Your session expired. Reload the page and try again.', 403);
}

$file = $_FILES['file'] ?? null;
if (!is_array($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
    json_error('Choose a file first.');
}
if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > IMPORT_MAX_BYTES) {
    json_error('That file is too large (limit 5 MB).');
}
if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
    json_error('The upload did not work. Please try again.');
}

try {
    $result = import_file((string) file_get_contents($file['tmp_name']), (string) $file['name']);
} catch (RuntimeException $e) {
    json_error($e->getMessage(), 422);
}

json_response([
    'success' => true,
    'title' => $result['title'],
    'questions' => $result['questions'],
    'warnings' => $result['warnings'],
    'count' => count($result['questions']),
]);
