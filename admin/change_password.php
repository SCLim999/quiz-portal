<?php
require_once __DIR__ . '/../includes/auth.php';

$admin = require_admin();
$pdo = get_pdo();

$error = '';
$done = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = (string) ($_POST['current'] ?? '');
    $new = (string) ($_POST['new'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    $stmt = $pdo->prepare('SELECT password_hash FROM admins WHERE id = ?');
    $stmt->execute([$admin['id']]);
    $hash = (string) $stmt->fetchColumn();

    if (!password_verify($current, $hash)) {
        $error = 'Your current password is not correct.';
    } elseif (strlen($new) < 8) {
        $error = 'The new password must be at least 8 characters.';
    } elseif ($new === $current) {
        $error = 'The new password must be different from the current one.';
    } elseif ($new !== $confirm) {
        $error = 'The new passwords do not match.';
    } else {
        $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
        session_regenerate_id(true);
        $done = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Change password — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
</head>
<body>
<div class="topbar">
  <span class="brand">Quiz Portal</span>
  <div>
    <a href="dashboard.php">&larr; Dashboard</a>
    <a href="logout.php">Log out (<?= htmlspecialchars($admin['username']) ?>)</a>
  </div>
</div>
<div class="container">
  <h1>Change password</h1>
  <div class="card" style="max-width:420px;">
    <?php if ($done): ?><p class="success">Password changed.</p><?php endif; ?>
    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="post" autocomplete="off">
      <label for="current">Current password</label>
      <input type="password" id="current" name="current" required>
      <label for="new">New password (at least 8 characters)</label>
      <input type="password" id="new" name="new" required minlength="8">
      <label for="confirm">Confirm new password</label>
      <input type="password" id="confirm" name="confirm" required minlength="8">
      <button type="submit" class="btn btn-block">Change password</button>
    </form>
  </div>
</div>
</body>
</html>
