-- ============================================================
-- StockSense Database Migration: Suppliers & Purchases Upgrade
-- ============================================================
-- Apply this migration to existing StockSense databases to support
-- itemized purchase history with historical product names and units.
-- Run in phpMyAdmin (SQL tab) or via MySQL CLI.

USE `stocksense_db`;

-- 1. Ensure purchase_items stores historical product description and unit
ALTER TABLE `purchase_items` 
  ADD COLUMN IF NOT EXISTS `product_name` VARCHAR(150) NULL AFTER `product_id`,
  ADD COLUMN IF NOT EXISTS `unit` VARCHAR(20) DEFAULT 'Piece' AFTER `product_name`;

-- 2. Backfill existing purchase_items records that have NULL product_name or unit
UPDATE `purchase_items` pi
JOIN `products` p ON pi.product_id = p.id
SET 
  pi.product_name = COALESCE(pi.product_name, p.name),
  pi.unit = COALESCE(pi.unit, p.unit, 'Piece')
WHERE pi.product_name IS NULL OR pi.unit IS NULL;

-- Migration complete! All existing purchase history and future orders
-- will now preserve accurate itemized product names and units.

