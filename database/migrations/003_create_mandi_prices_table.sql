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
