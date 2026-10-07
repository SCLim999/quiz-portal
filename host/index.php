<?php
require_once __DIR__ . '/../includes/auth.php';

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
    $studentCount = (int) $pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
} catch (PDOException $e) {
    $studentCount = 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Host a game — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
</head>
<body>
<div class="topbar">
  <span class="brand">Quiz Portal</span>
  <div>
    <a href="../admin/dashboard.php">Dashboard</a>
    <a href="../admin/history.php">History</a>
    <a href="../admin/students.php">Students</a>
    <a href="../admin/change_password.php">Password</a>
    <a href="../admin/logout.php">Log out (<?= htmlspecialchars($admin['username']) ?>)</a>
  </div>
</div>
<div class="container">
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
        <div class="quiz-row">
          <div>
            <div class="title"><?= htmlspecialchars($quiz['title']) ?></div>
            <div class="meta"><?= (int) $quiz['question_count'] ?> question<?= $quiz['question_count'] == 1 ? '' : 's' ?></div>
          </div>
          <div class="actions">
            <?php if ((int) $quiz['question_count'] === 0): ?>
              <span class="meta">Add questions before hosting</span>
            <?php else: ?>
              <form method="post" action="../api/game_create.php" class="host-form">
                <label class="chk"><input type="checkbox" name="require_id" value="1"<?= $studentCount > 0 ? ' checked' : '' ?>> Require student login</label>
                <input type="hidden" name="quiz_id" value="<?= (int) $quiz['id'] ?>">
                <button type="submit" class="btn btn-sm">Host this quiz</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
