-- ============================================================================
-- Fresh Produce Ordering System - Live Production Upgrade Script
-- Covers: Phase 26 (Supplier Delivery Schedule Index) & Live Auto-Sync Indexes
-- Safe to run on an EXISTING live cPanel MySQL/MariaDB database via phpMyAdmin
-- without dropping tables or losing any existing orders/users/products.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Add orders.idx_orders_delivery_status if missing
SET @has_idx_delivery_status := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND INDEX_NAME = 'idx_orders_delivery_status'
);

SET @sql_idx_delivery_status := IF(
  @has_idx_delivery_status = 0,
  'ALTER TABLE `orders` ADD INDEX `idx_orders_delivery_status` (`requested_delivery_date`, `status`)',
  'SELECT ''idx_orders_delivery_status already exists'' AS info'
);

PREPARE stmt_idx_delivery_status FROM @sql_idx_delivery_status;
EXECUTE stmt_idx_delivery_status;
DEALLOCATE PREPARE stmt_idx_delivery_status;

-- 2. Add orders.idx_orders_updated_at if missing
SET @has_idx_orders_updated := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND INDEX_NAME = 'idx_orders_updated_at'
);

SET @sql_idx_orders_updated := IF(
  @has_idx_orders_updated = 0,
  'ALTER TABLE `orders` ADD INDEX `idx_orders_updated_at` (`updated_at`)',
  'SELECT ''idx_orders_updated_at already exists'' AS info'
);

PREPARE stmt_idx_orders_updated FROM @sql_idx_orders_updated;
EXECUTE stmt_idx_orders_updated;
DEALLOCATE PREPARE stmt_idx_orders_updated;

-- 3. Add orders.idx_orders_user_updated_at if missing
SET @has_idx_orders_user_updated := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'orders'
    AND INDEX_NAME = 'idx_orders_user_updated_at'
);

SET @sql_idx_orders_user_updated := IF(
  @has_idx_orders_user_updated = 0,
  'ALTER TABLE `orders` ADD INDEX `idx_orders_user_updated_at` (`user_id`, `updated_at`)',
  'SELECT ''idx_orders_user_updated_at already exists'' AS info'
);

PREPARE stmt_idx_orders_user_updated FROM @sql_idx_orders_user_updated;
EXECUTE stmt_idx_orders_user_updated;
DEALLOCATE PREPARE stmt_idx_orders_user_updated;

-- 4. Add products.idx_products_updated_at if missing
SET @has_idx_products_updated := (
  SELECT COUNT(*)
  FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'products'
    AND INDEX_NAME = 'idx_products_updated_at'
);

SET @sql_idx_products_updated := IF(
  @has_idx_products_updated = 0,
  'ALTER TABLE `products` ADD INDEX `idx_products_updated_at` (`updated_at`)',
  'SELECT ''idx_products_updated_at already exists'' AS info'
);

PREPARE stmt_idx_products_updated FROM @sql_idx_products_updated;
EXECUTE stmt_idx_products_updated;
DEALLOCATE PREPARE stmt_idx_products_updated;

-- 5. Record migrations in phinxlog (idempotent)
INSERT IGNORE INTO `phinxlog` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES
  (20261130000600, 'AddSupplierDeliveryScheduleIndex', NOW(), NOW(), 0),
  (20261130000700, 'AddLiveSyncIndexes', NOW(), NOW(), 0);
