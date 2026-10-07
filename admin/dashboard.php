<?php
require_once __DIR__ . '/../includes/auth.php';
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
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
</head>
<body>
<div class="topbar">
  <span class="brand">Quiz Portal</span>
  <div>
    <a href="history.php">History</a>
    <a href="students.php">Students</a>
    <a href="change_password.php">Password</a>
    <a href="../host/index.php">Host a Game</a>
    <a href="logout.php">Log out (<?= htmlspecialchars($admin['username']) ?>)</a>
  </div>
</div>
<div class="container">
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
<script src="../assets/admin.js?v=<?= asset_v('assets/admin.js') ?>"></script>
</body>
</html>
