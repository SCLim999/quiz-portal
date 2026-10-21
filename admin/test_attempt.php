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
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid() && ($_POST['action'] ?? '') === 'reset') {
    $pdo->prepare('DELETE FROM test_attempts WHERE id = ?')->execute([$attemptId]);
    $_SESSION['flash'] = ['success', 'The attempt was deleted. The student can open the test again and start from scratch.'];
    header('Location: test_results.php?id=' . (int) $attempt['test_id']);
    exit;
}
$stmt = $pdo->prepare('SELECT kind, detail, created_at FROM test_events WHERE attempt_id = ? ORDER BY id');
$stmt->execute([$attemptId]);
$events = $stmt->fetchAll();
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
  <h2>Activity during the test</h2>
  <?php if ($attempt['submit_reason'] === 'left'): ?><p class="error">This test was submitted automatically because the student left the test window.</p><?php endif; ?>
  <?php if ((int) $attempt['timed_out'] === 1): ?><p class="error">This test was submitted automatically because the time limit ran out.</p><?php endif; ?>
  <?php if (!$events): ?>
    <p class="muted-left">Nothing unusual was recorded<?= (int) $attempt['leave_count'] === 0 ? '' : ''; ?>.</p>
  <?php else: ?>
    <div class="table-wrap" style="max-width:640px">
      <table class="data-table">
        <thead><tr><th>Time</th><th>What happened</th><th>Details</th></tr></thead>
        <tbody>
        <?php foreach ($events as $ev): ?>
          <tr><td style="white-space:nowrap"><?= htmlspecialchars(date('H:i:s', strtotime($ev['created_at']))) ?></td><td><?= htmlspecialchars(TEST_EVENT_LABELS[$ev['kind']] ?? $ev['kind']) ?></td><td><?= htmlspecialchars((string) $ev['detail']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <form method="post" style="margin:14px 0 4px" onsubmit="return confirm('Delete this attempt so the student can start the test again? Their answers and result are removed.');">
    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
    <input type="hidden" name="action" value="reset">
    <button type="submit" class="btn btn-secondary btn-sm">Reset: let this student take the test again</button>
  </form>

  <h2>Answers</h2>
  <?php test_render_review($answers, true); ?>
<?php admin_footer(); ?>
