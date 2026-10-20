<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/joinlimit.php';
require_once __DIR__ . '/../includes/tests.php';

$pin = preg_replace('/\D/', '', (string) ($_GET['pin'] ?? ''));
if (strlen($pin) !== 6) {
    json_error('Enter the 6-digit game code.');
}

$pdo = get_pdo();
join_guard($pdo);
$stmt = $pdo->prepare("SELECT require_id FROM games WHERE pin = ? AND status != 'ended' ORDER BY id DESC LIMIT 1");
$stmt->execute([$pin]);
$game = $stmt->fetch();
if ($game) {
    $needId = (int) $game['require_id'] === 1;
    // An open game lets students log in as well (if there are student accounts or Google sign-in).
    try {
        $haveStudents = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn() > 0;
    } catch (PDOException $e) {
        $haveStudents = false;
    }
    $loginOptional = !$needId && ($haveStudents || GOOGLE_CLIENT_ID !== '');
    json_response([
        'kind' => 'game',
        'require_id' => $needId,
        'login_optional' => $loginOptional,
        'google_client_id' => ($needId || $loginOptional) && GOOGLE_CLIENT_ID !== '' ? GOOGLE_CLIENT_ID : null,
    ]);
}

// Not a live game: it may be the code of a test.
try {
    $stmt = $pdo->prepare('SELECT * FROM tests WHERE code = ?');
    $stmt->execute([$pin]);
    $test = $stmt->fetch();
} catch (PDOException $e) {
    $test = false; // tests are not set up yet
}
if ($test) {
    if ($test['status'] !== 'open') {
        json_error('This test has been closed by your teacher.', 404);
    }
    $mode = test_login_mode($test);
    if ($mode === 'google' && GOOGLE_CLIENT_ID === '') {
        json_error('Google sign-in is not set up on this server. Ask your teacher.', 503);
    }
    json_response([
        'kind' => 'test',
        'login' => $mode,
        'require_id' => $mode === 'id',
        'google_client_id' => $mode === 'google' ? GOOGLE_CLIENT_ID : null,
        'allowed_domain' => $mode === 'google' ? ($test['allowed_domain'] ?: null) : null,
    ]);
}

join_record_failure($pdo);
json_error('No active game or test with that code.', 404);
