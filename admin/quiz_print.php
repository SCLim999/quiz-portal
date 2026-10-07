<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/gameplay.php';

require_admin();
$pdo = get_pdo();

$quizId = (int) ($_GET['id'] ?? 0);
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
$blank = !empty($_GET['blank']);
$typeLabels = ['mcq' => 'Choose one', 'tf' => 'True or false', 'multi' => 'Select all that apply'];
?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars($quiz['title']) ?> — <?= $blank ? 'Question sheet' : 'Answer key' ?></title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
</head>
<body class="print-page">
<div class="print-wrap">
  <div class="print-bar no-print">
    <button type="button" class="btn" onclick="window.print()">Print</button>
    <a class="btn btn-secondary" href="quiz_print.php?id=<?= $quizId ?><?= $blank ? '' : '&blank=1' ?>"><?= $blank ? 'Show answer key' : 'Show blank question sheet' ?></a>
    <a class="btn btn-secondary" href="quiz_edit.php?id=<?= $quizId ?>">Back to editor</a>
  </div>

  <h1><?= htmlspecialchars($quiz['title']) ?></h1>
  <p class="muted-left"><?= $blank ? 'Question sheet' : 'Answer key' ?> &middot; <?= count($questions) ?> question<?= count($questions) === 1 ? '' : 's' ?></p>

  <?php foreach ($questions as $n => $q):
      $type = $q['type'] ?? 'mcq';
      $correct = question_correct_letters($q);
      $letters = question_valid_letters($q);
      $img = (string) ($q['image_url'] ?? '');
      ?>
    <div class="print-q">
      <div class="print-q-head"><strong><?= $n + 1 ?>.</strong> <?= nl2br(htmlspecialchars($q['question_text'])) ?> <span class="print-type"><?= $typeLabels[$type] ?? '' ?></span></div>
      <?php if ($img !== ''): ?><img class="print-img" src="<?= htmlspecialchars(preg_match('#^https?://#i', $img) ? $img : '../' . $img) ?>" alt=""><?php endif; ?>
      <ul class="print-options">
        <?php foreach ($letters as $L): $isRight = !$blank && strpos($correct, $L) !== false; ?>
          <li class="<?= $isRight ? 'is-right' : '' ?>"><span class="print-box"><?= $isRight ? '&#10003;' : '' ?></span> <?= strtoupper($L) ?>. <?= htmlspecialchars($q['option_' . $L]) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endforeach; ?>
</div>
</body>
</html>
