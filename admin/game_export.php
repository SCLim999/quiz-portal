<?php
require_once __DIR__ . '/../includes/auth.php';

require_admin();
$pdo = get_pdo();

$gameId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT g.pin, g.created_at, q.title FROM games g JOIN quizzes q ON q.id = g.quiz_id WHERE g.id = ?');
$stmt->execute([$gameId]);
$game = $stmt->fetch();
if (!$game) {
    http_response_code(404);
    die('Game not found.');
}

$stmt = $pdo->prepare(
    'SELECT p.nickname, p.student_id, p.score, COUNT(a.id) AS answered, COALESCE(SUM(a.is_correct), 0) AS correct, AVG(a.answer_time_ms) AS avg_ms
     FROM players p LEFT JOIN answers a ON a.player_id = p.id
     WHERE p.game_id = ? GROUP BY p.id ORDER BY p.score DESC, p.id ASC'
);
$stmt->execute([$gameId]);

// Stop spreadsheet apps from treating a nickname like =SUM(...) as a formula.
function csv_safe(string $v): string
{
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

$filename = 'game-' . $game['pin'] . '-' . date('Ymd', strtotime($game['created_at'])) . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Quiz', $game['title']]);
fputcsv($out, ['Game code', $game['pin']]);
fputcsv($out, ['Date', $game['created_at']]);
fputcsv($out, []);
fputcsv($out, ['Rank', 'Student ID', 'Name', 'Score', 'Correct answers', 'Questions answered', 'Average answer time (s)']);
foreach ($stmt->fetchAll() as $i => $p) {
    fputcsv($out, [
        $i + 1,
        csv_safe((string) ($p['student_id'] ?? '')),
        csv_safe((string) $p['nickname']),
        (int) $p['score'],
        (int) $p['correct'],
        (int) $p['answered'],
        $p['avg_ms'] !== null ? round((float) $p['avg_ms'] / 1000, 1) : '',
    ]);
}
fclose($out);
