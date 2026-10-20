<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid()) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'close' || $action === 'reopen') {
        $pdo->prepare('UPDATE tests SET status = ? WHERE id = ?')->execute([$action === 'close' ? 'closed' : 'open', $testId]);
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM tests WHERE id = ?')->execute([$testId]);
        header('Location: tests.php');
        exit;
    }
    header('Location: test_results.php?id=' . $testId);
    exit;
}

$stmt = $pdo->prepare(
    'SELECT * FROM test_attempts WHERE test_id = ?
     ORDER BY (submitted_at IS NULL), (score / NULLIF(total, 0)) DESC, name ASC'
);
$stmt->execute([$testId]);
$attempts = $stmt->fetchAll();

$passMark = (int) $test['pass_mark'];
$done = array_values(array_filter($attempts, fn($a) => $a['submitted_at'] !== null));
$pcts = array_map(fn($a) => test_grade((int) $a['score'], (int) $a['total'], $passMark)['pct'], $done);
$passed = count(array_filter($done, fn($a) => test_grade((int) $a['score'], (int) $a['total'], $passMark)['passed']));
$dist = array_fill_keys(array_column(TEST_GRADES, 1), 0);
foreach ($done as $a) {
    $dist[test_grade((int) $a['score'], (int) $a['total'], $passMark)['letter']]++;
}

