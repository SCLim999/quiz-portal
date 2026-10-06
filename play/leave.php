<?php
require_once __DIR__ . '/../includes/db.php';

unset($_SESSION['player_id'], $_SESSION['player_game_id']);
header('Location: index.php');
exit;
