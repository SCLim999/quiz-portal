<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/source.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$input = json_decode(file_get_contents('php://input'), true);
$image = is_array($input) ? (string) ($input['image'] ?? '') : '';
$library = bg_library();
if (!in_array($image, $library, true)) {
    json_error('Picture not found.', 404);
}

$pdo = get_pdo();
$library = array_values(array_diff($library, [$image]));
setting_set($pdo, 'bg_library', json_encode($library));

$s = appearance_settings();
if ($s['game_bg'] === 'custom' && $s['game_bg_image'] === $image || ($s['game_bg'] === 'shuffle' && count($library) < 2)) {
    setting_set($pdo, 'game_bg', 'default');
    setting_set($pdo, 'game_bg_image', '');
}
@unlink(__DIR__ . '/../' . $image);

json_response(['success' => true]);