$stmt = $pdo->prepare(
    'SELECT ans.position, MIN(ans.question_text) AS text, COUNT(*) AS n, SUM(ans.is_correct) AS correct, SUM(ans.selected = \'\') AS blank
     FROM test_answers ans JOIN test_attempts a ON a.id = ans.attempt_id
     WHERE a.test_id = ? AND a.submitted_at IS NOT NULL GROUP BY ans.position ORDER BY ans.position'
);
$stmt->execute([$testId]);
$qstats = $stmt->fetchAll();

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$joinUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . layout_base() . '/j/' . $test['code'];
?>
<?php admin_header('Test results', 'tests', true); ?>
  <h1><?= htmlspecialchars($test['title']) ?> <span class="pill <?= $test['status'] === 'open' ? 'pill-open' : 'pill-done' ?>"><?= $test['status'] === 'open' ? 'Open' : 'Closed' ?></span></h1>
  <?php if (!empty($_GET['new'])): ?><p class="success">Test created. Give students the code or link below. They can type the code on the join page or scan the QR code.</p><?php endif; ?>

  <div class="card share-box" style="margin-bottom:18px;">
    <div class="share-qr" id="share-qr"></div>
    <div>
      <div class="muted-left" style="margin:0;">Test code</div>
      <div class="share-code"><?= htmlspecialchars($test['code']) ?></div>
      <div class="muted-left" style="margin:6px 0 0;">Link: <a href="<?= htmlspecialchars($joinUrl) ?>"><?= htmlspecialchars(preg_replace('#^https?://#', '', $joinUrl)) ?></a></div>
      <div class="muted-left" style="margin:2px 0 0;"><?php $mode = test_login_mode($test); ?><?= $mode === 'google' ? 'Students sign in with Google (' . ($test['allowed_domain'] ? '@' . htmlspecialchars($test['allowed_domain']) . ' accounts only' : 'any Google account') . ((int) $test['roster_only'] === 1 ? ', only students on the class list' : '') . ')' : ($mode === 'id' ? 'Students log in with their student ID' : 'Students enter their name') ?> &middot; Pass mark <?= $passMark ?>% &middot; Created <?= htmlspecialchars(date('d M Y, H:i', strtotime($test['created_at']))) ?></div>
    </div>
    <form method="post" style="margin-left:auto;display:flex;gap:8px;flex-wrap:wrap;">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
      <button class="btn btn-secondary btn-sm" name="action" value="<?= $test['status'] === 'open' ? 'close' : 'reopen' ?>"><?= $test['status'] === 'open' ? 'Close test' : 'Reopen test' ?></button>
      <a class="btn btn-secondary btn-sm" href="test_export.php?id=<?= $testId ?>">Download CSV</a>
      <button class="btn btn-danger btn-sm" name="action" value="delete" onclick="return confirm('Delete this test and all its results? This cannot be undone.');">Delete</button>
    </form>
  </div>

  <div class="stat-grid">
    <div class="stat-card"><div class="stat-num"><?= count($done) ?></div><div class="stat-label">Submitted<br><small><?= count($attempts) - count($done) ?> still working</small></div></div>
    <div class="stat-card"><div class="stat-num"><?= $pcts ? test_pct_text(array_sum($pcts) / count($pcts)) : '–' ?></div><div class="stat-label">Average mark</div></div>
    <div class="stat-card"><div class="stat-num"><?= $pcts ? test_pct_text(max($pcts)) : '–' ?></div><div class="stat-label">Highest<br><small>Lowest: <?= $pcts ? test_pct_text(min($pcts)) : '–' ?></small></div></div>
    <div class="stat-card"><div class="stat-num"><?= $done ? (int) round($passed / count($done) * 100) . '%' : '–' ?></div><div class="stat-label">Passed<br><small><?= $passed ?> of <?= count($done) ?></small></div></div>
  </div>

  <?php if ($done): ?>
    <h2>Grades</h2>
    <div class="card">
      <?php foreach ($dist as $letter => $n): ?>
        <div class="dist-row"><span class="lbl"><?= $letter ?></span><span class="bar"><span style="width:<?= (int) round($n / count($done) * 100) ?>%"></span></span><span><?= $n ?></span></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <h2>Students</h2>
  <?php if (!$attempts): ?>
    <p class="empty-state">Nobody has started this test yet.</p>
  <?php else: ?>
    <div class="card" style="padding:0;overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>Name</th><th>Student ID / email</th><th class="num">Score</th><th class="num">Mark</th><th>Grade</th><th>Result</th><th>Submitted</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($attempts as $a):
            $isDone = $a['submitted_at'] !== null;
            $g = $isDone ? test_grade((int) $a['score'], (int) $a['total'], $passMark) : null; ?>
          <tr>
            <td><?= htmlspecialchars($a['name']) ?></td>
            <td><?= htmlspecialchars((string) ($a['student_id'] ?? $a['email'] ?? '')) ?></td>
            <td class="num"><?= $isDone ? (int) $a['score'] . ' / ' . (int) $a['total'] : '–' ?></td>
            <td class="num"><?= $isDone ? test_pct_text($g['pct']) : '–' ?></td>
            <td><?= $isDone ? '<span class="grade-badge grade-' . strtolower($g['letter']) . '">' . $g['letter'] . '</span>' : '–' ?></td>
            <td><?= $isDone ? '<span class="pill ' . ($g['passed'] ? 'pill-done' : 'pill-low') . '">' . ($g['passed'] ? 'Pass' : 'Fail') . '</span>' : '<span class="pill pill-open">In progress</span>' ?></td>
            <td><?= $isDone ? htmlspecialchars(date('d M, H:i', strtotime($a['submitted_at']))) : 'Started ' . htmlspecialchars(date('H:i', strtotime($a['started_at']))) ?></td>
            <td><?= $isDone ? '<a class="btn btn-secondary btn-sm" href="test_attempt.php?id=' . (int) $a['id'] . '">View</a>' : '' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($qstats): ?>
    <h2>Question analysis</h2>
    <p class="muted-left">How many students got each question right. Low percentages show what to re-teach.</p>
    <div class="card" style="padding:0;overflow-x:auto;">
      <table class="data-table">
        <thead><tr><th>#</th><th>Question</th><th>Correct</th><th class="num">Not answered</th></tr></thead>
        <tbody>
        <?php foreach ($qstats as $s): $p = (int) round($s['correct'] / max(1, $s['n']) * 100); ?>
          <tr>
            <td><?= (int) $s['position'] + 1 ?></td>
            <td><?= htmlspecialchars(mb_strimwidth((string) $s['text'], 0, 110, '…')) ?></td>
            <td style="white-space:nowrap"><span class="qstat-bar"><span style="width:<?= $p ?>%"></span></span><?= $p ?>% (<?= (int) $s['correct'] ?> of <?= (int) $s['n'] ?>)</td>
            <td class="num"><?= (int) $s['blank'] ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <script src="../assets/qrcode.js?v=<?= asset_v('assets/qrcode.js') ?>"></script>
  <script>
    (function () {
      try {
        var qr = qrcode(0, 'M');
        qr.addData(<?= json_encode($joinUrl) ?>);
        qr.make();
        document.getElementById('share-qr').innerHTML = qr.createSvgTag({ cellSize: 6, margin: 2, scalable: true });
      } catch (e) { /* the code and link are still shown */ }
    })();
  </script>
<?php admin_footer(); ?>
