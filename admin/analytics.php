<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();
$pdo = get_pdo();

$quizzes = $pdo->query('SELECT id, title FROM quizzes ORDER BY title')->fetchAll();
$quizId = (int) ($_GET['quiz'] ?? 0);
$quizSql = $quizId > 0 ? ' AND g.quiz_id = ' . $quizId : '';

$totals = $pdo->query(
    "SELECT COUNT(DISTINCT g.id) AS games, COUNT(DISTINCT p.id) AS players, COUNT(DISTINCT p.student_id) AS students, ROUND(AVG(p.score)) AS avg_score
     FROM games g LEFT JOIN players p ON p.game_id = g.id WHERE g.status = 'ended'$quizSql"
)->fetch();
$acc = $pdo->query(
    "SELECT COUNT(a.id) AS answered, COALESCE(SUM(a.is_correct), 0) AS correct, AVG(a.answer_time_ms) AS avg_ms
     FROM answers a JOIN games g ON g.id = a.game_id WHERE g.status = 'ended'$quizSql"
)->fetch();
$accuracy = (int) $acc['answered'] > 0 ? (int) round($acc['correct'] / $acc['answered'] * 100) : null;

$hardest = $pdo->query(
    "SELECT q.question_text, qz.title, COUNT(a.id) AS answered, SUM(a.is_correct) AS correct
     FROM answers a JOIN questions q ON q.id = a.question_id JOIN quizzes qz ON qz.id = q.quiz_id JOIN games g ON g.id = a.game_id
     WHERE g.status = 'ended'$quizSql
     GROUP BY q.id HAVING COUNT(a.id) >= 3
     ORDER BY SUM(a.is_correct) / COUNT(a.id) ASC, COUNT(a.id) DESC LIMIT 10"
)->fetchAll();

$byQuiz = $pdo->query(
    "SELECT qz.title, COUNT(DISTINCT g.id) AS games, COUNT(a.id) AS answered, COALESCE(SUM(a.is_correct), 0) AS correct
     FROM quizzes qz JOIN games g ON g.quiz_id = qz.id AND g.status = 'ended' LEFT JOIN answers a ON a.game_id = g.id
     GROUP BY qz.id ORDER BY games DESC, qz.title LIMIT 20"
)->fetchAll();

