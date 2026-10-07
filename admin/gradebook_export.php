<?php
require_once __DIR__ . '/../includes/auth.php';

require_admin();
$pdo = get_pdo();

$quizId = (int) ($_GET['quiz'] ?? 0);
$quizSql = $quizId > 0 ? ' AND g.quiz_id = ' . $quizId : '';

$games = $pdo->query(
    "SELECT g.id, g.pin, g.created_at, q.title FROM games g JOIN quizzes q ON q.id = g.quiz_id
     WHERE g.status = 'ended'$quizSql ORDER BY g.created_at, g.id"
)->fetchAll();

$rows = $pdo->query(
    "SELECT p.student_id, p.nickname, p.game_id, p.score FROM players p JOIN games g ON g.id = p.game_id AND g.status = 'ended'
     WHERE p.student_id IS NOT NULL$quizSql ORDER BY p.student_id"
)->fetchAll();

$students = [];
foreach ($rows as $r) {
    $students[$r['student_id']]['name'] = $r['nickname'];
    $students[$r['student_id']]['scores'][(int) $r['game_id']] = (int) $r['score'];
}

// Stop spreadsheet apps from treating a name like =SUM(...) as a formula.
function gradebook_safe(string $v): string
{
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="gradebook-' . date('Ymd') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");

$head = ['Student ID', 'Name'];
foreach ($games as $g) {
    $head[] = date('Y-m-d', strtotime($g['created_at'])) . ' ' . $g['title'] . ' (' . $g['pin'] . ')';
}
array_push($head, 'Games played', 'Total score', 'Average score');
fputcsv($out, array_map('gradebook_safe', $head));

foreach ($students as $id => $s) {
    $line = [gradebook_safe((string) $id), gradebook_safe((string) $s['name'])];
    $sum = 0;
    $played = 0;
    foreach ($games as $g) {
        $score = $s['scores'][(int) $g['id']] ?? null;
        $line[] = $score ?? '';
        if ($score !== null) {
            $sum += $score;
            $played++;
        }
    }
    array_push($line, $played, $sum, $played ? (int) round($sum / $played) : '');
    fputcsv($out, $line);
}
fclose($out);
