<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kuala_Lumpur');

// Production: create config.local.php on the server (see config.local.example.php).
$localConfig = __DIR__ . '/config.local.php';
$isProduction = is_file($localConfig);
if ($isProduction) {
    require $localConfig;
}

ini_set('display_errors', $isProduction ? '0' : '1');
error_reporting(E_ALL);

defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_PORT') || define('DB_PORT', '3307');
defined('DB_NAME') || define('DB_NAME', 'quiz_portal');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');
// Google sign-in: leave empty to hide the button (set the real value in config.local.php).
defined('GOOGLE_CLIENT_ID') || define('GOOGLE_CLIENT_ID', '');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function asset_v(string $rel): int
{
    return (int) @filemtime(__DIR__ . '/' . $rel);
}
