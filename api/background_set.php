<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/source.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$input = json_decode(file_get_contents('php://input'), true);
$bg = is_array($input) ? (string) ($input['bg'] ?? '') : '';
$image = is_array($input) ? (string) ($input['image'] ?? '') : '';
$library = bg_library();

if ($bg === 'custom') {
    if (!in_array($image, $library, true)) {
        json_error('That picture is not in your library.');
    }
} elseif ($bg === 'shuffle') {
    if (count($library) < 2) {
        json_error('Upload at least two pictures to shuffle between them.');
    }
    $image = '';
} elseif (isset(bg_scene_list()[$bg])) {
    $image = '';
} else {
    json_error('Unknown background.');
}

try {
    $pdo = get_pdo();
    setting_set($pdo, 'game_bg', $bg);
    setting_set($pdo, 'game_bg_image', $image);
} catch (PDOException $e) {
    json_error('The background could not be saved. Run db/migration_settings.sql in phpMyAdmin.', 500);
}

json_response(['success' => true]);
