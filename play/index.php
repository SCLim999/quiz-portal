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
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Join a game — Quiz Portal</title>
<link rel="stylesheet" href="../assets/style.css?v=<?= asset_v('assets/style.css') ?>">
</head>
<body class="join-page">
  <div class="join-card">
    <h1>Join a game</h1>
    <form id="join-form">
      <label for="pin">Game code</label>
      <input type="text" id="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="123456" autocomplete="off" value="<?= htmlspecialchars($prefillPin) ?>" required>
      <div id="id-row" style="display:none">
        <label for="student-id">Student ID</label>
        <input type="text" id="student-id" maxlength="20" autocomplete="off" autocapitalize="characters">
      </div>
      <label for="nickname" id="nickname-label">Nickname</label>
      <input type="text" id="nickname" maxlength="30" autocomplete="off" required<?= strlen($prefillPin) === 6 ? ' autofocus' : '' ?>>
      <button type="submit" class="btn btn-block">Enter</button>
      <p id="join-error" class="error" style="display:none"></p>
    </form>
  </div>
  <script src="../assets/player.js?v=<?= asset_v('assets/player.js') ?>"></script>
</body>
</html>
