<?php
require_once __DIR__ . '/../includes/db.php';

unset($_SESSION['player_id'], $_SESSION['player_game_id'], $_SESSION['test_attempt_id']);
header('Location: index.php');
exit;
