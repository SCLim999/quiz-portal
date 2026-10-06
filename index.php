<?php
require_once __DIR__ . '/includes/db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quiz Portal</title>
<link rel="stylesheet" href="assets/style.css?v=<?= asset_v('assets/style.css') ?>">
</head>
<body class="join-page">
  <div class="join-card" style="text-align:center;">
    <h1>Quiz Portal</h1>
    <p class="muted">A live, Kahoot-style quiz game.</p>
    <a href="play/index.php" class="btn btn-block">I'm a student — join a game</a>
    <a href="admin/login.php" class="btn btn-secondary btn-block" style="margin-top:10px;">I'm a teacher — admin login</a>
  </div>
</body>
</html>
