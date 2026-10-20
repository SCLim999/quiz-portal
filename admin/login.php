<?php
require_once __DIR__ . '/../includes/auth.php';

$pdo = get_pdo();

if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
if ($adminCount === 0) {
    header('Location: setup.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if (login_is_locked($pdo)) {
        login_log($pdo, 'admin', 'password', $username, false, 'Blocked: too many failed attempts from this address');
        $error = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM admins WHERE username = ?');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            login_clear_failures($pdo);
            login_log($pdo, 'admin', 'password', $admin['username'], true);
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $admin['id'];
            $_SESSION['admin_username'] = $admin['username'];
            header('Location: dashboard.php');
            exit;
        }
        login_record_failure($pdo);
        login_log($pdo, 'admin', 'password', $username, false, $admin ? 'Wrong password' : 'Unknown username');
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin login — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
</head>
<body class="auth-page">
  <div class="auth-card">
    <div class="auth-brand"><span class="brand-mark" style="width:34px;height:34px"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg></span>Quiz Portal</div>
    <h1>Teacher login</h1>
    <?php if (!empty($_GET['registered'])): ?><p class="success">Account created — you can log in now.</p><?php endif; ?>
    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="post">
      <label for="username">Username</label>
      <input type="text" id="username" name="username" required value="<?= htmlspecialchars($_POST['username'] ?? '') ?>">
      <label for="password">Password</label>
      <input type="password" id="password" name="password" required>
      <button type="submit" class="btn btn-block">Log in</button>
    </form>
    <?php if (GOOGLE_CLIENT_ID !== ''): ?>
      <div class="or-divider"><span>or</span></div>
      <div id="google-btn" class="google-wrap" data-client-id="<?= htmlspecialchars(GOOGLE_CLIENT_ID) ?>"></div>
      <p id="google-error" class="error" style="display:none;margin-top:12px;"></p>
    <?php endif; ?>
  </div>
<?php if (GOOGLE_CLIENT_ID !== ''): ?>
  <script src="../assets/login.js?v=<?= asset_v('assets/login.js') ?>"></script>
  <script src="https://accounts.google.com/gsi/client" async defer onload="initGoogleSignIn()"></script>
<?php endif; ?>
</body>
</html>
