<?php
// Copy to config.local.php on the server and fill in the values from cPanel > MySQL Databases.
define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'cpaneluser_quizportal');
define('DB_USER', 'cpaneluser_quizuser');
define('DB_PASS', 'the-password-you-set');
// Optional: enables the "Sign in with Google" button on the instructor login page.
// define('GOOGLE_CLIENT_ID', '1234567890-abcdef.apps.googleusercontent.com');
