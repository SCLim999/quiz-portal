<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/source.php';

if (empty($_SESSION['admin_id'])) {
    json_error('Not authenticated', 401);
}

set_time_limit(120);
$pdo = get_pdo();
$input = json_decode(file_get_contents('php://input'), true);

try {
    $url = source_normalize_url((string) ($input['url'] ?? ''));
    $bank = source_build_bank($url);
    $json = json_encode($bank, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    setting_set($pdo, 'source_url', $url);
    setting_set($pdo, 'source_bank', $json);
    setting_set($pdo, 'source_synced_at', date('Y-m-d H:i:s'));
} catch (Throwable $e) {
    json_error($e->getMessage(), 400);
}

$count = array_sum(array_map(fn($c) => count($c['questions']), $bank));
json_response(['success' => true, 'chapters' => count($bank), 'questions' => $count]);
