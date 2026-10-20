<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/students.php';
require_once __DIR__ . '/../includes/gameplay.php';
require_once __DIR__ . '/../includes/joinlimit.php';

$pdo = get_pdo();
$pin = preg_replace('/\D/', '', trim((string) ($_POST['pin'] ?? '')));
$nickname = trim((string) ($_POST['nickname'] ?? ''));

if (strlen($pin) !== 6) {
    json_error('Enter the 6-digit game code.');
}

join_guard($pdo);
$stmt = $pdo->prepare("SELECT * FROM games WHERE pin = ? AND status != 'ended' ORDER BY id DESC LIMIT 1");
$stmt->execute([$pin]);
$game = $stmt->fetch();
if (!$game) {
    join_record_failure($pdo);
    json_error('No active game with that code.');
}

$requireId = (int) $game['require_id'] === 1;
// An open game takes guests with a nickname, and also students who choose to log in; "login required" takes only logins.
$wantsLogin = $requireId || trim((string) ($_POST['credential'] ?? '')) !== '' || trim((string) ($_POST['student_id'] ?? '')) !== '';
$studentId = null;
$chosenAvatar = avatar_valid($_POST['avatar'] ?? null) ? (string) $_POST['avatar'] : null;
$avatar = $chosenAvatar ?? avatar_random();

if ($wantsLogin) {
    $credential = (string) ($_POST['credential'] ?? '');
    if ($credential !== '') {
        // Signed in with Google: the student is found by the email on the class list, no password needed.
        [$student, $googleError, $googleStatus] = student_from_google($pdo, $credential, 'game');
        if ($student === null) {
            json_error($googleError, $googleStatus);
        }
        $studentId = $student['student_id'];
    } else {
        $studentId = student_normalize_id((string) ($_POST['student_id'] ?? ''));
        if ($studentId === null) {
            json_error('Enter your student ID.');
        }
        [$student, $authError] = student_authenticate($pdo, $studentId, (string) ($_POST['password'] ?? ''), 'game');
        if ($student === null) {
            json_error($authError, 401);
        }
        if ((int) $student['must_change'] === 1) {
            json_response(['must_change' => true]);
        }
    }
    $nickname = (string) $student['name'];

    // Logged-in students keep their avatar from game to game; a newly chosen one replaces it.
    $avatar = $chosenAvatar ?? (avatar_valid($student['avatar'] ?? null) ? $student['avatar'] : avatar_random());
    if ($avatar !== ($student['avatar'] ?? null)) {
        $pdo->prepare('UPDATE students SET avatar = ? WHERE id = ?')->execute([$avatar, (int) $student['id']]);
    }

    // Logged in again (lost connection, new phone): take back the same seat.
    $stmt = $pdo->prepare('SELECT id FROM players WHERE game_id = ? AND student_id = ?');
    $stmt->execute([$game['id'], $studentId]);
    $existing = $stmt->fetchColumn();
    if ($existing !== false) {
        session_regenerate_id(true);
        $_SESSION['player_id'] = (int) $existing;
        $_SESSION['player_game_id'] = (int) $game['id'];
        json_response(['success' => true, 'game_id' => (int) $game['id'], 'rejoined' => true]);
    }
}

if ($nickname === '' || mb_strlen($nickname) > 30) {
    json_error('Enter a nickname (max 30 characters).');
}
if ((int) $game['locked'] === 1) {
    json_error('The host has locked this game. Ask your teacher to unlock it.');
}
if ($game['status'] !== 'lobby') {
    json_error('This game has already started.');
}

if ($studentId === null) { // guests only: a logged-in student is identified by their student ID
    $stmt = $pdo->prepare('SELECT id FROM players WHERE game_id = ? AND nickname = ?');
    $stmt->execute([$game['id'], $nickname]);
    if ($stmt->fetch()) {
        json_error('That nickname is already taken in this game.');
    }
}

try {
    $stmt = $pdo->prepare('INSERT INTO players (game_id, nickname, student_id, team, avatar) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$game['id'], mb_substr($nickname, 0, 30), $studentId, pick_team($pdo, (int) $game['id'], (int) $game['team_count']), $avatar]);
} catch (PDOException $e) {
    json_error('You have already joined this game.');
}
$playerId = (int) $pdo->lastInsertId();

session_regenerate_id(true);
$_SESSION['player_id'] = $playerId;
$_SESSION['player_game_id'] = (int) $game['id'];

json_response(['success' => true, 'game_id' => (int) $game['id']]);
