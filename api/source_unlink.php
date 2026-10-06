<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/source.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

$pdo = get_pdo();
foreach (['source_url', 'source_bank', 'source_synced_at'] as $name) {
    setting_delete($pdo, $name);
}

json_response(['success' => true]);
