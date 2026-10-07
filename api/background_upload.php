<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/source.php';
require_once __DIR__ . '/../includes/images.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$library = bg_library();
if (count($library) >= 12) {
    json_error('Your library is full (12 pictures). Delete one first.');
}

try {
    $path = save_uploaded_picture($_FILES['image'] ?? null, 'bg-', 5 * 1024 * 1024, 5000);
} catch (RuntimeException $e) {
    json_error($e->getMessage());
}

try {
    $pdo = get_pdo();
    $library[] = $path;
    setting_set($pdo, 'bg_library', json_encode($library));
    setting_set($pdo, 'game_bg', 'custom');
    setting_set($pdo, 'game_bg_image', $path);
} catch (PDOException $e) {
    @unlink(__DIR__ . '/../' . $path);
    json_error('The picture could not be saved. Run db/migration_settings.sql in phpMyAdmin.', 500);
}

json_response(['success' => true, 'url' => $path]);
