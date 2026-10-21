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

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid()) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'shuffle') {
        $mode = (!empty($_POST['shuffle_questions']) ? TEST_SHUFFLE_QUESTIONS : 0) | (!empty($_POST['shuffle_options']) ? TEST_SHUFFLE_OPTIONS : 0);
        $pdo->prepare('UPDATE tests SET shuffle_mode = ? WHERE id = ?')->execute([$mode, $testId]);
        $_SESSION['flash'] = ['success', $mode === 0 ? 'Every student will now see the questions in the same order. Students who already started keep what they have.' : 'Saved. Students who open the test from now on get their own random order; students who already started keep the order they have.'];
    } elseif ($action === 'leave') {
        $mode = (int) ($_POST['mode'] ?? -1);
        if (!isset(TEST_LEAVE_MODES[$mode])) {
            $_SESSION['flash'] = ['error', 'Choose one of the listed options.'];
        } else {
            $pdo->prepare('UPDATE tests SET leave_action = ? WHERE id = ?')->execute([$mode, $testId]);
            $_SESSION['flash'] = ['success', $mode === 0 ? 'Monitoring is off: leaving the window does nothing.' : 'Saved: ' . TEST_LEAVE_MODES[$mode] . ' when a student leaves the test window.'];
        }
    } elseif ($action === 'reset_attempt') {
        $stmt = $pdo->prepare('DELETE FROM test_attempts WHERE id = ? AND test_id = ?');
        $stmt->execute([(int) ($_POST['attempt_id'] ?? 0), $testId]);
        $_SESSION['flash'] = [$stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'That student\'s attempt was deleted. They can open the test again and start from scratch.' : 'Attempt not found.'];
    } elseif ($action === 'timelimit') {
        $minutes = (int) ($_POST['minutes'] ?? 0);
        if ($minutes !== 0 && !in_array($minutes, TEST_TIME_CHOICES, true)) {
            $_SESSION['flash'] = ['error', 'Choose one of the listed times.'];
        } else {
            $pdo->prepare('UPDATE tests SET time_limit_minutes = ? WHERE id = ?')->execute([$minutes === 0 ? null : $minutes, $testId]);
            $_SESSION['flash'] = ['success', $minutes === 0 ? 'The time limit was removed: students can take as long as they like.' : 'Time limit set to ' . $minutes . ' minutes. Each student\'s time counts from when they open the test.'];
        }
    } elseif ($action === 'access') {
        // Who may take this test: everyone, or only the students ticked in the list.
        $restricted = !empty($_POST['restricted']);
        $chosen = array_values(array_unique(array_map('strval', (array) ($_POST['students'] ?? []))));
        $valid = [];
        if ($chosen) {
            $stmt = $pdo->prepare('SELECT student_id FROM students WHERE student_id IN (' . implode(',', array_fill(0, count($chosen), '?')) . ')');
            $stmt->execute($chosen);
            $valid = $stmt->fetchAll(PDO::FETCH_COLUMN);
        }
        if ($restricted && !$valid) {
            $_SESSION['flash'] = ['error', 'Tick at least one student, or switch back to "Every student".'];
        } else {
            $pdo->beginTransaction();
            if ($restricted) { // the list is only replaced when it is in use, so switching back to everyone keeps it
                $pdo->prepare('DELETE FROM test_students WHERE test_id = ?')->execute([$testId]);
                $ins = $pdo->prepare('INSERT INTO test_students (test_id, student_id) VALUES (?, ?)');
                foreach ($valid as $sid) {
                    $ins->execute([$testId, $sid]);
                }
            }
            $pdo->prepare('UPDATE tests SET restricted = ? WHERE id = ?')->execute([$restricted ? 1 : 0, $testId]);
            $pdo->commit();
            $_SESSION['flash'] = ['success', $restricted ? count($valid) . ' student' . (count($valid) === 1 ? '' : 's') . ' can take this test.' : 'This test is open to every student.'];
        }
    } elseif ($action === 'close' || $action === 'reopen') {
        $pdo->prepare('UPDATE tests SET status = ? WHERE id = ?')->execute([$action === 'close' ? 'closed' : 'open', $testId]);
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM tests WHERE id = ?')->execute([$testId]);
        header('Location: tests.php');
        exit;
    }
    header('Location: test_results.php?id=' . $testId);
    exit;
}

test_expire_attempts($pdo, $test); // students whose time ran out while away are marked from their saved answers

