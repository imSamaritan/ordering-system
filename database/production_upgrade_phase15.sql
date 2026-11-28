-- ============================================================================
-- Fresh Produce Ordering System - Live Production Upgrade Script
-- Covers: Phase 15 (Saved Order Templates / Standing Lists)
-- Safe to run on an EXISTING live cPanel MySQL/MariaDB database via phpMyAdmin
-- without dropping tables or losing any existing orders/users/products.
-- ============================================================================

SET NAMES utf8mb4;

-- 1. Create order_templates table (idempotent)
CREATE TABLE IF NOT EXISTS `order_templates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `default_notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_order_templates_user_name` (`user_id`, `name`),
  CONSTRAINT `fk_order_templates_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Create order_template_items table (idempotent)
CREATE TABLE IF NOT EXISTS `order_template_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `template_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_order_template_items_tpl_prod` (`template_id`, `product_id`),
  KEY `idx_order_template_items_product_id` (`product_id`),
  CONSTRAINT `fk_order_template_items_template` FOREIGN KEY (`template_id`) REFERENCES `order_templates` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION,
  CONSTRAINT `fk_order_template_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE NO ACTION
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Record Phase 15 migration in phinxlog (idempotent)
INSERT IGNORE INTO `phinxlog` (`version`, `migration_name`, `start_time`, `end_time`, `breakpoint`)
VALUES (20261128000400, 'CreateOrderTemplatesTables', NOW(), NOW(), 0);
