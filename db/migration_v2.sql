ALTER TABLE games ADD COLUMN require_id TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE players ADD COLUMN student_id VARCHAR(20) NULL;
ALTER TABLE players ADD UNIQUE KEY uniq_student_per_game (game_id, student_id);
ALTER TABLE players DROP INDEX uniq_nickname_per_game;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  INDEX idx_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
