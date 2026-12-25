-- Migration: Integrate Supplier Details & GSTIN into Suppliers and Product Add Workflow
-- Ensures database schema is fully aligned for suppliers, purchases, and purchase cost landing allocation

ALTER TABLE `suppliers` 
  ADD COLUMN IF NOT EXISTS `gstin` VARCHAR(50) DEFAULT NULL AFTER `company`;

ALTER TABLE `purchases`
  ADD COLUMN IF NOT EXISTS `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `purchase_date`,
  ADD COLUMN IF NOT EXISTS `additional_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `subtotal`,
  ADD COLUMN IF NOT EXISTS `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `additional_cost`;

ALTER TABLE `purchase_items` 
  ADD COLUMN IF NOT EXISTS `product_name` VARCHAR(150) DEFAULT NULL AFTER `product_id`,
  ADD COLUMN IF NOT EXISTS `unit` VARCHAR(20) DEFAULT 'Piece' AFTER `product_name`,
  ADD COLUMN IF NOT EXISTS `allocated_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `subtotal`,
  ADD COLUMN IF NOT EXISTS `landed_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `allocated_cost`,
  ADD COLUMN IF NOT EXISTS `selling_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `landed_cost`;
