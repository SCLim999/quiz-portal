<?php
require_once __DIR__ . '/../includes/auth.php';

$admin = require_admin('../admin/login.php');
$pdo = get_pdo();
$quizzes = $pdo->query(
    'SELECT q.*, (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) AS question_count
     FROM quizzes q ORDER BY q.created_at DESC'
)->fetchAll();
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
    <a href="../admin/logout.php">Log out (<?= htmlspecialchars($admin['username']) ?>)</a>
  </div>
</div>
<div class="container">
  <h1>Pick a quiz to host</h1>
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
              <form method="post" action="../api/game_create.php">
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
