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
