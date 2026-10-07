<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/source.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$input = json_decode(file_get_contents('php://input'), true);
$theme = is_array($input) ? (string) ($input['theme'] ?? '') : '';
if (!isset(theme_list()[$theme])) {
    json_error('Unknown theme.');
}

try {
    setting_set(get_pdo(), 'theme', $theme);
} catch (PDOException $e) {
    json_error('The theme could not be saved. Run db/migration_settings.sql in phpMyAdmin.', 500);
}

json_response(['success' => true, 'theme' => $theme]);
