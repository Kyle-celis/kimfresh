-- KimFresh database security hardening.
-- Run once as a MySQL administrator, then put the same credentials in .env.
--
-- Replace CHANGE_ME with a long random password before running this file.
-- The application account deliberately has no CREATE/ALTER/DROP privileges.
-- Run schema changes with a separate migration/admin account.

CREATE USER IF NOT EXISTS 'kimfresh_app'@'localhost' IDENTIFIED BY 'CHANGE_ME';
ALTER USER 'kimfresh_app'@'localhost' IDENTIFIED BY 'CHANGE_ME';

GRANT SELECT, INSERT, UPDATE, DELETE ON `kimfresh`.* TO 'kimfresh_app'@'localhost';
FLUSH PRIVILEGES;

-- Bearer tokens and rate-limit storage. Safe to run on an existing database.
CREATE TABLE IF NOT EXISTS `api_tokens` (
  `token_id` int NOT NULL AUTO_INCREMENT,
  `role` varchar(20) NOT NULL,
  `user_id` int NOT NULL,
  `token_hash` char(64) NOT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `last_used_at` datetime DEFAULT NULL,
  `expires_at` datetime NOT NULL,
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `token_hash` (`token_hash`),
  KEY `role_user` (`role`, `user_id`),
  KEY `expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `success` tinyint(1) NOT NULL DEFAULT 0,
  `attempted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_lookup` (`email`,`ip`,`success`,`attempted_at`),
  KEY `idx_cleanup` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `bucket` varchar(60) NOT NULL,
  `identifier` char(64) NOT NULL,
  `window_start` datetime NOT NULL,
  `hits` int NOT NULL DEFAULT 1,
  PRIMARY KEY (`bucket`, `identifier`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- OTP/reset codes are stored as SHA-256 hashes (64 hex characters), not
-- plaintext six-digit codes. Widen existing columns before deploying the app.
ALTER TABLE `driver`
  MODIFY COLUMN `otp_code` varchar(64) DEFAULT NULL,
  MODIFY COLUMN `reset_otp` varchar(64) DEFAULT NULL;
ALTER TABLE `retailer`
  MODIFY COLUMN `otp_code` varchar(64) DEFAULT NULL,
  MODIFY COLUMN `reset_otp` varchar(64) DEFAULT NULL;

-- Remove stale tokens and rate-limit windows opportunistically.
-- The application also cleans these up, but a scheduled job is more reliable.
-- DELETE FROM api_tokens WHERE expires_at < NOW();
-- DELETE FROM rate_limits WHERE window_start < (NOW() - INTERVAL 1 DAY);
