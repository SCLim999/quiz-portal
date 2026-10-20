<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

// The login log is optional: if its file is not uploaded yet, logging is simply skipped.
if (is_file(__DIR__ . '/loginlog.php')) {
    require_once __DIR__ . '/loginlog.php';
}
if (!function_exists('login_log')) {
    function login_log(PDO $pdo, string $area, string $method, ?string $identity, bool $success, ?string $detail = null): void
    {
    }
}

function require_admin(string $loginRelPath = 'login.php'): array
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: ' . $loginRelPath);
        exit;
    }
    migrations_guard();
    return ['id' => (int) $_SESSION['admin_id'], 'username' => (string) $_SESSION['admin_username']];
}

/** If the database is behind the code, send the instructor to the update page instead of letting pages fail. */
function migrations_guard(): void
{
    if (in_array(basename((string) $_SERVER['SCRIPT_NAME']), ['system.php', 'backup_download.php'], true)) {
        return;
    }
    if (!is_file(__DIR__ . '/migrations.php')) {
        return; // update file not uploaded yet: keep the portal working
    }
    require_once __DIR__ . '/migrations.php';
    try {
        if (migrations_up_to_date(get_pdo())) {
            return;
        }
    } catch (Throwable $e) {
        return;
    }
    $base = rtrim(str_replace('\\', '/', dirname(dirname((string) $_SERVER['SCRIPT_NAME']))), '/');
    header('Location: ' . $base . '/admin/system.php?pending=1');
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_valid(): bool
{
    return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''));
}

const LOGIN_MAX_FAILURES = 5;
const LOGIN_WINDOW_SECONDS = 900;

function login_client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

// $key defaults to the visitor IP; students are limited per student ID instead.
// If the login_attempts table has not been created yet, throttling quietly stays off.
function login_is_locked(PDO $pdo, ?string $key = null): bool
{
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > ?');
        $stmt->execute([$key ?? login_client_ip(), date('Y-m-d H:i:s', time() - LOGIN_WINDOW_SECONDS)]);
        return (int) $stmt->fetchColumn() >= LOGIN_MAX_FAILURES;
    } catch (PDOException $e) {
        return false;
    }
}

function login_record_failure(PDO $pdo, ?string $key = null): void
{
    try {
        $pdo->prepare('INSERT INTO login_attempts (ip, attempted_at) VALUES (?, ?)')
            ->execute([$key ?? login_client_ip(), date('Y-m-d H:i:s')]);
        $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')
            ->execute([date('Y-m-d H:i:s', time() - 86400)]);
    } catch (PDOException $e) {
    }
}

function login_clear_failures(PDO $pdo, ?string $key = null): void
{
    try {
        $pdo->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$key ?? login_client_ip()]);
    } catch (PDOException $e) {
    }
}

function current_admin(): ?array
{
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    return ['id' => (int) $_SESSION['admin_id'], 'username' => (string) $_SESSION['admin_username']];
}
