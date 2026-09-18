<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function require_admin(string $loginRelPath = 'login.php'): array
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: ' . $loginRelPath);
        exit;
    }
    return ['id' => (int) $_SESSION['admin_id'], 'username' => (string) $_SESSION['admin_username']];
}

function current_admin(): ?array
{
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    return ['id' => (int) $_SESSION['admin_id'], 'username' => (string) $_SESSION['admin_username']];
}
