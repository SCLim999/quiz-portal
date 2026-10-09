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

// Sessions last 8 hours of inactivity (PHP's default is only 24 minutes, which would drop idle students).
// They are kept in the portal's own protected folder so other sites on the host cannot clear them early.
const SESSION_LIFETIME = 28800;
if (session_status() === PHP_SESSION_NONE) {
    $sessionDir = __DIR__ . '/sessions';
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
        if (mt_rand(1, 100) === 1) {
            foreach (glob($sessionDir . '/sess_*') ?: [] as $file) {
                if (@filemtime($file) < time() - SESSION_LIFETIME) {
                    @unlink($file);
                }
            }
        }
    }
    ini_set('session.gc_maxlifetime', (string) SESSION_LIFETIME);
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function asset_v(string $rel): int
{
    return (int) @filemtime(__DIR__ . '/' . $rel);
}
