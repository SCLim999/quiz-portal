<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/source.php';

$admin = require_admin();
$pdo = get_pdo();

$sourceUrl = null;
$sourceBank = [];
$sourceSynced = null;
$sourceMissingTable = false;
try {
    $sourceUrl = setting_get($pdo, 'source_url');
    if ($sourceUrl !== null) {
        $sourceBank = json_decode((string) setting_get($pdo, 'source_bank'), true) ?: [];
        $sourceSynced = setting_get($pdo, 'source_synced_at');
    }
} catch (PDOException $e) {
    $sourceMissingTable = true;
}
$sourceTotal = array_sum(array_map(fn($c) => count($c['questions']), $sourceBank));
$quizzes = $pdo->query(
    'SELECT q.*, (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) AS question_count
     FROM quizzes q ORDER BY q.created_at DESC'
)->fetchAll();
?>
<?php admin_header('Dashboard', 'dashboard', false); ?>
  <div class="card source-card" id="source-card">
    <div class="source-head">
      <strong>Question source</strong>
      <?php if ($sourceUrl !== null): ?><span class="badge-linked">Linked</span><?php endif; ?>
    </div>
    <?php if ($sourceMissingTable): ?>
      <p class="error">The database needs one more table. Run <code>db/migration_settings.sql</code> in phpMyAdmin, then reload.</p>
    <?php elseif ($sourceUrl === null): ?>
      <p class="muted-left">Link a course site to import its multiple-choice questions into new quizzes.</p>
      <div class="source-row">
        <input type="text" id="source-url" value="https://elearning.vc-scihub.org/pps2114/" aria-label="Source URL">
        <button type="button" class="btn" id="source-link-btn">Link source</button>
      </div>
      <p id="source-status"></p>
    <?php else: ?>
      <p class="muted-left">
        <a href="<?= htmlspecialchars($sourceUrl) ?>" target="_blank" rel="noopener"><?= htmlspecialchars($sourceUrl) ?></a><br>
        <?= (int) $sourceTotal ?> importable questions in <?= count($sourceBank) ?> chapters<?= $sourceSynced ? ', synced ' . htmlspecialchars($sourceSynced) : '' ?>
      </p>
      <div class="source-row">
        <label>Chapter
          <select id="gen-chapter">
            <option value="all">All chapters (<?= (int) $sourceTotal ?>)</option>
            <?php foreach ($sourceBank as $c): ?>
              <option value="<?= (int) $c['number'] ?>">Ch <?= (int) $c['number'] ?>: <?= htmlspecialchars($c['title']) ?> (<?= count($c['questions']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Questions
          <input type="number" id="gen-count" min="1" max="60" value="10">
        </label>
        <label>Seconds each
          <input type="number" id="gen-time" min="5" max="120" value="20">
        </label>
      </div>
      <div class="source-row">
        <button type="button" class="btn" id="source-generate-btn">Generate quiz</button>
        <button type="button" class="btn btn-secondary" id="source-relink-btn" data-url="<?= htmlspecialchars($sourceUrl) ?>">Re-sync</button>
        <button type="button" class="btn btn-danger" id="source-unlink-btn">Unlink</button>
      </div>
      <p id="source-status"></p>
    <?php endif; ?>
  </div>

  <div class="card source-card" id="import-card">
    <div class="source-head"><strong>Import questions from a file</strong></div>
    <p class="muted-left">Upload a Word (.docx), Excel (.xlsx), CSV or text file of questions. You review and edit them before the quiz is saved.</p>
    <div class="source-row">
      <input type="file" id="import-file" accept=".docx,.xlsx,.csv,.tsv,.txt,.md" aria-label="Question file">
      <button type="button" class="btn" id="import-btn">Upload and review</button>
    </div>
    <input type="hidden" id="import-csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
    <p class="hint">Start from a template: <a href="import_template.php">Word</a> &middot; <a href="import_template.php?type=csv">Excel / CSV</a></p>
    <p id="import-status"></p>
    <details class="import-help">
      <summary>How should the file look?</summary>
      <pre>1. Which planet is known as the Red Planet?
A. Venus
B. Mars
C. Earth
D. Saturn
Answer: B
Explanation: Mars looks red because of iron oxide.   (optional)

2. Which are programming languages? (select all)
A. Python
B. HTML
C. Java
D. Photoshop
Answer: A, C

3. The sun is a star.
Answer: True</pre>
      <p class="muted-left">Every question needs the four options A to D (or just "Answer: True/False") and an <code>Answer:</code> line. An <code>Explanation:</code> line becomes the feedback students see. Spreadsheets and Word tables use the columns Question, A, B, C, D, Answer, Explanation. PDF files cannot be read yet: save them as Word first.</p>
    </details>
  </div>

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
            <div class="meta"><?= (int) $quiz['question_count'] ?> question<?= $quiz['question_count'] == 1 ? '' : 's' ?> &middot; Created <?= htmlspecialchars(date('d M Y, H:i', strtotime($quiz['created_at']))) ?></div>
          </div>
          <div class="actions">
            <a href="quiz_edit.php?id=<?= (int) $quiz['id'] ?>" class="btn btn-secondary btn-sm">Edit</a>
            <button type="button" class="btn btn-secondary btn-sm duplicate-quiz-btn">Duplicate</button>
            <button type="button" class="btn btn-danger btn-sm delete-quiz-btn">Delete</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php admin_footer(['admin.js']); ?>
