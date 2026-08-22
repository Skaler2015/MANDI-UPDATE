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
