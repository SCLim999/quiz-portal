<?php
require_once __DIR__ . '/../includes/auth.php';

$admin = require_admin();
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
<title>Dashboard — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<div class="topbar">
  <span class="brand">Quiz Portal</span>
  <div>
    <a href="../host/index.php">Host a Game</a>
    <a href="logout.php">Log out (<?= htmlspecialchars($admin['username']) ?>)</a>
  </div>
</div>
<div class="container">
  <div class="list-header">
    <h1>Your quizzes</h1>
    <a href="quiz_edit.php" class="btn">+ New quiz</a>
  </div>

  <?php if (!$quizzes): ?>
    <p class="empty-state">No quizzes yet — create your first one to get started.</p>
  <?php else: ?>
    <div class="quiz-list">
      <?php foreach ($quizzes as $quiz): ?>
        <div class="quiz-row" data-quiz-id="<?= (int) $quiz['id'] ?>">
          <div>
            <div class="title"><?= htmlspecialchars($quiz['title']) ?></div>
            <div class="meta"><?= (int) $quiz['question_count'] ?> question<?= $quiz['question_count'] == 1 ? '' : 's' ?></div>
          </div>
          <div class="actions">
            <a href="quiz_edit.php?id=<?= (int) $quiz['id'] ?>" class="btn btn-secondary btn-sm">Edit</a>
            <button type="button" class="btn btn-danger btn-sm delete-quiz-btn">Delete</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<script src="../assets/admin.js"></script>
</body>
</html>
