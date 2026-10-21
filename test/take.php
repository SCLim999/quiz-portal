<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/tests.php';

$pdo = get_pdo();

// A logged-in student can reopen the result of one of their own finished tests (linked from "My results").
$attemptId = 0;
if (!empty($_GET['attempt']) && !empty($_SESSION['student_ref'])) {
    $stmt = $pdo->prepare('SELECT id FROM test_attempts WHERE id = ? AND student_id = ? AND submitted_at IS NOT NULL');
    $stmt->execute([(int) $_GET['attempt'], $_SESSION['student_ref']]);
    $attemptId = (int) $stmt->fetchColumn();
}
if ($attemptId === 0 && !empty($_SESSION['test_attempt_id'])) {
    $attemptId = (int) $_SESSION['test_attempt_id'];
}
if ($attemptId === 0) {
    header('Location: ../play/index.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT a.*, t.code, t.pass_mark, t.status AS test_status, t.quiz_id, t.time_limit_minutes, t.leave_action, q.title
     FROM test_attempts a JOIN tests t ON t.id = a.test_id JOIN quizzes q ON q.id = t.quiz_id WHERE a.id = ?'
);
$stmt->execute([$attemptId]);
$attempt = $stmt->fetch();
if (!$attempt) {
    unset($_SESSION['test_attempt_id']);
    header('Location: ../play/index.php');
    exit;
}

// Time ran out while the student was away (browser closed): finish the test now from the progress that was saved.
$limitMinutes = test_time_limit_minutes($attempt);
$deadline = test_attempt_deadline($attempt, $attempt);
if ($attempt['submitted_at'] === null && $deadline !== null && time() > $deadline + TEST_TIME_GRACE_SECONDS) {
    test_expire_attempts($pdo, ['id' => $attempt['test_id'], 'quiz_id' => $attempt['quiz_id'], 'time_limit_minutes' => $attempt['time_limit_minutes']]);
    $stmt->execute([$attemptId]);
    $attempt = $stmt->fetch();
}
$secondsLeft = $deadline === null ? null : max(0, $deadline - time());

$submitted = $attempt['submitted_at'] !== null;
$questions = $answers = [];
$grade = null;
if ($submitted) {
    $answers = test_attempt_answers($pdo, $attemptId);
    $grade = test_grade((int) $attempt['score'], (int) $attempt['total'], (int) $attempt['pass_mark']);
} elseif ($attempt['test_status'] === 'open') {
    $stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index');
    $stmt->execute([$attempt['quiz_id']]);
    $questions = $stmt->fetchAll();
    [$questions, $letterOrder] = test_view_order($questions, $attempt); // this student's own order
}
$blank = $wrong = 0;
foreach ($answers as $a) {
    if ($a['selected'] === '') {
        $blank++;
    } elseif ((int) $a['is_correct'] !== 1) {
        $wrong++;
    }
}
?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($attempt['title']) ?> — Test</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
<link rel="stylesheet" href="../assets/test.css?v=<?= asset_v('assets/test.css') ?>">
</head>
<body class="test-page<?= !$submitted && (int) $attempt['leave_action'] > 0 ? ' test-secure' : '' ?>">
<div class="test-wrap">
  <header class="test-head card">
    <div class="th-kicker">Test</div>
    <h1><?= htmlspecialchars($attempt['title']) ?></h1>
    <p class="th-who"><?= htmlspecialchars($attempt['name']) ?><?= ($attempt['student_id'] ?? $attempt['email']) ? ' &middot; ' . htmlspecialchars((string) ($attempt['student_id'] ?? $attempt['email'])) : '' ?></p>
    <?php if (!$submitted && $questions && $limitMinutes !== null): ?>
      <p class="time-note"><strong>Time limit: <?= (int) $limitMinutes ?> minutes.</strong> Your time started when you opened the test and cannot be paused. The test is submitted for you when the time is up, so keep an eye on the timer at the bottom.</p>
    <?php endif; ?>
    <?php if (!$submitted && $questions && (int) $attempt['leave_action'] > 0): ?>
      <div class="guard-note">
        <strong>This test is monitored.</strong>
        <?php if ((int) $attempt['leave_action'] === 2): ?>
          If you leave this window, for example by switching tab, minimising the browser, pressing Alt+Tab or opening another app, <strong>your test is submitted automatically</strong> with the answers you have so far.
        <?php else: ?>
          If you leave this window, for example by switching tab, minimising the browser, pressing Alt+Tab or opening another app, you get <strong>one warning</strong>. The second time, <strong>your test is submitted automatically</strong>.
        <?php endif; ?>
        Copying, pasting, right-clicking and printing are switched off, and your teacher can see each time you leave the window.
      </div>
    <?php endif; ?>
    <?php if (!$submitted && $questions && (int) $attempt['shuffle_mode'] > 0 && $attempt['shuffle_seed']): ?>
      <p class="hint">The questions are in a different order for each student, so do not worry if a friend's test looks different.</p>
    <?php endif; ?>
    <?php if (!$submitted && $questions): ?>
      <p class="hint">Answer every question, then press <strong>Submit test</strong> at the bottom. You will see your mark, the correct answers and feedback straight away. You can only submit once.</p>
    <?php endif; ?>
  </header>

<?php if ($submitted): ?>
  <section class="result-card card">
    <div class="rc-main">
      <div class="rc-score"><span class="rc-num"><?= (int) $attempt['score'] ?></span><span class="rc-of"> / <?= (int) $attempt['total'] ?></span></div>
      <div class="rc-label">marks</div>
    </div>
    <div class="rc-side">
      <div class="rc-pct"><?= test_pct_text($grade['pct']) ?></div>
      <div class="rc-badges">
        <span class="grade-badge grade-<?= strtolower($grade['letter']) ?>">Grade <?= $grade['letter'] ?></span>
        <span class="pill <?= $grade['passed'] ? 'pill-done' : 'pill-low' ?>"><?= $grade['passed'] ? 'Pass' : 'Not yet passed' ?></span>
      </div>
      <p class="rc-meta"><?= (int) $attempt['score'] ?> correct &middot; <?= $wrong ?> incorrect &middot; <?= $blank ?> not answered<?= (int) $attempt['timed_out'] === 1 ? '<br><strong>The time limit ran out, so the test was submitted automatically.</strong>' : '' ?><?= $attempt['submit_reason'] === 'left' ? '<br><strong>You left the test window, so the test was submitted automatically.</strong>' : '' ?><?= $limitMinutes !== null ? '<br>Time taken: ' . test_format_duration((int) (strtotime($attempt['submitted_at']) - strtotime($attempt['started_at']))) . ' of ' . (int) $limitMinutes . ' minutes' : '' ?><br>Pass mark: <?= (int) $attempt['pass_mark'] ?>% &middot; Submitted <?= htmlspecialchars(date('d M Y, H:i', strtotime($attempt['submitted_at']))) ?></p>
    </div>
  </section>
  <div class="result-actions">
    <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()">Print or save as PDF</button>
    <a class="btn btn-secondary btn-sm" href="../play/leave.php">Join another game or test</a>
  </div>
  <h2>Your answers and feedback</h2>
  <?php test_render_review($answers); ?>

<?php elseif ($attempt['test_status'] !== 'open'): ?>
  <section class="card"><p class="error" style="margin:0;">This test has been closed by your teacher, so it can no longer be submitted.</p>
  <p><a class="btn btn-secondary btn-sm" href="../play/leave.php">Back</a></p></section>

<?php else: ?>
  <form id="test-form" data-attempt="<?= (int) $attempt['id'] ?>" data-total="<?= count($questions) ?>" data-seconds-left="<?= $secondsLeft === null ? '' : (int) $secondsLeft ?>" data-leave-action="<?= (int) $attempt['leave_action'] ?>" data-leave-count="<?= (int) $attempt['leave_count'] ?>" data-draft="<?= htmlspecialchars((string) ($attempt['draft'] ?? '')) ?>" autocomplete="off">
    <?php foreach ($questions as $i => $q):
        $multi = ($q['type'] ?? 'mcq') === 'multi';
        $letters = str_split($letterOrder[(int) $q['id']]); ?>
      <fieldset class="tq card" data-qid="<?= (int) $q['id'] ?>" data-multi="<?= $multi ? 1 : 0 ?>">
        <legend><span class="tq-num">Question <?= $i + 1 ?> of <?= count($questions) ?></span><?= $multi ? '<span class="tq-hint">Select all that apply</span>' : '' ?></legend>
        <div class="tq-text"><?= nl2br(htmlspecialchars($q['question_text'])) ?></div>
        <?php if (!empty($q['image_url'])): ?><img class="rv-img" src="<?= htmlspecialchars(test_image_src($q['image_url'])) ?>" alt=""><?php endif; ?>
        <div class="tq-opts">
          <?php foreach ($letters as $shownIndex => $l): ?>
            <label class="tq-opt">
              <input type="<?= $multi ? 'checkbox' : 'radio' ?>" name="q<?= (int) $q['id'] ?>" value="<?= $l ?>">
              <span class="tq-letter"><?= chr(65 + $shownIndex) ?></span>
              <span class="tq-label"><?= htmlspecialchars($q['option_' . $l]) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </fieldset>
    <?php endforeach; ?>
  </form>
  <div class="test-bar">
    <?php if ($limitMinutes !== null): ?><span id="tb-timer" class="tb-timer" aria-live="off">Time left: <strong id="tb-time">--:--</strong></span><?php endif; ?>
    <span id="tb-progress">0 of <?= count($questions) ?> answered</span>
    <span id="tb-error" class="error" style="display:none"></span>
    <button type="button" class="btn" id="submit-btn">Submit test</button>
  </div>
  <script src="../assets/test.js?v=<?= asset_v('assets/test.js') ?>"></script>
<?php endif; ?>
</div>
</body>
</html>
