<?php
require_once __DIR__ . '/../includes/db.php';
?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Change password — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
<?= scene_link() ?>
</head>
<body class="join-page">
  <div class="join-card">
    <h1>Change my password</h1>
    <form id="pw-form" autocomplete="off">
      <label for="student-id">Student ID</label>
      <input type="text" id="student-id" maxlength="20" autocapitalize="characters" required>
      <label for="current-pw">Current password</label>
      <input type="password" id="current-pw" required>
      <label for="new-pw">New password (at least 8 characters)</label>
      <input type="password" id="new-pw" minlength="8" required>
      <label for="new-pw2">Confirm new password</label>
      <input type="password" id="new-pw2" minlength="8" required>
      <button type="submit" class="btn btn-block">Change password</button>
      <p id="pw-error" class="error" style="display:none"></p>
      <p id="pw-done" class="success" style="display:none">Password changed. You can now join a game.</p>
    </form>
    <p class="link-row"><a href="index.php">&larr; Back to join a game</a></p>
  </div>
  <script src="../assets/password.js?v=<?= asset_v('assets/password.js') ?>"></script>
</body>
</html>
