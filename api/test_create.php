<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/tests.php';

require_admin('../admin/login.php');
$pdo = get_pdo();

$quizId = (int) ($_POST['quiz_id'] ?? 0);
$stmt = $pdo->prepare('SELECT id FROM quizzes WHERE id = ?');
$stmt->execute([$quizId]);
if (!$stmt->fetch()) {
    http_response_code(404);
    die('Quiz not found.');
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE quiz_id = ?');
$stmt->execute([$quizId]);
if ((int) $stmt->fetchColumn() === 0) {
    http_response_code(400);
    die('This quiz has no questions yet.');
}

$passMark = max(1, min(100, (int) ($_POST['pass_mark'] ?? 50)));
$login = (string) ($_POST['login'] ?? (!empty($_POST['require_id']) ? 'id' : 'name'));
$requireId = $login === 'id' ? 1 : 0;
$googleLogin = 0;
$domain = null;
$rosterOnly = 0;
if ($login === 'google') {
    if (GOOGLE_CLIENT_ID === '') {
        http_response_code(400);
        die('Google sign-in is not set up on this server yet (GOOGLE_CLIENT_ID is missing in config.local.php).');
    }
    $googleLogin = 1;
    if (!empty($_POST['roster_only'])) {
        $withEmail = (int) $pdo->query('SELECT COUNT(*) FROM students WHERE email IS NOT NULL')->fetchColumn();
        if ($withEmail === 0) {
            http_response_code(400);
            die('No student has a Google email yet. Add your class list with emails on the Students page first, or untick "Only students on my class list".');
        }
        $rosterOnly = 1;
    }
    $rawDomain = trim((string) ($_POST['allowed_domain'] ?? ''));
    if ($rawDomain !== '') {
        $domain = test_clean_domain($rawDomain);
        if ($domain === null) {
            http_response_code(400);
            die('That school domain does not look right. Use something like student.myschool.edu.my, or leave it empty to allow any Google account.');
        }
    }
}
$minutes = (int) ($_POST['time_limit'] ?? 0);
$timeLimit = in_array($minutes, TEST_TIME_CHOICES, true) ? $minutes : null;
$leaveAction = (int) ($_POST['leave_action'] ?? 0);
if (!isset(TEST_LEAVE_MODES[$leaveAction])) {
    $leaveAction = 0;
}
$shuffleMode = (!empty($_POST['shuffle_questions']) ? TEST_SHUFFLE_QUESTIONS : 0) | (!empty($_POST['shuffle_options']) ? TEST_SHUFFLE_OPTIONS : 0);
$code = test_generate_code($pdo);

$pdo->prepare('INSERT INTO tests (quiz_id, code, require_id, pass_mark, google_login, allowed_domain, roster_only, time_limit_minutes, leave_action, shuffle_mode) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([$quizId, $code, $requireId, $passMark, $googleLogin, $domain, $rosterOnly, $timeLimit, $leaveAction, $shuffleMode]);

header('Location: ../admin/test_results.php?id=' . (int) $pdo->lastInsertId() . '&new=1');
exit;
