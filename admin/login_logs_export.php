<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/loginlog.php';

require_admin();
$pdo = get_pdo();

[$whereSql, $params] = login_log_filters($_GET);
$stmt = $pdo->prepare("SELECT * FROM login_log $whereSql ORDER BY id DESC LIMIT 20000");
$stmt->execute($params);

// Stop spreadsheet apps from treating a value like =SUM(...) as a formula.
function csv_safe(string $v): string
{
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="login-log-' . date('Ymd-His') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Time', 'Where', 'How', 'Who', 'Result', 'Details', 'Address', 'Device'], ',', '"', '');
while ($r = $stmt->fetch()) {
    fputcsv($out, [
        $r['created_at'],
        LOGIN_LOG_AREAS[$r['area']] ?? $r['area'],
        $r['method'] === 'google' ? 'Google' : 'Password',
        csv_safe((string) $r['identity']),
        (int) $r['success'] === 1 ? 'Signed in' : 'Failed',
        csv_safe((string) $r['detail']),
        $r['ip'],
        login_log_device($r['user_agent']),
    ], ',', '"', '');
}
fclose($out);
