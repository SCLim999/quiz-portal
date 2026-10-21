<?php
declare(strict_types=1);

/*
 * Database updates. Every step first checks whether it is already done, so the list can be run on a brand-new
 * database, an old one, or one that was updated by hand, and always ends in the same shape.
 */

const MIGRATION_TABLE_OPTIONS = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

function migration_list(): array
{
    $t = MIGRATION_TABLE_OPTIONS;
    return [
        ['id' => '001_settings', 'title' => 'Settings storage (themes, backgrounds, linked course)', 'steps' => [
            ['create_table', 'settings', "CREATE TABLE settings (name VARCHAR(50) PRIMARY KEY, value MEDIUMTEXT NOT NULL) $t"],
        ]],
        ['id' => '002_student_ids', 'title' => 'Student IDs in games and login attempt log', 'steps' => [
            ['add_column', 'games', 'require_id', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['add_column', 'players', 'student_id', 'VARCHAR(20) NULL'],
            ['add_index', 'players', 'uniq_student_per_game', 'UNIQUE KEY uniq_student_per_game (game_id, student_id)'],
            ['drop_index', 'players', 'uniq_nickname_per_game'],
            ['create_table', 'login_attempts', "CREATE TABLE login_attempts (id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, attempted_at DATETIME NOT NULL, INDEX idx_ip_time (ip, attempted_at)) $t"],
        ]],
        ['id' => '003_student_accounts', 'title' => 'Student accounts', 'steps' => [
            ['create_table', 'students', "CREATE TABLE students (id INT AUTO_INCREMENT PRIMARY KEY, student_id VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(60) NOT NULL, password_hash VARCHAR(255) NOT NULL, must_change TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) $t"],
        ]],
        ['id' => '004_gameplay', 'title' => 'Question types, streaks, teams, host controls', 'steps' => [
            ['add_column', 'questions', 'type', "ENUM('mcq','tf','multi') NOT NULL DEFAULT 'mcq'"],
            ['add_column', 'questions', 'image_url', 'VARCHAR(300) NULL'],
            ['add_column', 'questions', 'correct_set', "VARCHAR(4) NOT NULL DEFAULT ''"],
            ['backfill', "UPDATE questions SET correct_set = correct_option WHERE correct_set = ''", "SELECT COUNT(*) FROM questions WHERE correct_set = ''"],
            ['modify_column', 'answers', 'selected_option', 'VARCHAR(4) NOT NULL', 'varchar(4)'],
            ['add_column', 'answers', 'bonus_points', 'INT NOT NULL DEFAULT 0'],
            ['add_column', 'players', 'streak', 'INT NOT NULL DEFAULT 0'],
            ['add_column', 'players', 'best_streak', 'INT NOT NULL DEFAULT 0'],
            ['add_column', 'players', 'team', 'TINYINT NULL'],
            ['add_column', 'games', 'team_count', 'TINYINT NOT NULL DEFAULT 0'],
            ['add_column', 'games', 'locked', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['add_column', 'games', 'paused_at', 'DATETIME NULL'],
        ]],
        ['id' => '005_avatars', 'title' => 'Avatars', 'steps' => [
            ['add_column', 'players', 'avatar', 'VARCHAR(16) NULL'],
            ['add_column', 'students', 'avatar', 'VARCHAR(16) NULL'],
        ]],
        ['id' => '006_explanations', 'title' => 'Answer explanations', 'steps' => [
            ['add_column', 'questions', 'explanation', 'TEXT NULL'],
        ]],
        ['id' => '007_join_limit', 'title' => 'Game code guessing limit', 'steps' => [
            ['create_table', 'join_attempts', "CREATE TABLE join_attempts (id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, attempted_at DATETIME NOT NULL, INDEX idx_join_ip_time (ip, attempted_at)) $t"],
        ]],
        ['id' => '008_tests', 'title' => 'Tests (one-page quizzes with marking and grades)', 'steps' => [
            ['create_table', 'tests', "CREATE TABLE tests (id INT AUTO_INCREMENT PRIMARY KEY, quiz_id INT NOT NULL, code CHAR(6) NOT NULL UNIQUE, require_id TINYINT(1) NOT NULL DEFAULT 0, pass_mark TINYINT NOT NULL DEFAULT 50, status ENUM('open','closed') NOT NULL DEFAULT 'open', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE) $t"],
            ['create_table', 'test_attempts', "CREATE TABLE test_attempts (id INT AUTO_INCREMENT PRIMARY KEY, test_id INT NOT NULL, student_id VARCHAR(20) NULL, name VARCHAR(60) NOT NULL, started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, submitted_at DATETIME NULL, score INT NOT NULL DEFAULT 0, total INT NOT NULL DEFAULT 0, UNIQUE KEY uniq_student_per_test (test_id, student_id), FOREIGN KEY (test_id) REFERENCES tests(id) ON DELETE CASCADE) $t"],
            ['create_table', 'test_answers', "CREATE TABLE test_answers (id INT AUTO_INCREMENT PRIMARY KEY, attempt_id INT NOT NULL, position INT NOT NULL, question_text TEXT NOT NULL, type VARCHAR(8) NOT NULL DEFAULT 'mcq', image_url VARCHAR(300) NULL, options TEXT NOT NULL, correct_set VARCHAR(4) NOT NULL, selected VARCHAR(4) NOT NULL DEFAULT '', is_correct TINYINT(1) NOT NULL DEFAULT 0, explanation TEXT NULL, FOREIGN KEY (attempt_id) REFERENCES test_attempts(id) ON DELETE CASCADE) $t"],
        ]],
        ['id' => '009_test_google', 'title' => 'Google sign-in for tests', 'steps' => [
            ['add_column', 'tests', 'google_login', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['add_column', 'tests', 'allowed_domain', 'VARCHAR(100) NULL'],
            ['add_column', 'test_attempts', 'email', 'VARCHAR(190) NULL'],
            ['add_index', 'test_attempts', 'uniq_email_per_test', 'UNIQUE KEY uniq_email_per_test (test_id, email)'],
        ]],
        ['id' => '010_class_list_email', 'title' => 'Google emails on the class list', 'steps' => [
            ['add_column', 'students', 'email', 'VARCHAR(190) NULL'],
            ['add_index', 'students', 'uniq_student_email', 'UNIQUE KEY uniq_student_email (email)'],
            ['add_column', 'tests', 'roster_only', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ]],
        ['id' => '011_login_log', 'title' => 'Login log', 'steps' => [
            ['create_table', 'login_log', "CREATE TABLE login_log (id BIGINT AUTO_INCREMENT PRIMARY KEY, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, area VARCHAR(12) NOT NULL, method VARCHAR(12) NOT NULL, identity VARCHAR(190) NULL, success TINYINT(1) NOT NULL DEFAULT 0, detail VARCHAR(200) NULL, ip VARCHAR(45) NOT NULL, user_agent VARCHAR(255) NULL, INDEX idx_log_time (created_at), INDEX idx_log_identity (identity), INDEX idx_log_ip (ip)) $t"],
        ]],
        ['id' => '012_test_access', 'title' => 'Student groups and tests limited to chosen students', 'steps' => [
            ['add_column', 'students', 'group_name', 'VARCHAR(60) NULL'],
            ['add_column', 'tests', 'restricted', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ['create_table', 'test_students', "CREATE TABLE test_students (test_id INT NOT NULL, student_id VARCHAR(20) NOT NULL, PRIMARY KEY (test_id, student_id), FOREIGN KEY (test_id) REFERENCES tests(id) ON DELETE CASCADE) $t"],
        ]],
        ['id' => '013_test_time_limit', 'title' => 'Test time limits', 'steps' => [
            ['add_column', 'tests', 'time_limit_minutes', 'SMALLINT NULL'],
            ['add_column', 'test_attempts', 'draft', 'MEDIUMTEXT NULL'],
            ['add_column', 'test_attempts', 'timed_out', 'TINYINT(1) NOT NULL DEFAULT 0'],
        ]],
        ['id' => '014_test_integrity', 'title' => 'Cheating controls for tests', 'steps' => [
            ['add_column', 'tests', 'leave_action', 'TINYINT NOT NULL DEFAULT 0'],
            ['add_column', 'test_attempts', 'leave_count', 'SMALLINT NOT NULL DEFAULT 0'],
            ['add_column', 'test_attempts', 'submit_reason', 'VARCHAR(10) NULL'],
            ['create_table', 'test_events', "CREATE TABLE test_events (id BIGINT AUTO_INCREMENT PRIMARY KEY, attempt_id INT NOT NULL, kind VARCHAR(12) NOT NULL, detail VARCHAR(100) NULL, created_at DATETIME NOT NULL, INDEX idx_event_attempt (attempt_id), FOREIGN KEY (attempt_id) REFERENCES test_attempts(id) ON DELETE CASCADE) $t"],
        ]],
        ['id' => '015_test_shuffle', 'title' => 'Random question order for tests', 'steps' => [
            ['add_column', 'tests', 'shuffle_mode', 'TINYINT NOT NULL DEFAULT 0'],
            ['add_column', 'test_attempts', 'shuffle_seed', 'INT NULL'],
            ['add_column', 'test_attempts', 'shuffle_mode', 'TINYINT NOT NULL DEFAULT 0'],
            ['add_column', 'test_answers', 'display_pos', 'INT NULL'],
            ['add_column', 'test_answers', 'order_letters', 'VARCHAR(4) NULL'],
        ]],
    ];
}

function migration_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

function migration_column_type(PDO $pdo, string $table, string $column): ?string
{
    $stmt = $pdo->prepare('SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute([$table, $column]);
    $type = $stmt->fetchColumn();
    return $type === false ? null : strtolower((string) $type);
}

function migration_index_exists(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?');
    $stmt->execute([$table, $index]);
    return (int) $stmt->fetchColumn() > 0;
}

/** True if this step still has to be run. */
function migration_step_pending(PDO $pdo, array $step): bool
{
    switch ($step[0]) {
        case 'create_table':
            return !migration_table_exists($pdo, $step[1]);
        case 'add_column':
            return migration_column_type($pdo, $step[1], $step[2]) === null;
        case 'modify_column':
            return migration_column_type($pdo, $step[1], $step[2]) !== $step[4];
        case 'add_index':
            return !migration_index_exists($pdo, $step[1], $step[2]);
        case 'drop_index':
            return migration_index_exists($pdo, $step[1], $step[2]);
        case 'backfill':
            try {
                return (int) $pdo->query($step[2])->fetchColumn() > 0;
            } catch (PDOException $e) {
                return true; // the column it needs does not exist yet
            }
    }
    return false;
}

function migration_step_label(array $step): string
{
    switch ($step[0]) {
        case 'create_table': return 'create table ' . $step[1];
        case 'add_column': return 'add ' . $step[1] . '.' . $step[2];
        case 'modify_column': return 'change ' . $step[1] . '.' . $step[2];
        case 'add_index': return 'add index ' . $step[2] . ' on ' . $step[1];
        case 'drop_index': return 'remove index ' . $step[2] . ' from ' . $step[1];
        case 'backfill': return 'fill in missing values';
    }
    return $step[0];
}

function migration_step_run(PDO $pdo, array $step): void
{
    switch ($step[0]) {
        case 'create_table':
            $pdo->exec($step[2]);
            break;
        case 'add_column':
            $pdo->exec("ALTER TABLE `{$step[1]}` ADD COLUMN `{$step[2]}` {$step[3]}");
            break;
        case 'modify_column':
            $pdo->exec("ALTER TABLE `{$step[1]}` MODIFY COLUMN `{$step[2]}` {$step[3]}");
            break;
        case 'add_index':
            $pdo->exec("ALTER TABLE `{$step[1]}` ADD {$step[3]}");
            break;
        case 'drop_index':
            $pdo->exec("ALTER TABLE `{$step[1]}` DROP INDEX `{$step[2]}`");
            break;
        case 'backfill':
            $pdo->exec($step[1]);
            break;
    }
}

/** Each update with how many of its steps are still missing (0 means applied) and when it was recorded. */
function migrations_status(PDO $pdo): array
{
    $recorded = [];
    if (migration_table_exists($pdo, 'schema_migrations')) {
        $recorded = $pdo->query('SELECT id, applied_at FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $out = [];
    foreach (migration_list() as $m) {
        $pending = 0;
        foreach ($m['steps'] as $step) {
            if (migration_step_pending($pdo, $step)) {
                $pending++;
            }
        }
        $out[] = ['id' => $m['id'], 'title' => $m['title'], 'pending' => $pending, 'steps' => count($m['steps']), 'applied_at' => $recorded[$m['id']] ?? null];
    }
    return $out;
}

function migrations_pending_count(PDO $pdo): int
{
    return count(array_filter(migrations_status($pdo), fn($m) => $m['pending'] > 0));
}

/**
 * Runs every missing step. Returns ['log' => [...], 'error' => null|string]. Stops at the first failing step,
 * so nothing is half-hidden, and a re-run continues from there.
 */
function migrations_apply(PDO $pdo): array
{
    $log = [];
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (id VARCHAR(60) PRIMARY KEY, applied_at DATETIME NOT NULL) ' . MIGRATION_TABLE_OPTIONS);
        $record = $pdo->prepare('INSERT INTO schema_migrations (id, applied_at) VALUES (?, ?) ON DUPLICATE KEY UPDATE applied_at = applied_at');
        foreach (migration_list() as $m) {
            $ran = 0;
            foreach ($m['steps'] as $step) {
                if (!migration_step_pending($pdo, $step)) {
                    continue;
                }
                try {
                    migration_step_run($pdo, $step);
                } catch (PDOException $e) {
                    return ['log' => $log, 'error' => $m['title'] . ' (' . migration_step_label($step) . '): ' . $e->getMessage()];
                }
                $log[] = ucfirst(migration_step_label($step));
                $ran++;
            }
            $record->execute([$m['id'], date('Y-m-d H:i:s')]);
        }
    } catch (PDOException $e) {
        return ['log' => $log, 'error' => $e->getMessage()];
    }
    return ['log' => $log, 'error' => null];
}

/** Cheap check for page loads: the answer is remembered in the session for a few minutes. */
function migrations_up_to_date(PDO $pdo): bool
{
    if (!empty($_SESSION['mig_ok_until']) && $_SESSION['mig_ok_until'] > time()) {
        return true;
    }
    $ok = migrations_pending_count($pdo) === 0;
    if ($ok) {
        $_SESSION['mig_ok_until'] = time() + 600;
    }
    return $ok;
}
