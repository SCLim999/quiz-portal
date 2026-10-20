<?php
require_once __DIR__ . '/../includes/db.php';

$prefillPin = substr(preg_replace('/\D/', '', (string) ($_GET['pin'] ?? '')), 0, 6);

if (!empty($_SESSION['player_id']) && !empty($_SESSION['player_game_id'])) {
    $stmt = get_pdo()->prepare('SELECT pin, status FROM games WHERE id = ?');
    $stmt->execute([(int) $_SESSION['player_game_id']]);
    $current = $stmt->fetch();
    $stillActive = $current && $current['status'] !== 'ended';

    if ($stillActive && ($prefillPin === '' || $prefillPin === $current['pin'])) {
        header('Location: play.php');
        exit;
    }
    unset($_SESSION['player_id'], $_SESSION['player_game_id']);
}
// A student who is partway through a test goes straight back to it.
if ($prefillPin === '' && !empty($_SESSION['test_attempt_id'])) {
    try {
        $stmt = get_pdo()->prepare('SELECT 1 FROM test_attempts WHERE id = ? AND submitted_at IS NULL');
        $stmt->execute([(int) $_SESSION['test_attempt_id']]);
        if ($stmt->fetchColumn()) {
            header('Location: ../test/take.php');
            exit;
        }
    } catch (PDOException $e) {
    }
}
?>
<!DOCTYPE html>
<html lang="en"<?= theme_attr() ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Join a game or test — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
<?= scene_link() ?>
</head>
<body class="join-page">
  <div class="join-card">
    <h1 id="join-title">Join a game</h1>
    <form id="join-form">
      <label for="pin">Game or test code</label>
      <input type="text" id="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="123456" autocomplete="off" value="<?= htmlspecialchars($prefillPin) ?>" required>
      <div id="id-row" style="display:none">
        <label for="student-id">Student ID</label>
        <input type="text" id="student-id" maxlength="20" autocomplete="username" autocapitalize="characters">
        <label for="student-pw">Password</label>
        <input type="password" id="student-pw" autocomplete="current-password">
        <p class="hint">First time? Your temporary password is your student ID.</p>
      </div>
      <p id="join-notice" class="success" style="display:none;margin-top:14px;"></p>
      <div id="newpw-row" style="display:none">
        <label for="new-pw">New password (at least 8 characters)</label>
        <input type="password" id="new-pw" minlength="8" autocomplete="new-password">
        <label for="new-pw2">Confirm new password</label>
        <input type="password" id="new-pw2" minlength="8" autocomplete="new-password">
      </div>
      <div id="nick-row">
        <label for="nickname" id="nick-label">Nickname</label>
        <input type="text" id="nickname" maxlength="30" autocomplete="off" required<?= strlen($prefillPin) === 6 ? ' autofocus' : '' ?>>
      </div>
      <div id="avatar-row" class="avatar-pick-row">
        <label>Pick your avatar</label>
        <div id="avatar-picker"></div>
      </div>
      <div id="google-row" style="display:none">
        <p class="hint" id="google-hint" style="margin:14px 0 12px;">Sign in with your school Google account to start the test.</p>
        <div id="google-btn" class="google-wrap"></div>
      </div>
      <button type="submit" class="btn btn-block" id="join-btn">Enter</button>
      <p id="join-error" class="error" style="display:none"></p>
    </form>
    <p class="link-row"><a href="me.php">My results</a> &nbsp;&middot;&nbsp; <a href="password.php">Change my password</a></p>
  </div>
  <script src="../assets/avatars.js?v=<?= asset_v('assets/avatars.js') ?>"></script>
  <script src="../assets/join.js?v=<?= asset_v('assets/join.js') ?>"></script>
</body>
</html>
