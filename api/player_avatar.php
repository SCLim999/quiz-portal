<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/gameplay.php';

if (empty($_SESSION['player_id']) || empty($_SESSION['player_game_id'])) {
    json_error('Not authorized', 401);
}
$avatar = (string) ($_POST['avatar'] ?? '');
if (!avatar_valid($avatar)) {
    json_error('Unknown avatar.');
}

$pdo = get_pdo();
$stmt = $pdo->prepare('UPDATE players SET avatar = ? WHERE id = ? AND game_id = ?');
$stmt->execute([$avatar, (int) $_SESSION['player_id'], (int) $_SESSION['player_game_id']]);

// A logged-in student keeps the new avatar for future games too.
$pdo->prepare('UPDATE students SET avatar = ? WHERE student_id = (SELECT student_id FROM players WHERE id = ?)')
    ->execute([$avatar, (int) $_SESSION['player_id']]);

json_response(['success' => true, 'avatar' => $avatar]);
