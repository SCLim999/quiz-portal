<?php
declare(strict_types=1);

/*
 * Login log: one row for every sign-in attempt, successful or not, shown to teachers on the "Login logs" page.
 * Passwords are never stored. Logging can never break a login: any problem here is silently ignored.
 */
const LOGIN_LOG_KEEP_DAYS = 180;

// Where the sign-in happened.
const LOGIN_LOG_AREAS = [
    'admin' => 'Teacher login',
    'student' => 'Student sign-in',
    'game' => 'Joining a game',
    'test' => 'Taking a test',
    'password' => 'Password change',
];

/** Records one attempt. $identity is what was typed or verified (username, student ID or email), never a password. */
function login_log(PDO $pdo, string $area, string $method, ?string $identity, bool $success, ?string $detail = null): void
{
    try {
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
        $ua = substr(trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255);
        $pdo->prepare('INSERT INTO login_log (area, method, identity, success, detail, ip, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([
                $area,
                $method,
                $identity === null || $identity === '' ? null : mb_substr($identity, 0, 190),
                $success ? 1 : 0,
                $detail === null ? null : mb_substr($detail, 0, 200),
                $ip,
                $ua === '' ? null : $ua,
            ]);
        if (mt_rand(1, 200) === 1) { // tidy up now and then so the table does not grow forever
            $pdo->prepare('DELETE FROM login_log WHERE created_at < ?')->execute([date('Y-m-d H:i:s', time() - LOGIN_LOG_KEEP_DAYS * 86400)]);
        }
    } catch (Throwable $e) {
        // the login log table may not exist yet (database update not run): never block a sign-in because of it
    }
}

/** "Chrome on Windows" from a browser's user-agent text. */
function login_log_device(?string $ua): string
{
    $ua = (string) $ua;
    if ($ua === '') {
        return '';
    }
    $browser = 'Other browser';
    foreach (['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'SamsungBrowser/' => 'Samsung Internet', 'Chrome/' => 'Chrome', 'CriOS/' => 'Chrome', 'Safari/' => 'Safari'] as $needle => $name) {
        if (strpos($ua, $needle) !== false) {
            $browser = $name;
            break;
        }
    }
    $os = 'other system';
    foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Mac OS X' => 'Mac', 'CrOS' => 'Chromebook', 'Linux' => 'Linux'] as $needle => $name) {
        if (strpos($ua, $needle) !== false) {
            $os = $name;
            break;
        }
    }
    return $browser . ' on ' . $os;
}

/** Turns the page's filter choices (from the URL) into a WHERE clause: [sql, params, cleaned filter values]. */
function login_log_filters(array $in): array
{
    $where = [];
    $params = [];
    $clean = ['area' => '', 'method' => '', 'result' => '', 'q' => '', 'from' => '', 'to' => ''];

    $area = (string) ($in['area'] ?? '');
    if (isset(LOGIN_LOG_AREAS[$area])) {
        $where[] = 'area = ?';
        $params[] = $clean['area'] = $area;
    }
    $method = (string) ($in['method'] ?? '');
    if (in_array($method, ['password', 'google'], true)) {
        $where[] = 'method = ?';
        $params[] = $clean['method'] = $method;
    }
    $result = (string) ($in['result'] ?? '');
    if ($result === 'ok' || $result === 'fail') {
        $where[] = 'success = ?';
        $params[] = $result === 'ok' ? 1 : 0;
        $clean['result'] = $result;
    }
    $q = mb_substr(trim((string) ($in['q'] ?? '')), 0, 100);
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_' . chr(92)) . '%';
        $where[] = '(identity LIKE ? OR ip LIKE ? OR detail LIKE ?)';
        array_push($params, $like, $like, $like);
        $clean['q'] = $q;
    }
    $from = (string) ($in['from'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && strtotime($from) !== false) {
        $where[] = 'created_at >= ?';
        $params[] = $from . ' 00:00:00';
        $clean['from'] = $from;
    }
    $to = (string) ($in['to'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) && strtotime($to) !== false) {
        $where[] = 'created_at < ?';
        $params[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
        $clean['to'] = $to;
    }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params, $clean];
}
