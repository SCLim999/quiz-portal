<?php
require_once __DIR__ . '/includes/db.php';
?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quiz Portal</title>
<link rel="stylesheet" href="assets/style.css?v=<?= asset_v('assets/style.css') ?>">
<?= scene_link() ?>
</head>
<body class="landing-page">
  <div class="landing-wrap">
    <div class="landing-brand">
      <span class="brand-mark"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2L4 14h7l-1 8 9-12h-7z"/></svg></span>
      Quiz Portal
    </div>
    <h1>Learn by playing</h1>
    <p class="landing-sub">Join a live quiz with your class, or sign in to host one.</p>
    <div class="landing-card">
      <form action="join.php" method="get">
        <label for="pin">Game code</label>
        <input class="code-input" type="text" id="pin" name="pin" inputmode="numeric" maxlength="6" pattern="\d{6}" placeholder="123456" autocomplete="off" required>
        <button type="submit" class="btn btn-block">Join game</button>
      </form>
      <div class="divider">or</div>
      <a href="admin/login.php" class="btn btn-secondary btn-block" style="margin-top:12px;">Teacher sign in</a>
    </div>
    <div class="landing-steps"><span>1 &middot; Enter the code</span><span>2 &middot; Log in</span><span>3 &middot; Answer fast</span></div>
  </div>
</body>
</html>
