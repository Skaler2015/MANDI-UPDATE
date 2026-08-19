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
