<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/tests.php';

$admin = require_admin('../admin/login.php');
$pdo = get_pdo();
$quizzes = $pdo->query(
    'SELECT q.*, (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) AS question_count
     FROM quizzes q ORDER BY q.created_at DESC'
)->fetchAll();
$active = $pdo->query(
    'SELECT g.id, g.pin, g.status, g.created_at, q.title,
            (SELECT COUNT(*) FROM players p WHERE p.game_id = g.id) AS players
     FROM games g JOIN quizzes q ON q.id = g.quiz_id
     WHERE g.status != \'ended\' AND g.created_at > (NOW() - INTERVAL 2 DAY)
     ORDER BY g.id DESC'
)->fetchAll();
try {
    $openTests = $pdo->query(
        'SELECT t.id, t.code, t.created_at, q.title,
                (SELECT COUNT(*) FROM test_attempts a WHERE a.test_id = t.id) AS started,
                (SELECT COUNT(*) FROM test_attempts a WHERE a.test_id = t.id AND a.submitted_at IS NOT NULL) AS submitted
         FROM tests t JOIN quizzes q ON q.id = t.quiz_id WHERE t.status = \x27open\x27 ORDER BY t.id DESC'
    )->fetchAll();
} catch (PDOException $e) {
    $openTests = [];
}
try {
    $studentCount = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
    $studentsWithEmail = (int) $pdo->query('SELECT COUNT(*) FROM students WHERE email IS NOT NULL')->fetchColumn();
} catch (PDOException $e) {
    $studentCount = 0;
    $studentsWithEmail = 0;
}
?>
<?php admin_header('Host a game', 'host', false); ?>
  <?php if ($openTests): ?>
    <h1>Tests open now</h1>
    <div class="quiz-list" style="margin-bottom:34px;">
      <?php foreach ($openTests as $t): ?>
        <div class="quiz-row">
          <div>
            <div class="title"><?= htmlspecialchars($t['title']) ?></div>
            <div class="meta">Code <?= htmlspecialchars($t['code']) ?> &middot; <?= (int) $t['submitted'] ?> of <?= (int) $t['started'] ?> submitted &middot; <?= htmlspecialchars(date('d M, H:i', strtotime($t['created_at']))) ?></div>
          </div>
          <div class="actions"><a href="../admin/test_results.php?id=<?= (int) $t['id'] ?>" class="btn btn-sm">Results</a></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($active): ?>
    <h1>Games in progress</h1>
    <div class="quiz-list" style="margin-bottom:34px;">
      <?php foreach ($active as $g): ?>
        <div class="quiz-row">
          <div>
            <div class="title"><?= htmlspecialchars($g['title']) ?></div>
            <div class="meta">Code <?= htmlspecialchars($g['pin']) ?> &middot; <?= (int) $g['players'] ?> player<?= (int) $g['players'] === 1 ? '' : 's' ?> &middot; <?= $g['status'] === 'lobby' ? 'Waiting to start' : 'In progress' ?> &middot; <?= htmlspecialchars(date('d M, H:i', strtotime($g['created_at']))) ?></div>
          </div>
          <div class="actions">
            <a href="play.php?game=<?= (int) $g['id'] ?>" class="btn btn-sm">Resume</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <h1>Pick a quiz to host</h1>
  <?php if ($studentCount === 0): ?>
    <p class="hint" style="margin:-8px 0 16px;">No student accounts yet, so games are open to anyone with a nickname. <a href="../admin/students.php">Add your class list</a> to require a student login.</p>
  <?php endif; ?>
  <?php if (!$quizzes): ?>
    <p class="empty-state">No quizzes yet. <a href="../admin/quiz_edit.php">Create one first.</a></p>
  <?php else: ?>
    <div class="quiz-list">
      <?php foreach ($quizzes as $quiz): ?>
        <div class="quiz-row" data-quiz-id="<?= (int) $quiz['id'] ?>">
          <div>
            <div class="title"><?= htmlspecialchars($quiz['title']) ?></div>
            <div class="meta"><?= (int) $quiz['question_count'] ?> question<?= $quiz['question_count'] == 1 ? '' : 's' ?> &middot; Created <?= htmlspecialchars(date('d M Y, H:i', strtotime($quiz['created_at']))) ?></div>
          </div>
          <div class="actions">
            <?php if ((int) $quiz['question_count'] === 0): ?>
              <span class="meta">Add questions before hosting</span>
            <?php else: ?>
              <form method="post" action="../api/game_create.php" class="host-form">
                <label class="chk" title="Unticked: anyone can join with a nickname, and students may log in too. Ticked: only students who log in can join."><input type="checkbox" name="require_id" value="1"> Login required</label>
                <label class="chk">Teams <select name="team_count" class="mini-select"><option value="0">Off</option><option value="2">2</option><option value="3">3</option><option value="4">4</option><option value="5">5</option><option value="6">6</option></select></label>
                <input type="hidden" name="quiz_id" value="<?= (int) $quiz['id'] ?>">
                <button type="submit" class="btn btn-sm">Host this quiz</button>
              </form>
            <?php endif; ?>
            <a href="../admin/quiz_edit.php?id=<?= (int) $quiz['id'] ?>" class="btn btn-secondary btn-sm">Edit</a>
            <button type="button" class="btn btn-danger btn-sm delete-quiz-btn">Delete</button>
          </div>
          <?php if ((int) $quiz['question_count'] > 0): ?>
            <form method="post" action="../api/test_create.php" class="test-form-row">
              <span class="tf-label">Or give it as a test (one page, marked with a grade):</span>
              <input type="hidden" name="quiz_id" value="<?= (int) $quiz['id'] ?>">
              <label class="chk">Students sign in with
                <select name="login" class="mini-select test-login">
                  <option value="name">Their name only</option>
                  <option value="id"<?= $studentCount > 0 && GOOGLE_CLIENT_ID === '' ? ' selected' : '' ?>>Student ID and password</option>
                  <option value="google"<?= GOOGLE_CLIENT_ID === '' ? ' disabled' : ' selected' ?>>Google account<?= GOOGLE_CLIENT_ID === '' ? ' (not set up)' : '' ?></option>
                </select>
              </label>
              <input type="text" name="allowed_domain" class="mini-input test-domain" placeholder="School domain, e.g. student.myschool.edu.my" maxlength="100" style="display:none" title="Only Google accounts ending in this domain can take the test. Leave empty to allow any Google account.">
              <label class="chk test-roster" style="display:none"><input type="checkbox" name="roster_only" value="1"<?= $studentsWithEmail > 0 ? ' checked' : '' ?>> Only students on my class list<?= $studentsWithEmail > 0 ? ' (' . $studentsWithEmail . ' with a Google email)' : ' (add emails on the Students page)' ?></label>
              <label class="chk">Time limit <select name="time_limit" class="mini-select"><option value="0">None</option><?php foreach (TEST_TIME_CHOICES as $tm): ?><option value="<?= $tm ?>"><?= $tm ?> min</option><?php endforeach; ?></select></label>
              <label class="chk" title="What happens when a student minimises the window, switches tab or uses Alt+Tab during the test">If a student leaves the test window <select name="leave_action" class="mini-select"><?php foreach (TEST_LEAVE_MODES as $lv => $lvLabel): ?><option value="<?= $lv ?>"<?= $lv === 2 ? ' selected' : '' ?>><?= htmlspecialchars($lvLabel) ?></option><?php endforeach; ?></select></label>
              <label class="chk" title="Every student sees the questions in a different random order, so they cannot follow a neighbour's screen"><input type="checkbox" name="shuffle_questions" value="1" checked> Random question order</label>
              <label class="chk" title="The A to D answers are also in a different order for each student"><input type="checkbox" name="shuffle_options" value="1" checked> Random answer order</label>
              <label class="chk">Pass mark <select name="pass_mark" class="mini-select"><option value="40">40%</option><option value="50" selected>50%</option><option value="60">60%</option><option value="70">70%</option></select></label>
              <button type="submit" class="btn btn-secondary btn-sm">Give as test</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<script>
  // Show the school-domain box only when students sign in with Google.
  document.querySelectorAll('.test-form-row').forEach(function (row) {
    var select = row.querySelector('.test-login'), domain = row.querySelector('.test-domain'), roster = row.querySelector('.test-roster');
    function sync() { domain.style.display = roster.style.display = select.value === 'google' ? '' : 'none'; }
    select.addEventListener('change', sync);
    sync();
  });
</script>
<?php admin_footer(['admin.js']); ?>
