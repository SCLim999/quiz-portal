<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = get_pdo();
$pin = preg_replace('/\D/', '', trim((string) ($_POST['pin'] ?? '')));
$nickname = trim((string) ($_POST['nickname'] ?? ''));
$studentId = strtoupper(trim((string) ($_POST['student_id'] ?? '')));

if (strlen($pin) !== 6) {
    json_error('Enter the 6-digit game code.');
}

$stmt = $pdo->prepare("SELECT * FROM games WHERE pin = ? AND status != 'ended' ORDER BY id DESC LIMIT 1");
$stmt->execute([$pin]);
$game = $stmt->fetch();
if (!$game) {
    json_error('No active game with that code.');
}

$requireId = (int) $game['require_id'] === 1;

if ($requireId) {
    if (!preg_match('/^[A-Z0-9][A-Z0-9_\/-]{2,19}$/', $studentId)) {
        json_error('Enter your student ID (3-20 letters or numbers).');
    }
    // Same student coming back (lost connection, new browser): let them back into their seat.
    $stmt = $pdo->prepare('SELECT id FROM players WHERE game_id = ? AND student_id = ?');
    $stmt->execute([$game['id'], $studentId]);
    $existing = $stmt->fetchColumn();
    if ($existing !== false) {
        session_regenerate_id(true);
        $_SESSION['player_id'] = (int) $existing;
        $_SESSION['player_game_id'] = (int) $game['id'];
        json_response(['success' => true, 'game_id' => (int) $game['id'], 'rejoined' => true]);
    }
} else {
    $studentId = '';
}

if ($nickname === '' || mb_strlen($nickname) > 30) {
    json_error($requireId ? 'Enter your name (max 30 characters).' : 'Enter a nickname (max 30 characters).');
}
if ($game['status'] !== 'lobby') {
    json_error('This game has already started.');
}

if (!$requireId) {
    $stmt = $pdo->prepare('SELECT id FROM players WHERE game_id = ? AND nickname = ?');
    $stmt->execute([$game['id'], $nickname]);
    if ($stmt->fetch()) {
        json_error('That nickname is already taken in this game.');
    }
}

try {
    $stmt = $pdo->prepare('INSERT INTO players (game_id, nickname, student_id) VALUES (?, ?, ?)');
    $stmt->execute([$game['id'], $nickname, $requireId ? $studentId : null]);
} catch (PDOException $e) {
    json_error('You have already joined this game.');
}
$playerId = (int) $pdo->lastInsertId();

session_regenerate_id(true);
$_SESSION['player_id'] = $playerId;
$_SESSION['player_game_id'] = (int) $game['id'];

json_response(['success' => true, 'game_id' => (int) $game['id']]);
