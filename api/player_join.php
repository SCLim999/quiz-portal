<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = get_pdo();
$pin = preg_replace('/\D/', '', trim((string) ($_POST['pin'] ?? '')));
$nickname = trim((string) ($_POST['nickname'] ?? ''));

if (strlen($pin) !== 6) {
    json_error('Enter the 6-digit game code.');
}
if ($nickname === '' || mb_strlen($nickname) > 30) {
    json_error('Enter a nickname (max 30 characters).');
}

$stmt = $pdo->prepare("SELECT * FROM games WHERE pin = ? AND status != 'ended' ORDER BY id DESC LIMIT 1");
$stmt->execute([$pin]);
$game = $stmt->fetch();
if (!$game) {
    json_error('No active game with that code.');
}
if ($game['status'] !== 'lobby') {
    json_error('This game has already started.');
}

$stmt = $pdo->prepare('SELECT id FROM players WHERE game_id = ? AND nickname = ?');
$stmt->execute([$game['id'], $nickname]);
if ($stmt->fetch()) {
    json_error('That nickname is already taken in this game.');
}

$stmt = $pdo->prepare('INSERT INTO players (game_id, nickname) VALUES (?, ?)');
$stmt->execute([$game['id'], $nickname]);
$playerId = (int) $pdo->lastInsertId();

session_regenerate_id(true);
$_SESSION['player_id'] = $playerId;
$_SESSION['player_game_id'] = (int) $game['id'];

json_response(['success' => true, 'game_id' => (int) $game['id']]);
