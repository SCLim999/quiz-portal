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

    <div id="import-notice"></div>
    <div id="questions-list"></div>

    <div class="editor-actions">
      <button type="button" id="add-question" class="btn btn-secondary">+ Add question</button>
      <button type="button" id="shuffle-questions" class="btn btn-secondary">Shuffle order</button>
      <?php if ($quiz): ?><a href="quiz_print.php?id=<?= (int) $quiz['id'] ?>" target="_blank" class="btn btn-secondary">Print answer key</a><?php endif; ?>
    </div>

    <details class="card paste-card" id="file-import-card">
      <summary>Upload questions from a file</summary>
      <p class="muted-left">A Word (.docx), Excel (.xlsx), CSV or text file. The questions are added to this quiz so you can check them before saving. <a href="import_template.php">Word template</a> &middot; <a href="import_template.php?type=csv">Excel / CSV template</a></p>
      <input type="hidden" id="import-csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
      <p><input type="file" id="import-file" accept=".docx,.xlsx,.csv,.tsv,.txt,.md" aria-label="Question file"> <button type="button" id="import-btn" class="btn btn-secondary btn-sm">Add questions from file</button> <span id="import-status" class="hint"></span></p>
    </details>

    <details class="card paste-card">
      <summary>Paste questions from a spreadsheet or document</summary>
      <p class="muted-left">One question per line, with the parts separated by a tab (copied from Excel or Sheets) or a <code>|</code>:<br>
        <code>Question | A | B | C | D | Correct | Seconds</code> &nbsp; (Correct is a letter, e.g. <code>B</code>, or several for select-all, e.g. <code>AC</code>; Seconds is optional)<br>
        True/false: <code>Question | True</code> or <code>Question | False</code></p>
      <textarea id="paste-box" rows="5" placeholder="Which planet is red? | Venus | Mars | Earth | Saturn | B | 20&#10;The sun is a star. | True"></textarea>
      <p><button type="button" id="paste-add" class="btn btn-secondary btn-sm">Add these questions</button> <span id="paste-status" class="hint"></span></p>
    </details>

    <div class="editor-actions" style="margin-top:18px;">
      <button type="submit" class="btn">Save quiz</button>
      <a href="dashboard.php" class="btn btn-secondary">Cancel</a>
    </div>
    <p id="save-status"></p>
  </form>
<script>
  window.__INITIAL_QUESTIONS__ = <?= json_encode($questions) ?>;
</script>
<?php admin_footer(['admin.js']); ?>
