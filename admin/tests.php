<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/tests.php';

require_admin();
$pdo = get_pdo();

$tests = $pdo->query(
    'SELECT t.id, t.code, t.status, t.require_id, t.google_login, t.allowed_domain, t.pass_mark, t.restricted, t.time_limit_minutes, t.created_at, q.title,
            (SELECT COUNT(*) FROM test_students ts WHERE ts.test_id = t.id) AS chosen,
            (SELECT COUNT(*) FROM test_attempts a WHERE a.test_id = t.id) AS started,
            (SELECT COUNT(*) FROM test_attempts a WHERE a.test_id = t.id AND a.submitted_at IS NOT NULL) AS submitted,
            (SELECT AVG(a.score / a.total * 100) FROM test_attempts a WHERE a.test_id = t.id AND a.submitted_at IS NOT NULL AND a.total > 0) AS avg_pct
     FROM tests t JOIN quizzes q ON q.id = t.quiz_id ORDER BY t.id DESC LIMIT 200'
)->fetchAll();
?>
<?php admin_header('Tests', 'tests', true); ?>
  <h1>Tests</h1>
  <p class="muted-left">A test shows all questions on one page. Students submit once and are marked straight away with feedback and a grade. Start one from <a href="../host/index.php">Host a game</a> with <em>Give as test</em>.</p>
  <?php if (!$tests): ?>
    <p class="empty-state">No tests yet.</p>
  <?php else: ?>
    <div class="card" style="padding:0;overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Created</th><th>Quiz</th><th>Code</th><th>Status</th><th class="num">Submitted</th><th class="num">Average</th><th>Login</th><th>Time limit</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tests as $t): ?>
          <tr>
            <td><?= htmlspecialchars(date('d M Y, H:i', strtotime($t['created_at']))) ?></td>
            <td><?= htmlspecialchars($t['title']) ?></td>
            <td><?= htmlspecialchars($t['code']) ?></td>
            <td><span class="pill <?= $t['status'] === 'open' ? 'pill-open' : 'pill-done' ?>"><?= $t['status'] === 'open' ? 'Open' : 'Closed' ?></span></td>
            <td class="num"><?= (int) $t['submitted'] ?> of <?= (int) $t['started'] ?></td>
            <td class="num"><?= $t['avg_pct'] !== null ? test_pct_text((float) $t['avg_pct']) : '–' ?></td>
            <td><?php $m = test_login_mode($t); ?><?= $m === 'google' ? 'Google' . ($t['allowed_domain'] ? ' (@' . htmlspecialchars($t['allowed_domain']) . ')' : '') : ($m === 'id' ? 'Student ID' : 'Name only') ?><?= (int) $t['restricted'] === 1 ? ' &middot; ' . (int) $t['chosen'] . ' chosen' : '' ?></td>
            <td><?= test_time_limit_minutes($t) !== null ? (int) test_time_limit_minutes($t) . ' min' : 'None' ?></td>
            <td><a class="btn btn-secondary btn-sm" href="test_results.php?id=<?= (int) $t['id'] ?>">Results</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php admin_footer(); ?>
