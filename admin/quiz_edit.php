<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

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
<?php admin_header($quiz ? 'Edit quiz' : 'New quiz', 'dashboard', false); ?>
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
<script>
  window.__INITIAL_QUESTIONS__ = <?= json_encode($questions) ?>;
</script>
<?php admin_footer(['admin.js']); ?>
