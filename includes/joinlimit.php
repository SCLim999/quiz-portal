<?php
declare(strict_types=1);

/*
 * Stops someone from trying game codes one after another. Only wrong codes are counted, so a whole classroom
 * behind one school network can join normally. If the join_attempts table does not exist yet, the limit stays off.
 */
const JOIN_MAX_FAILURES = 60;
const JOIN_WINDOW_SECONDS = 300;

function join_client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
}

function join_is_blocked(PDO $pdo): bool
{
    try {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM join_attempts WHERE ip = ? AND attempted_at > ?');
        $stmt->execute([join_client_ip(), date('Y-m-d H:i:s', time() - JOIN_WINDOW_SECONDS)]);
        return (int) $stmt->fetchColumn() >= JOIN_MAX_FAILURES;
    } catch (PDOException $e) {
        return false;
    }
}

function join_record_failure(PDO $pdo): void
{
    try {
        $pdo->prepare('INSERT INTO join_attempts (ip, attempted_at) VALUES (?, ?)')->execute([join_client_ip(), date('Y-m-d H:i:s')]);
        $pdo->prepare('DELETE FROM join_attempts WHERE attempted_at < ?')->execute([date('Y-m-d H:i:s', time() - 3600)]);
    } catch (PDOException $e) {
    }
}

/** Call before looking a code up: answers 429 if this visitor has guessed too many wrong codes. */
function join_guard(PDO $pdo): void
{
    if (join_is_blocked($pdo)) {
        json_error('Too many wrong game codes. Please wait a few minutes and try again.', 429);
    }
}
