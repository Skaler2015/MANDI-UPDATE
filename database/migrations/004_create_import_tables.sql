-- One row per importer run, plus the per-record rejects that run produced.
CREATE TABLE IF NOT EXISTS `import_logs` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `started_at`        DATETIME     NOT NULL,
  `completed_at`      DATETIME     NULL DEFAULT NULL,
  `status`            ENUM('running','success','partial','failed') NOT NULL DEFAULT 'running',
  `trigger_source`    ENUM('cron','web','manual','test') NOT NULL DEFAULT 'cron',
  `filters`           VARCHAR(500) NULL DEFAULT NULL,
  `api_requests`      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `records_fetched`   INT UNSIGNED NOT NULL DEFAULT 0,
  `records_inserted`  INT UNSIGNED NOT NULL DEFAULT 0,
  `records_updated`   INT UNSIGNED NOT NULL DEFAULT 0,
  `records_skipped`   INT UNSIGNED NOT NULL DEFAULT 0,
  `records_failed`    INT UNSIGNED NOT NULL DEFAULT 0,
  `duration_ms`       INT UNSIGNED NULL DEFAULT NULL,
  `error_message`     TEXT NULL DEFAULT NULL,
  `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_import_logs_started` (`started_at`),
  KEY `idx_import_logs_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rejected records are stored, never discarded (brief §18).
CREATE TABLE IF NOT EXISTS `import_record_errors` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `import_log_id` BIGINT UNSIGNED NOT NULL,
  `reason`        VARCHAR(500) NOT NULL,
  `raw_record`    JSON NULL DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_record_errors_log` (`import_log_id`),
  CONSTRAINT `fk_record_errors_log` FOREIGN KEY (`import_log_id`) REFERENCES `import_logs` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every outbound API call, for the health monitor (brief §23).
CREATE TABLE IF NOT EXISTS `api_health_checks` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `checked_at`     DATETIME     NOT NULL,
  `context`        ENUM('import','test','health') NOT NULL DEFAULT 'health',
  `success`        TINYINT(1)   NOT NULL DEFAULT 0,
  `http_status`    SMALLINT UNSIGNED NULL DEFAULT NULL,
  `response_ms`    INT UNSIGNED NULL DEFAULT NULL,
  `records_returned` INT UNSIGNED NULL DEFAULT NULL,
  `attempts`       TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `error_message`  VARCHAR(1000) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_health_checked_at` (`checked_at`),
  KEY `idx_health_success` (`success`, `checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
