<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tests.php';

require_admin();
$pdo = get_pdo();

$testId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT t.*, q.title FROM tests t JOIN quizzes q ON q.id = t.quiz_id WHERE t.id = ?');
$stmt->execute([$testId]);
$test = $stmt->fetch();
if (!$test) {
    http_response_code(404);
    die('Test not found.');
}

$stmt = $pdo->prepare('SELECT * FROM test_attempts WHERE test_id = ? AND submitted_at IS NOT NULL ORDER BY name ASC');
$stmt->execute([$testId]);
$attempts = $stmt->fetchAll();

// Which questions each student got right (1) or wrong (0), so the sheet can be marked up further.
$perQuestion = [];
$maxQ = 0;
if ($attempts) {
    $ids = implode(',', array_map('intval', array_column($attempts, 'id')));
    foreach ($pdo->query("SELECT attempt_id, position, is_correct FROM test_answers WHERE attempt_id IN ($ids)") as $r) {
        $perQuestion[(int) $r['attempt_id']][(int) $r['position']] = (int) $r['is_correct'];
        $maxQ = max($maxQ, (int) $r['position'] + 1);
    }
}

// Stop spreadsheet apps from treating a name like =SUM(...) as a formula.
function csv_safe(string $v): string
{
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="test-' . $test['code'] . '-' . date('Ymd', strtotime($test['created_at'])) . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Test', $test['title']]);
fputcsv($out, ['Code', $test['code']]);
fputcsv($out, ['Pass mark (%)', $test['pass_mark']]);
fputcsv($out, []);
$head = ['Student ID', 'Email', 'Name', 'Score', 'Out of', 'Percent', 'Grade', 'Result', 'Submitted', 'Time taken (min:sec)', 'Time ran out', 'Left window (times)', 'Auto-submitted for leaving'];
for ($i = 1; $i <= $maxQ; $i++) {
    $head[] = 'Q' . $i;
}
fputcsv($out, $head);
foreach ($attempts as $a) {
    $g = test_grade((int) $a['score'], (int) $a['total'], (int) $test['pass_mark']);
    $row = [csv_safe((string) ($a['student_id'] ?? '')), csv_safe((string) ($a['email'] ?? '')), csv_safe((string) $a['name']), (int) $a['score'], (int) $a['total'], $g['pct'], $g['letter'], $g['passed'] ? 'Pass' : 'Fail', $a['submitted_at'], test_format_duration((int) (strtotime($a['submitted_at']) - strtotime($a['started_at']))), (int) $a['timed_out'] === 1 ? 'Yes' : 'No', (int) $a['leave_count'], $a['submit_reason'] === 'left' ? 'Yes' : 'No'];
    for ($i = 0; $i < $maxQ; $i++) {
        $row[] = $perQuestion[(int) $a['id']][$i] ?? '';
    }
    fputcsv($out, $row);
}
fclose($out);