$scores = $pdo->query(
    "SELECT p.student_id, MAX(p.nickname) AS name, COUNT(*) AS games, ROUND(AVG(p.score)) AS avg_score, MAX(p.best_streak) AS best_streak
     FROM players p JOIN games g ON g.id = p.game_id AND g.status = 'ended'
     WHERE p.student_id IS NOT NULL$quizSql GROUP BY p.student_id"
)->fetchAll();
$answers = $pdo->query(
    "SELECT p.student_id, COUNT(a.id) AS answered, COALESCE(SUM(a.is_correct), 0) AS correct, AVG(a.answer_time_ms) AS avg_ms
     FROM answers a JOIN players p ON p.id = a.player_id JOIN games g ON g.id = p.game_id AND g.status = 'ended'
     WHERE p.student_id IS NOT NULL$quizSql GROUP BY p.student_id"
)->fetchAll();
$ans = [];
foreach ($answers as $r) {
    $ans[$r['student_id']] = $r;
}
$students = [];
foreach ($scores as $r) {
    $a = $ans[$r['student_id']] ?? ['answered' => 0, 'correct' => 0, 'avg_ms' => null];
    $r['answered'] = (int) $a['answered'];
    $r['accuracy'] = $r['answered'] > 0 ? (int) round($a['correct'] / $a['answered'] * 100) : null;
    $r['avg_sec'] = $a['avg_ms'] !== null ? round((float) $a['avg_ms'] / 1000, 1) : null;
    $students[] = $r;
}
usort($students, fn($x, $y) => ($x['accuracy'] ?? 101) <=> ($y['accuracy'] ?? 101));
?>
<?php admin_header('Analytics', 'analytics', true); ?>
  <div class="list-header">
    <h1>Class analytics</h1>
    <div class="analytics-actions">
      <form method="get" class="inline-filter">
        <select name="quiz" onchange="this.form.submit()" aria-label="Filter by quiz">
          <option value="0">All quizzes</option>
          <?php foreach ($quizzes as $qz): ?>
            <option value="<?= (int) $qz['id'] ?>"<?= (int) $qz['id'] === $quizId ? ' selected' : '' ?>><?= htmlspecialchars($qz['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <a class="btn btn-secondary" href="gradebook_export.php<?= $quizId ? '?quiz=' . $quizId : '' ?>">Download gradebook (CSV)</a>
    </div>
  </div>

  <div class="stat-grid">
    <div class="stat-card"><div class="stat-num"><?= (int) $totals['games'] ?></div><div class="stat-label">Finished games</div></div>
    <div class="stat-card"><div class="stat-num"><?= (int) $totals['students'] ?></div><div class="stat-label">Students with accounts<br><small><?= (int) $totals['players'] ?> player seats in total</small></div></div>
    <div class="stat-card"><div class="stat-num"><?= $accuracy !== null ? $accuracy . '%' : '–' ?></div><div class="stat-label">Answers correct</div></div>
    <div class="stat-card"><div class="stat-num"><?= $totals['avg_score'] !== null ? (int) $totals['avg_score'] : '–' ?></div><div class="stat-label">Average score</div></div>
  </div>

  <h2>Hardest questions</h2>
  <?php if (!$hardest): ?>
    <p class="empty-state">Not enough answers yet (a question needs at least 3).</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Question</th><th>Quiz</th><th class="num">Answered</th><th>Correct</th></tr></thead>
        <tbody>
        <?php foreach ($hardest as $h): $pct = (int) round($h['correct'] / $h['answered'] * 100); ?>
          <tr>
            <td><?= htmlspecialchars(mb_strimwidth($h['question_text'], 0, 110, '…')) ?></td>
            <td><?= htmlspecialchars($h['title']) ?></td>
            <td class="num"><?= (int) $h['answered'] ?></td>
            <td><div class="meter"><span style="width:<?= $pct ?>%" class="<?= $pct < 50 ? 'low' : ($pct < 75 ? 'mid' : 'high') ?>"></span></div> <?= $pct ?>%</td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <h2>Students</h2>
  <?php if (!$students): ?>
    <p class="empty-state">No finished games with logged-in students yet. Host a game with "Require student login" ticked.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Student ID</th><th>Name</th><th class="num">Games</th><th class="num">Avg score</th><th>Accuracy</th><th class="num">Avg answer time</th><th class="num">Best streak</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($students as $s): $a = $s['accuracy']; ?>
          <tr>
            <td><?= htmlspecialchars($s['student_id']) ?></td>
            <td><?= htmlspecialchars($s['name']) ?></td>
            <td class="num"><?= (int) $s['games'] ?></td>
            <td class="num"><?= (int) $s['avg_score'] ?></td>
            <td><?php if ($a !== null): ?><div class="meter"><span style="width:<?= $a ?>%" class="<?= $a < 50 ? 'low' : ($a < 75 ? 'mid' : 'high') ?>"></span></div> <?= $a ?>%<?php else: ?>–<?php endif; ?></td>
            <td class="num"><?= $s['avg_sec'] !== null ? $s['avg_sec'] . ' s' : '–' ?></td>
            <td class="num"><?= (int) $s['best_streak'] ?></td>
            <td><?php if ($a !== null && $a < 50 && $s['answered'] >= 5): ?><span class="pill pill-low">Needs attention</span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="hint">Sorted from lowest accuracy, so students who may need help appear first. "Needs attention" means under 50% correct over at least 5 answers.</p>
  <?php endif; ?>

  <?php if (!$quizId && $byQuiz): ?>
    <h2>By quiz</h2>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Quiz</th><th class="num">Games</th><th>Answers correct</th></tr></thead>
        <tbody>
        <?php foreach ($byQuiz as $b): $p = $b['answered'] > 0 ? (int) round($b['correct'] / $b['answered'] * 100) : null; ?>
          <tr>
            <td><?= htmlspecialchars($b['title']) ?></td>
            <td class="num"><?= (int) $b['games'] ?></td>
            <td><?php if ($p !== null): ?><div class="meter"><span style="width:<?= $p ?>%" class="<?= $p < 50 ? 'low' : ($p < 75 ? 'mid' : 'high') ?>"></span></div> <?= $p ?>%<?php else: ?>–<?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php admin_footer(); ?>
