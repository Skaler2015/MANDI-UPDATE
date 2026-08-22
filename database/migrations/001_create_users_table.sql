-- Admin users. Passwords are stored as PHP password_hash() output (bcrypt/argon2id).
CREATE TABLE IF NOT EXISTS `users` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`              VARCHAR(120)  NOT NULL,
  `email`             VARCHAR(190)  NOT NULL,
  `password`          VARCHAR(255)  NOT NULL,
  `role`              ENUM('admin','editor','viewer') NOT NULL DEFAULT 'viewer',
  `status`            TINYINT(1)    NOT NULL DEFAULT 1,
  `last_login_at`     DATETIME      NULL DEFAULT NULL,
  `last_login_ip`     VARCHAR(45)   NULL DEFAULT NULL,
  `created_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
