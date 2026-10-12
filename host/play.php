<?php
require_once __DIR__ . '/../includes/auth.php';

require_admin('../admin/login.php');
$pdo = get_pdo();
$gameId = (int) ($_GET['game'] ?? 0);

$stmt = $pdo->prepare('SELECT g.*, q.title FROM games g JOIN quizzes q ON q.id = g.quiz_id WHERE g.id = ?');
$stmt->execute([$gameId]);
$game = $stmt->fetch();
if (!$game) {
    http_response_code(404);
    die('Game not found.');
}
?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Hosting: <?= htmlspecialchars($game['title']) ?> — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
<link rel="stylesheet" href="../assets/fx.css?v=<?= asset_v('assets/fx.css') ?>">
<?= scene_link() ?>
</head>
<body class="host-page">
<div id="app" data-game-id="<?= $gameId ?>" data-quiz-title="<?= htmlspecialchars($game['title']) ?>">
  <p class="status-msg">Loading…</p>
</div>
<script src="../assets/sound.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/sound.js') ?>"></script>
<script src="../assets/fx.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/fx.js') ?>"></script>
<script src="../assets/qrcode.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/qrcode.js') ?>"></script>
<script src="../assets/avatars.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/avatars.js') ?>"></script>
<script src="../assets/host.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/host.js') ?>"></script>
</body>
</html>
