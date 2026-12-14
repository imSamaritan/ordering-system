-- ============================================================================
-- Fresh Produce Ordering System - Live Production Upgrade Script
-- Covers: Safe Single-Supplier Registration Constraint & DB Setup Tokens
-- Safe to run on an EXISTING live cPanel MySQL/MariaDB database via phpMyAdmin
-- without dropping tables or losing any existing orders/users/products.
--
-- IMPORTANT: Before running this script, ensure at most ONE row in `users`
-- has role = 'supplier' (demote or remove duplicate supplier rows first).
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Add users.supplier_singleton generated column if missing
SET @has_col_supplier_singleton := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'supplier_singleton'
);

SET @sql_col_supplier_singleton := IF(
  @has_col_supplier_singleton = 0,
  'ALTER TABLE `users` ADD COLUMN `supplier_singleton` TINYINT(1) GENERATED ALWAYS AS (IF(`role` = ''supplier'', 1, NULL)) STORED',
  'SELECT ''users.supplier_singleton already exists'' AS info'
);

PREPARE stmt_col_supplier_singleton FROM @sql_col_supplier_singleton;
EXECUTE stmt_col_supplier_singleton;
DEALLOCATE PREPARE stmt_col_supplier_singleton;

-- 2. Add users.uq_users_single_supplier unique index if missing
SET @has_idx_single_supplier := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND INDEX_NAME = 'uq_users_single_supplier'
);

SET @sql_idx_single_supplier := IF(
  @has_idx_single_supplier = 0,
  'ALTER TABLE `users` ADD UNIQUE KEY `uq_users_single_supplier` (`supplier_singleton`)',
  'SELECT ''uq_users_single_supplier already exists'' AS info'
);

PREPARE stmt_idx_single_supplier FROM @sql_idx_single_supplier;
EXECUTE stmt_idx_single_supplier;
DEALLOCATE PREPARE stmt_idx_single_supplier;

-- 3. Create supplier_setup_tokens table if missing
CREATE TABLE IF NOT EXISTS `supplier_setup_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `token_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `used_by_user_id` int unsigned DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_supplier_setup_token_hash` (`token_hash`),
  KEY `idx_supplier_setup_tokens_used_at` (`used_at`),
  KEY `idx_supplier_setup_tokens_expires_at` (`expires_at`),
  KEY `fk_supplier_setup_tokens_user` (`used_by_user_id`),
  CONSTRAINT `fk_supplier_setup_tokens_user` FOREIGN KEY (`used_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Record migration in phinxlog (idempotent)
INSERT IGNORE INTO `phinxlog` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES
  (20261210000800, 'EnforceSingleSupplierConstraint', NOW(), NOW(), 0);
