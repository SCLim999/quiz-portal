<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$pin = preg_replace('/\D/', '', (string) ($_GET['pin'] ?? ''));
if (strlen($pin) !== 6) {
    json_error('Enter the 6-digit game code.');
}

$stmt = get_pdo()->prepare("SELECT require_id FROM games WHERE pin = ? AND status != 'ended' ORDER BY id DESC LIMIT 1");
$stmt->execute([$pin]);
$game = $stmt->fetch();
if (!$game) {
    json_error('No active game with that code.', 404);
}

json_response(['require_id' => (int) $game['require_id'] === 1]);
