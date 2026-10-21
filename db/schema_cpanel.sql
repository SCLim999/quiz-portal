
CREATE TABLE admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quizzes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT NOT NULL,
  question_text VARCHAR(500) NOT NULL,
  option_a VARCHAR(200) NOT NULL,
  option_b VARCHAR(200) NOT NULL,
  option_c VARCHAR(200) NOT NULL,
  option_d VARCHAR(200) NOT NULL,
  correct_option ENUM('a','b','c','d') NOT NULL,
  correct_set VARCHAR(4) NOT NULL DEFAULT '',
  type ENUM('mcq','tf','multi') NOT NULL DEFAULT 'mcq',
  image_url VARCHAR(300) NULL,
  explanation TEXT NULL,
  time_limit_seconds INT NOT NULL DEFAULT 20,
  order_index INT NOT NULL DEFAULT 0,
  FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE games (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT NOT NULL,
  pin CHAR(6) NOT NULL UNIQUE,
  status ENUM('lobby','question','reveal','leaderboard','ended') NOT NULL DEFAULT 'lobby',
  current_question_index INT NOT NULL DEFAULT -1,
  question_started_at DATETIME NULL,
  require_id TINYINT(1) NOT NULL DEFAULT 0,
  team_count TINYINT NOT NULL DEFAULT 0,
  locked TINYINT(1) NOT NULL DEFAULT 0,
  paused_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE players (
  id INT AUTO_INCREMENT PRIMARY KEY,
  game_id INT NOT NULL,
  nickname VARCHAR(30) NOT NULL,
  student_id VARCHAR(20) NULL,
  streak INT NOT NULL DEFAULT 0,
  best_streak INT NOT NULL DEFAULT 0,
  team TINYINT NULL,
  avatar VARCHAR(16) NULL,
  score INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE,
  UNIQUE KEY uniq_student_per_game (game_id, student_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE answers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  game_id INT NOT NULL,
  player_id INT NOT NULL,
  question_id INT NOT NULL,
  selected_option VARCHAR(4) NOT NULL,
  bonus_points INT NOT NULL DEFAULT 0,
  is_correct TINYINT(1) NOT NULL,
  answer_time_ms INT NOT NULL,
  points_awarded INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE,
  FOREIGN KEY (player_id) REFERENCES players(id) ON DELETE CASCADE,
  FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
  UNIQUE KEY uniq_answer_per_question (player_id, question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  name VARCHAR(50) PRIMARY KEY,
  value MEDIUMTEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  INDEX idx_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE join_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  INDEX idx_join_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE students (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id VARCHAR(20) NOT NULL UNIQUE,
  name VARCHAR(60) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  must_change TINYINT(1) NOT NULL DEFAULT 1,
  avatar VARCHAR(16) NULL,
  email VARCHAR(190) NULL UNIQUE,
  group_name VARCHAR(60) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT NOT NULL,
  code CHAR(6) NOT NULL UNIQUE,
  require_id TINYINT(1) NOT NULL DEFAULT 0,
  pass_mark TINYINT NOT NULL DEFAULT 50,
  google_login TINYINT(1) NOT NULL DEFAULT 0,
  allowed_domain VARCHAR(100) NULL,
  roster_only TINYINT(1) NOT NULL DEFAULT 0,
  restricted TINYINT(1) NOT NULL DEFAULT 0,
  time_limit_minutes SMALLINT NULL,
  leave_action TINYINT NOT NULL DEFAULT 0,
  shuffle_mode TINYINT NOT NULL DEFAULT 0,
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE test_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  test_id INT NOT NULL,
  student_id VARCHAR(20) NULL,
  email VARCHAR(190) NULL,
  name VARCHAR(60) NOT NULL,
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  submitted_at DATETIME NULL,
  score INT NOT NULL DEFAULT 0,
  total INT NOT NULL DEFAULT 0,
  draft MEDIUMTEXT NULL,
  timed_out TINYINT(1) NOT NULL DEFAULT 0,
  leave_count SMALLINT NOT NULL DEFAULT 0,
  submit_reason VARCHAR(10) NULL,
  shuffle_seed INT NULL,
  shuffle_mode TINYINT NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_student_per_test (test_id, student_id),
  UNIQUE KEY uniq_email_per_test (test_id, email),
  FOREIGN KEY (test_id) REFERENCES tests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE test_answers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  attempt_id INT NOT NULL,
  position INT NOT NULL,
  question_text TEXT NOT NULL,
  type VARCHAR(8) NOT NULL DEFAULT 'mcq',
  image_url VARCHAR(300) NULL,
  options TEXT NOT NULL,
  correct_set VARCHAR(4) NOT NULL,
  display_pos INT NULL,
  order_letters VARCHAR(4) NULL,
  selected VARCHAR(4) NOT NULL DEFAULT '',
  is_correct TINYINT(1) NOT NULL DEFAULT 0,
  explanation TEXT NULL,
  FOREIGN KEY (attempt_id) REFERENCES test_attempts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_log (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  area VARCHAR(12) NOT NULL,
  method VARCHAR(12) NOT NULL,
  identity VARCHAR(190) NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  detail VARCHAR(200) NULL,
  ip VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255) NULL,
  INDEX idx_log_time (created_at),
  INDEX idx_log_identity (identity),
  INDEX idx_log_ip (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE test_students (
  test_id INT NOT NULL,
  student_id VARCHAR(20) NOT NULL,
  PRIMARY KEY (test_id, student_id),
  FOREIGN KEY (test_id) REFERENCES tests(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE test_events (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  attempt_id INT NOT NULL,
  kind VARCHAR(12) NOT NULL,
  detail VARCHAR(100) NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_event_attempt (attempt_id),
  FOREIGN KEY (attempt_id) REFERENCES test_attempts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
