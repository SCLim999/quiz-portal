<?php
require_once __DIR__ . '/../includes/auth.php';

require_admin();
$pdo = get_pdo();

$quizId = isset($_GET['id']) ? (int) $_GET['id'] : null;
$quiz = null;
$questions = [];

if ($quizId) {
    $stmt = $pdo->prepare('SELECT * FROM quizzes WHERE id = ?');
    $stmt->execute([$quizId]);
    $quiz = $stmt->fetch();
    if (!$quiz) {
        http_response_code(404);
        die('Quiz not found.');
    }
    $stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index');
    $stmt->execute([$quizId]);
    $questions = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $quiz ? 'Edit quiz' : 'New quiz' ?> — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
</head>
<body>
<div class="topbar">
  <span class="brand">Quiz Portal</span>
  <div>
    <a href="dashboard.php">&larr; Dashboard</a>
  </div>
</div>
<div class="container">
  <h1><?= $quiz ? 'Edit quiz' : 'New quiz' ?></h1>
  <?php if ($error = ($_GET['error'] ?? '')): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>

  <form id="quiz-form">
    <input type="hidden" name="quiz_id" id="quiz-id" value="<?= $quiz ? (int) $quiz['id'] : '' ?>">
    <div class="card">
      <label for="quiz-title">Quiz title</label>
      <input type="text" id="quiz-title" name="title" required value="<?= htmlspecialchars($quiz['title'] ?? '') ?>">
    </div>

    <div id="questions-list"></div>

    <button type="button" id="add-question" class="btn btn-secondary">+ Add question</button>
    <button type="submit" class="btn">Save quiz</button>
    <a href="dashboard.php" class="btn btn-secondary">Cancel</a>
    <p id="save-status"></p>
  </form>
</div>
<script>
  window.__INITIAL_QUESTIONS__ = <?= json_encode($questions) ?>;
</script>
<script src="../assets/admin.js?v=<?= asset_v('assets/admin.js') ?>"></script>
</body>
</html>
