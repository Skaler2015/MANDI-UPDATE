-- MandiUpdate — complete database schema
--
-- GENERATED FILE — do not edit by hand.
-- Rebuild with: php bin/build_schema_sql.php
--
-- For hosting without shell access: create an empty database, then import
-- this file in phpMyAdmin (Import tab, or paste into the SQL tab).
-- It also records the migrations as applied, so `php bin/migrate.php`
-- will not try to run them again.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `migrations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `migration` VARCHAR(190) NOT NULL,
  `batch` INT UNSIGNED NOT NULL,
  `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_migrations_migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- 001_create_users_table.sql
-- ----------------------------------------------------------------------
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

-- ----------------------------------------------------------------------
-- 002_create_taxonomy_tables.sql
-- ----------------------------------------------------------------------
-- Normalised geography and crop taxonomy. Rows are created by the importer as
-- new names appear in the feed; `name_key` is the case/punctuation-folded form
-- used for lookups so one mandi cannot be stored twice under two spellings.

CREATE TABLE IF NOT EXISTS `states` (
  `id`         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(120) NOT NULL,
  `name_key`   VARCHAR(120) NOT NULL,
  `name_hi`    VARCHAR(160) NULL DEFAULT NULL,
  `slug`       VARCHAR(140) NOT NULL,
  `status`     TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_states_name_key` (`name_key`),
  UNIQUE KEY `uq_states_slug` (`slug`),
  KEY `idx_states_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `districts` (
  `id`         MEDIUMINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `state_id`   SMALLINT UNSIGNED  NOT NULL,
  `name`       VARCHAR(120) NOT NULL,
  `name_key`   VARCHAR(120) NOT NULL,
  `name_hi`    VARCHAR(160) NULL DEFAULT NULL,
  `slug`       VARCHAR(140) NOT NULL,
  `status`     TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_districts_state_name` (`state_id`, `name_key`),
  UNIQUE KEY `uq_districts_state_slug` (`state_id`, `slug`),
  KEY `idx_districts_status` (`status`),
  CONSTRAINT `fk_districts_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `markets` (
  `id`          MEDIUMINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `state_id`    SMALLINT UNSIGNED  NOT NULL,
  `district_id` MEDIUMINT UNSIGNED NOT NULL,
  `name`        VARCHAR(160) NOT NULL,
  `name_key`    VARCHAR(160) NOT NULL,
  `name_hi`     VARCHAR(200) NULL DEFAULT NULL,
  `slug`        VARCHAR(180) NOT NULL,
  `status`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_markets_district_name` (`district_id`, `name_key`),
  UNIQUE KEY `uq_markets_district_slug` (`district_id`, `slug`),
  KEY `idx_markets_state` (`state_id`),
  KEY `idx_markets_status` (`status`),
  CONSTRAINT `fk_markets_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_markets_district` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `commodities` (
  `id`         MEDIUMINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(160) NOT NULL,
  `name_key`   VARCHAR(160) NOT NULL,
  `name_hi`    VARCHAR(200) NULL DEFAULT NULL,
  `slug`       VARCHAR(180) NOT NULL,
  `status`     TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_commodities_name_key` (`name_key`),
  UNIQUE KEY `uq_commodities_slug` (`slug`),
  KEY `idx_commodities_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- 003_create_mandi_prices_table.sql
-- ----------------------------------------------------------------------
-- Price history. Every imported row is kept permanently; the importer updates a
-- row in place only when the source actually changed (see ImportService).
CREATE TABLE IF NOT EXISTS `mandi_prices` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `price_date`       DATE            NOT NULL,
  `state_id`         SMALLINT UNSIGNED  NOT NULL,
  `district_id`      MEDIUMINT UNSIGNED NOT NULL,
  `market_id`        MEDIUMINT UNSIGNED NOT NULL,
  `commodity_id`     MEDIUMINT UNSIGNED NOT NULL,
  `variety`          VARCHAR(120) NULL DEFAULT NULL,
  `grade`            VARCHAR(80)  NULL DEFAULT NULL,
  `min_price`        DECIMAL(12,2) NULL DEFAULT NULL,
  `max_price`        DECIMAL(12,2) NULL DEFAULT NULL,
  `modal_price`      DECIMAL(12,2) NOT NULL,
  `arrival`          DECIMAL(14,3) NULL DEFAULT NULL,
  -- Unit of `arrival` is deliberately NULL until it has been confirmed against
  -- a real API response; the feed does not label it in the record itself.
  `arrival_unit`     VARCHAR(20)  NULL DEFAULT NULL,
  `source`           VARCHAR(60)  NOT NULL DEFAULT 'data.gov.in',
  `source_record_id` VARCHAR(100) NULL DEFAULT NULL,
  -- sha1(price_date|state|district|market|commodity|variety|grade), folded for
  -- case and punctuation. This is the duplicate key (brief §17).
  `record_hash`      CHAR(40)     NOT NULL,
  `is_manually_edited` TINYINT(1) NOT NULL DEFAULT 0,
  `imported_at`      DATETIME     NULL DEFAULT NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mandi_prices_record_hash` (`record_hash`),
  KEY `idx_prices_date` (`price_date`),
  KEY `idx_prices_state_date` (`state_id`, `price_date`),
  KEY `idx_prices_district_date` (`district_id`, `price_date`),
  KEY `idx_prices_market_date` (`market_id`, `price_date`),
  KEY `idx_prices_commodity_date` (`commodity_id`, `price_date`),
  -- Serves the mandi + crop history page, the heaviest read path.
  KEY `idx_prices_market_commodity_date` (`market_id`, `commodity_id`, `price_date`),
  KEY `idx_prices_state_commodity_date` (`state_id`, `commodity_id`, `price_date`),
  CONSTRAINT `fk_prices_state` FOREIGN KEY (`state_id`) REFERENCES `states` (`id`),
  CONSTRAINT `fk_prices_district` FOREIGN KEY (`district_id`) REFERENCES `districts` (`id`),
  CONSTRAINT `fk_prices_market` FOREIGN KEY (`market_id`) REFERENCES `markets` (`id`),
  CONSTRAINT `fk_prices_commodity` FOREIGN KEY (`commodity_id`) REFERENCES `commodities` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- 004_create_import_tables.sql
-- ----------------------------------------------------------------------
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

-- ----------------------------------------------------------------------
-- 005_create_api_settings_table.sql
-- ----------------------------------------------------------------------
-- Runtime API configuration editable from the admin panel.
--
-- The API key itself lives in .env. This table stores it only if an operator
-- chooses to manage the key from the admin UI, and then only encrypted
-- (AES-256-GCM via APP_KEY). `.env` always wins when both are present, so a
-- deployment can keep the key entirely out of the database.
CREATE TABLE IF NOT EXISTS `api_settings` (
  `id`               SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider`         VARCHAR(80)  NOT NULL DEFAULT 'data.gov.in',
  `resource_id`      VARCHAR(120) NOT NULL,
  `base_url`         VARCHAR(255) NOT NULL DEFAULT 'https://api.data.gov.in/resource',
  `api_key_encrypted` VARBINARY(512) NULL DEFAULT NULL,
  `import_frequency_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  `page_limit`       SMALLINT UNSIGNED NOT NULL DEFAULT 1000,
  `max_pages`        SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  `timeout_seconds`  SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  `retry_count`      TINYINT UNSIGNED  NOT NULL DEFAULT 3,
  `throttle_ms`      SMALLINT UNSIGNED NOT NULL DEFAULT 500,
  -- Confirmed canonical field => API field-name mapping, filled in from the
  -- admin API test page once a real response has been inspected.
  `field_map`        JSON NULL DEFAULT NULL,
  `field_map_verified_at` DATETIME NULL DEFAULT NULL,
  `status`           TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_settings_provider` (`provider`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- 006_create_seo_and_settings_tables.sql
-- ----------------------------------------------------------------------
-- Per-page SEO overrides. Rows exist only for pages an operator has customised;
-- everything else is generated from templates in `site_settings`.
CREATE TABLE IF NOT EXISTS `seo_pages` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `page_type`        ENUM('home','state','district','market','commodity','market_commodity','static') NOT NULL,
  `entity_id`        INT UNSIGNED NULL DEFAULT NULL,
  `path`             VARCHAR(255) NOT NULL,
  `title`            VARCHAR(255) NULL DEFAULT NULL,
  `meta_description` VARCHAR(500) NULL DEFAULT NULL,
  `canonical_url`    VARCHAR(255) NULL DEFAULT NULL,
  `og_image`         VARCHAR(255) NULL DEFAULT NULL,
  `index_status`     ENUM('index','noindex') NOT NULL DEFAULT 'index',
  `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_seo_pages_path` (`path`),
  KEY `idx_seo_pages_type_entity` (`page_type`, `entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Key/value site configuration edited from the admin panel (titles, SEO
-- templates, analytics ids, AdSense snippet, footer text).
CREATE TABLE IF NOT EXISTS `site_settings` (
  `setting_key`   VARCHAR(100) NOT NULL,
  `setting_value` TEXT NULL DEFAULT NULL,
  `setting_group` VARCHAR(60) NOT NULL DEFAULT 'general',
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`),
  KEY `idx_site_settings_group` (`setting_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------
-- 007_create_price_edit_logs_table.sql
-- ----------------------------------------------------------------------
-- Audit trail for manual price corrections (brief §44). Source history is never
-- overwritten without a row here recording what changed, who changed it and why.
CREATE TABLE IF NOT EXISTS `price_edit_logs` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `mandi_price_id` BIGINT UNSIGNED NOT NULL,
  `field`          VARCHAR(40)  NOT NULL,
  `original_value` VARCHAR(255) NULL DEFAULT NULL,
  `new_value`      VARCHAR(255) NULL DEFAULT NULL,
  `edited_by`      INT UNSIGNED NULL DEFAULT NULL,
  `edited_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `edit_reason`    VARCHAR(500) NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_price_edit_logs_price` (`mandi_price_id`),
  KEY `idx_price_edit_logs_user` (`edited_by`),
  CONSTRAINT `fk_price_edit_logs_price` FOREIGN KEY (`mandi_price_id`) REFERENCES `mandi_prices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_price_edit_logs_user` FOREIGN KEY (`edited_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Record every migration above as applied.
INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES ('001_create_users_table.sql', 1);
INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES ('002_create_taxonomy_tables.sql', 1);
INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES ('003_create_mandi_prices_table.sql', 1);
INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES ('004_create_import_tables.sql', 1);
INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES ('005_create_api_settings_table.sql', 1);
INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES ('006_create_seo_and_settings_tables.sql', 1);
INSERT IGNORE INTO `migrations` (`migration`, `batch`) VALUES ('007_create_price_edit_logs_table.sql', 1);

SET FOREIGN_KEY_CHECKS = 1;
