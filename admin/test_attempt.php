<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/tests.php';

require_admin();
$pdo = get_pdo();

$attemptId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT a.*, t.pass_mark, t.id AS test_id, q.title FROM test_attempts a JOIN tests t ON t.id = a.test_id JOIN quizzes q ON q.id = t.quiz_id WHERE a.id = ?'
);
$stmt->execute([$attemptId]);
$attempt = $stmt->fetch();
if (!$attempt || $attempt['submitted_at'] === null) {
    http_response_code(404);
    die('Result not found.');
}
$grade = test_grade((int) $attempt['score'], (int) $attempt['total'], (int) $attempt['pass_mark']);
$answers = test_attempt_answers($pdo, $attemptId);
?>
<?php admin_header('Test result', 'tests', true); ?>
  <p><a href="test_results.php?id=<?= (int) $attempt['test_id'] ?>">&larr; All results</a></p>
  <h1><?= htmlspecialchars($attempt['name']) ?></h1>
  <p class="muted-left"><?= htmlspecialchars($attempt['title']) ?><?= ($attempt['student_id'] ?? $attempt['email']) ? ' &middot; ' . htmlspecialchars((string) ($attempt['student_id'] ?? $attempt['email'])) : '' ?> &middot; Submitted <?= htmlspecialchars(date('d M Y, H:i', strtotime($attempt['submitted_at']))) ?></p>
  <div class="card result-card">
    <div class="rc-main"><div class="rc-score"><span class="rc-num"><?= (int) $attempt['score'] ?></span><span class="rc-of"> / <?= (int) $attempt['total'] ?></span></div><div class="rc-label">marks</div></div>
    <div class="rc-side">
      <div class="rc-pct"><?= test_pct_text($grade['pct']) ?></div>
      <div class="rc-badges"><span class="grade-badge grade-<?= strtolower($grade['letter']) ?>">Grade <?= $grade['letter'] ?></span><span class="pill <?= $grade['passed'] ? 'pill-done' : 'pill-low' ?>"><?= $grade['passed'] ? 'Pass' : 'Fail' ?></span></div>
    </div>
  </div>
  <h2>Answers</h2>
  <?php test_render_review($answers); ?>
<?php admin_footer(); ?>
