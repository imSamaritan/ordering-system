-- ============================================================================
-- Fresh Produce Ordering System - Live Production Upgrade Script (Phase 41)
-- Covers: Add 'shipping' fulfillment status to orders.status ENUM
-- Safe to run on an EXISTING live cPanel MySQL/MariaDB database via phpMyAdmin
-- without dropping tables or losing any existing orders/users/products.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Expand orders.status ENUM to include 'shipping' between 'in_progress' (Picking) and 'delivered'
ALTER TABLE `orders`
  MODIFY COLUMN `status` ENUM(
    'pending',
    'received',
    'in_progress',
    'shipping',
    'delivered',
    'declined',
    'cancelled'
  ) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending';

-- 2. Record migration in phinxlog (idempotent)
INSERT IGNORE INTO `phinxlog` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`) VALUES
  (20261228001000, 'AddShippingOrderStatus', NOW(), NOW(), 0);
