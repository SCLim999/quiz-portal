<?php
$pin = substr(preg_replace('/\D/', '', (string) ($_GET['pin'] ?? '')), 0, 6);
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
header('Location: ' . $base . '/play/index.php' . ($pin !== '' ? '?pin=' . $pin : ''));
exit;
