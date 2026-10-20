<?php
// A player changes the nickname shown to the class while waiting in the lobby.
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (empty($_SESSION['player_id']) || empty($_SESSION['player_game_id'])) {
    json_error('Not authorized', 401);
}
$playerId = (int) $_SESSION['player_id'];
$gameId = (int) $_SESSION['player_game_id'];

$nickname = trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['nickname'] ?? '')));
if ($nickname === '' || mb_strlen($nickname) > 30) {
    json_error('Enter a nickname (max 30 characters).');
}

$pdo = get_pdo();
$stmt = $pdo->prepare('SELECT status FROM games WHERE id = ?');
$stmt->execute([$gameId]);
if ($stmt->fetchColumn() !== 'lobby') {
    json_error('The game has started, so the nickname can no longer be changed.');
}

$stmt = $pdo->prepare('SELECT id FROM players WHERE game_id = ? AND nickname = ? AND id <> ?');
$stmt->execute([$gameId, $nickname, $playerId]);
if ($stmt->fetch()) {
    json_error('That nickname is already taken in this game.');
}

$pdo->prepare('UPDATE players SET nickname = ? WHERE id = ? AND game_id = ?')->execute([$nickname, $playerId, $gameId]);
json_response(['success' => true, 'nickname' => $nickname]);