$stmt = $pdo->prepare(
    'SELECT * FROM test_attempts WHERE test_id = ?
     ORDER BY (submitted_at IS NULL), (score / NULLIF(total, 0)) DESC, name ASC'
);
$stmt->execute([$testId]);
$attempts = $stmt->fetchAll();

$passMark = (int) $test['pass_mark'];
$eventCounts = [];
if ($attempts) {
    $evStmt = $pdo->query('SELECT attempt_id, kind, COUNT(*) AS n FROM test_events WHERE attempt_id IN (' . implode(',', array_map('intval', array_column($attempts, 'id'))) . ') GROUP BY attempt_id, kind');
    foreach ($evStmt as $ev) {
        $eventCounts[(int) $ev['attempt_id']][$ev['kind']] = (int) $ev['n'];
    }
}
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
      <div class="muted-left" style="margin:2px 0 0;"><?php $mode = test_login_mode($test); ?><?= $mode === 'google' ? 'Students sign in with Google (' . ($test['allowed_domain'] ? '@' . htmlspecialchars($test['allowed_domain']) . ' accounts only' : 'any Google account') . ((int) $test['roster_only'] === 1 ? ', only students on the class list' : '') . ')' : ($mode === 'id' ? 'Students log in with their student ID' : 'Students enter their name') ?><?= (int) $test['restricted'] === 1 ? ' &middot; Only the students you chose can take it' : '' ?><?= test_time_limit_minutes($test) !== null ? ' &middot; ' . (int) test_time_limit_minutes($test) . ' minute limit' : '' ?> &middot; Pass mark <?= $passMark ?>% &middot; Created <?= htmlspecialchars(date('d M Y, H:i', strtotime($test['created_at']))) ?></div>
    </div>
    <form method="post" style="margin-left:auto;display:flex;gap:8px;flex-wrap:wrap;">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
      <button class="btn btn-secondary btn-sm" name="action" value="<?= $test['status'] === 'open' ? 'close' : 'reopen' ?>"><?= $test['status'] === 'open' ? 'Close test' : 'Reopen test' ?></button>
      <a class="btn btn-secondary btn-sm" href="test_export.php?id=<?= $testId ?>">Download CSV</a>
      <button class="btn btn-danger btn-sm" name="action" value="delete" onclick="return confirm('Delete this test and all its results? This cannot be undone.');">Delete</button>
    </form>
  </div>

  <?php if ($flash): ?><p class="<?= $flash[0] === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($flash[1]) ?></p><?php endif; ?>

  <?php
  $quizQuestions = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ?');
  $quizQuestions->execute([$test['quiz_id']]);
  $linked = count(array_filter($quizQuestions->fetchAll(), 'test_options_refer_to_each_other'));
  ?>
  <div class="card shuffle-card" style="margin-bottom:18px;">
    <strong>Random order for each student</strong>
    <form method="post" class="time-form">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
      <input type="hidden" name="action" value="shuffle">
      <label class="chk"><input type="checkbox" name="shuffle_questions" value="1"<?= ((int) $test['shuffle_mode'] & TEST_SHUFFLE_QUESTIONS) ? ' checked' : '' ?>> Each student sees the questions in a different random order</label>
      <label class="chk"><input type="checkbox" name="shuffle_options" value="1"<?= ((int) $test['shuffle_mode'] & TEST_SHUFFLE_OPTIONS) ? ' checked' : '' ?>> Also put each question's answers (A to D) in a different order</label>
      <button type="submit" class="btn btn-sm">Save</button>
    </form>
    <p class="muted-left">Neighbours cannot follow each other's screens. A student's order stays the same if they refresh, and their result and feedback show the questions in the order they saw. True/false questions keep True first.<?= $linked > 0 ? ' <strong>' . $linked . ' question' . ($linked === 1 ? '' : 's') . ' in this quiz ' . ($linked === 1 ? 'has' : 'have') . ' an answer such as "All of the above" or "A and B"; those keep their answers in the original order.</strong>' : '' ?></p>
  </div>

  <div class="card guard-card" style="margin-bottom:18px;">
    <strong>Cheating controls</strong>
    <form method="post" class="time-form">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
      <input type="hidden" name="action" value="leave">
      <label>If a student leaves the test window
        <select name="mode"><?php foreach (TEST_LEAVE_MODES as $lv => $lvLabel): ?><option value="<?= $lv ?>"<?= (int) $test['leave_action'] === $lv ? ' selected' : '' ?>><?= htmlspecialchars($lvLabel) ?></option><?php endforeach; ?></select>
      </label>
      <button type="submit" class="btn btn-sm">Save</button>
    </form>
    <p class="muted-left">"Leaving" means switching tab, minimising the browser, pressing Alt+Tab, or clicking into another window or app. Their answers so far are marked and submitted automatically. While a monitored test runs, copying, pasting, right-click, printing and developer-tool keys are switched off, and every time a student leaves or tries one of these is recorded below. These controls make cheating much harder but cannot see another device or person, so they work best together with a time limit. If a student's test ended by accident, use <em>Reset</em> beside their name to let them start again.</p>
  </div>

  <?php $limit = test_time_limit_minutes($test); ?>
  <div class="card time-card" style="margin-bottom:18px;">
    <strong>Time limit</strong>
    <form method="post" class="time-form">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
      <input type="hidden" name="action" value="timelimit">
      <label>Students get
        <select name="minutes">
          <option value="0"<?= $limit === null ? ' selected' : '' ?>>No time limit</option>
          <?php foreach (TEST_TIME_CHOICES as $m): ?><option value="<?= $m ?>"<?= $limit === $m ? ' selected' : '' ?>><?= $m ?> minutes</option><?php endforeach; ?>
        </select>
      </label>
      <button type="submit" class="btn btn-sm">Save time limit</button>
    </form>
    <p class="muted-left">The clock starts for each student when they open the test and cannot be paused. A countdown shows at the bottom of their screen, and the test is submitted for them when it reaches zero. If someone closes their browser, they are marked from the last answers saved. You can change the limit at any time; it applies to students who have not run out of time yet.</p>
  </div>

  <?php
  $accessMode = test_login_mode($test);
  $accessStudents = $pdo->query('SELECT student_id, name, email, group_name FROM students ORDER BY group_name IS NULL, group_name, name')->fetchAll();
  $stmtAllowed = $pdo->prepare('SELECT student_id FROM test_students WHERE test_id = ?');
  $stmtAllowed->execute([$testId]);
  $allowedIds = array_flip($stmtAllowed->fetchAll(PDO::FETCH_COLUMN));
  $accessGroups = array_values(array_unique(array_filter(array_column($accessStudents, 'group_name'), fn($g) => $g !== null && $g !== '')));
  $isRestricted = (int) $test['restricted'] === 1;
  ?>
  <div class="card access-card" id="access-card" style="margin-bottom:18px;">
    <strong>Who can take this test</strong>
    <?php if ($accessMode === 'name'): ?>
      <p class="muted-left">This test only asks for a name, so it cannot be limited to particular students. To choose who may take it, create it with <em>Student ID and password</em> or <em>Google account</em> sign-in.</p>
    <?php elseif (!$accessStudents): ?>
      <p class="muted-left">No students yet. Add your class list on the <a href="students.php">Students page</a> first, then come back to choose who may take this test.</p>
    <?php else: ?>
      <form method="post" id="access-form">
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
        <input type="hidden" name="action" value="access">
        <label class="chk"><input type="radio" name="restricted" value="0"<?= $isRestricted ? '' : ' checked' ?>> Every student <span class="muted-left" style="margin:0">(<?= $accessMode === 'google' ? 'any Google account allowed above' : 'anyone with a student account' ?>)</span></label>
        <label class="chk"><input type="radio" name="restricted" value="1"<?= $isRestricted ? ' checked' : '' ?>> Only the students I choose</label>
        <div id="access-picker" style="<?= $isRestricted ? '' : 'display:none' ?>">
          <div class="access-tools">
            <input type="text" id="access-search" placeholder="Search name, ID or email" aria-label="Search students">
            <?php if ($accessGroups): ?>
              <select id="access-group" aria-label="Show a group"><option value="">All groups</option><?php foreach ($accessGroups as $g): ?><option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option><?php endforeach; ?></select>
            <?php endif; ?>
            <button type="button" class="btn btn-secondary btn-sm" id="access-tick">Tick shown</button>
            <button type="button" class="btn btn-secondary btn-sm" id="access-untick">Untick shown</button>
            <span id="access-count" class="muted-left" style="margin:0"></span>
          </div>
          <div class="access-list">
            <?php foreach ($accessStudents as $s): ?>
              <label class="access-row" data-group="<?= htmlspecialchars((string) $s['group_name']) ?>" data-text="<?= htmlspecialchars(strtolower($s['name'] . ' ' . $s['student_id'] . ' ' . ($s['email'] ?? ''))) ?>">
                <input type="checkbox" name="students[]" value="<?= htmlspecialchars($s['student_id']) ?>"<?= isset($allowedIds[$s['student_id']]) ? ' checked' : '' ?>>
                <span><strong><?= htmlspecialchars($s['name']) ?></strong> <small><?= htmlspecialchars($s['student_id']) ?><?= $s['group_name'] ? ' &middot; ' . htmlspecialchars($s['group_name']) : '' ?><?= $accessMode === 'google' && !$s['email'] ? ' &middot; <em>no Google email yet</em>' : '' ?></small></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <p><button type="submit" class="btn btn-sm">Save who can take this test</button></p>
      </form>
      <script>
        (function () {
          var form = document.getElementById('access-form');
          var picker = document.getElementById('access-picker');
          var rows = Array.prototype.slice.call(picker.querySelectorAll('.access-row'));
          var search = document.getElementById('access-search');
          var group = document.getElementById('access-group');
          var count = document.getElementById('access-count');
          function visible(r) { return r.style.display !== 'none'; }
          function update() { count.textContent = rows.filter(function (r) { return r.querySelector('input').checked; }).length + ' of ' + rows.length + ' chosen'; }
          function filter() {
            var q = search.value.trim().toLowerCase(), g = group ? group.value : '';
            rows.forEach(function (r) { r.style.display = (!q || r.dataset.text.indexOf(q) !== -1) && (!g || r.dataset.group === g) ? '' : 'none'; });
          }
          form.querySelectorAll('input[name=restricted]').forEach(function (radio) {
            radio.addEventListener('change', function () { picker.style.display = form.querySelector('input[name=restricted]:checked').value === '1' ? '' : 'none'; });
          });
          search.addEventListener('input', filter);
          if (group) group.addEventListener('change', filter);
          document.getElementById('access-tick').addEventListener('click', function () { rows.filter(visible).forEach(function (r) { r.querySelector('input').checked = true; }); update(); });
          document.getElementById('access-untick').addEventListener('click', function () { rows.filter(visible).forEach(function (r) { r.querySelector('input').checked = false; }); update(); });
          picker.addEventListener('change', update);
          update();
        })();
      </script>
    <?php endif; ?>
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
        <thead><tr><th>Name</th><th>Student ID / email</th><th class="num">Score</th><th class="num">Mark</th><th>Grade</th><th>Result</th><th>Time</th><th>Focus</th><th>Submitted</th><th></th></tr></thead>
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
            <td style="white-space:nowrap"><?php if ($isDone): ?><?= test_format_duration((int) (strtotime($a['submitted_at']) - strtotime($a['started_at']))) ?><?= (int) $a['timed_out'] === 1 ? ' <span class="pill pill-low">Time up</span>' : '' ?><?php elseif ($limit !== null): ?><?php $leftSec = max(0, (int) test_attempt_deadline($a, $test) - time()); ?>left <?= test_format_duration($leftSec) ?><?php else: ?>&ndash;<?php endif; ?></td>
            <td style="white-space:nowrap"><?php $ev = $eventCounts[(int) $a['id']] ?? []; $tries = array_sum(array_intersect_key($ev, array_flip(['copy', 'cut', 'paste', 'menu', 'print', 'key']))); ?><?= (int) $a['leave_count'] > 0 ? '<span class="pill pill-open">Left window ' . (int) $a['leave_count'] . '&times;</span> ' : '' ?><?= $a['submit_reason'] === 'left' ? '<span class="pill pill-low">Auto-submitted</span> ' : '' ?><?= $tries > 0 ? '<span class="pill pill-open">' . $tries . ' blocked tr' . ($tries === 1 ? 'y' : 'ies') . '</span>' : '' ?><?= (int) $a['leave_count'] === 0 && $tries === 0 && $a['submit_reason'] !== 'left' ? '<span class="muted-left" style="margin:0">&ndash;</span>' : '' ?></td>
            <td><?= $isDone ? htmlspecialchars(date('d M, H:i', strtotime($a['submitted_at']))) : 'Started ' . htmlspecialchars(date('H:i', strtotime($a['started_at']))) ?></td>
            <td style="white-space:nowrap"><?= $isDone ? '<a class="btn btn-secondary btn-sm" href="test_attempt.php?id=' . (int) $a['id'] . '">View</a> ' : '' ?><form method="post" style="display:inline" onsubmit="return confirm('Delete this attempt so the student can start the test again? Their answers and result are removed.');"><input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>"><input type="hidden" name="action" value="reset_attempt"><input type="hidden" name="attempt_id" value="<?= (int) $a['id'] ?>"><button type="submit" class="btn btn-secondary btn-sm" title="Delete this attempt so the student can start again">Reset</button></form></td>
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
