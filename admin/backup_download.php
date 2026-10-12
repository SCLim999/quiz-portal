<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/backup.php';

require_admin();

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="quiz-portal-backup-' . date('Ymd-His') . '.sql"');
header('Cache-Control: no-store');

backup_dump(get_pdo());
