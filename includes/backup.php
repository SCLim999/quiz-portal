<?php
declare(strict_types=1);

/** Streams a complete SQL backup (structure and data) that phpMyAdmin's Import can restore. */
function backup_dump(PDO $pdo): void
{
    $skip = ['login_attempts', 'join_attempts']; // temporary security logs, not worth keeping
    echo "-- Quiz Portal backup\n";
    echo '-- Created ' . date('Y-m-d H:i:s') . "\n";
    echo "-- Restore: phpMyAdmin > select the database > Import this file.\n";
    echo "-- Contains password hashes: keep this file private. Uploaded pictures (the uploads folder) are not included.\n\n";
    echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        if (in_array($table, $skip, true)) {
            continue;
        }
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
        echo "DROP TABLE IF EXISTS `$table`;\n$create;\n\n";

        $columns = null;
        $batch = [];
        $rows = $pdo->query("SELECT * FROM `$table`");
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            if ($columns === null) {
                $columns = '`' . implode('`, `', array_keys($row)) . '`';
            }
            $batch[] = '(' . implode(', ', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
            if (count($batch) >= 100) {
                echo "INSERT INTO `$table` ($columns) VALUES\n" . implode(",\n", $batch) . ";\n";
                $batch = [];
            }
        }
        if ($batch) {
            echo "INSERT INTO `$table` ($columns) VALUES\n" . implode(",\n", $batch) . ";\n";
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n";
}
