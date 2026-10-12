<?php
require_once __DIR__ . '/../includes/db.php';

if (empty($_SESSION['player_id']) || empty($_SESSION['player_game_id'])) {
    header('Location: index.php');
    exit;
}
$gameId = (int) $_SESSION['player_game_id'];
?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
<link rel="stylesheet" href="../assets/fx.css?v=<?= asset_v('assets/fx.css') ?>">
<?= scene_link() ?>
</head>
<body class="play-page">
<div id="app" data-game-id="<?= $gameId ?>">
  <p class="status-msg">Connecting…</p>
</div>
<script src="../assets/sound.js?v=<?= asset_v('assets/sound.js') ?>"></script>
<script src="../assets/fx.js?v=<?= asset_v('assets/fx.js') ?>"></script>
<script src="../assets/avatars.js?v=<?= asset_v('assets/avatars.js') ?>"></script>
<script src="../assets/player.js?v=<?= asset_v('assets/player.js') ?>"></script>
</body>
</html>
