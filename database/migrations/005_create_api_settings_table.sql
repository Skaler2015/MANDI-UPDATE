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
