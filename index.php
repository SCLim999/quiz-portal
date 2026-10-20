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
    <p class="landing-sub">Join a live quiz or take a test with your class, or sign in to host one.</p>
    <div class="landing-card">
      <form action="join.php" method="get">
        <label for="pin">Game or test code</label>
        <input class="code-input" type="text" id="pin" name="pin" inputmode="numeric" maxlength="6" pattern="\d{6}" placeholder="123456" autocomplete="off" required>
        <button type="submit" class="btn btn-block">Join</button>
      </form>
      <div class="divider">Students</div>
      <a href="play/me.php" class="btn btn-block" style="margin-top:12px;">Student sign in</a>
      <p class="landing-note">See your results, badges and tests.</p>
      <?php if (GOOGLE_CLIENT_ID !== ''): ?>
        <div id="student-google" class="google-wrap" data-client-id="<?= htmlspecialchars(GOOGLE_CLIENT_ID) ?>" data-api="api/student_google.php" data-redirect="play/me.php" style="margin-top:10px;"></div>
        <p id="student-google-error" class="error" style="display:none;margin-top:12px;"></p>
      <?php endif; ?>
      <div class="divider">Teachers</div>
      <a href="admin/login.php" class="btn btn-secondary btn-block" style="margin-top:12px;">Teacher sign in</a>
    </div>
    <div class="landing-steps"><span>1 &middot; Enter the code</span><span>2 &middot; Log in</span><span>3 &middot; Answer fast</span></div>
  </div>
<?php if (GOOGLE_CLIENT_ID !== ''): ?>
  <script src="assets/student_google.js?v=<?= asset_v('assets/student_google.js') ?>"></script>
<?php endif; ?>
</body>
</html>
