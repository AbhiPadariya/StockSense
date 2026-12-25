<?php
// setup_db.php - StockSense Database Setup & Seeder Script

$host = '127.0.0.1';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

try {
    $pdo = new PDO("mysql:host=$host;charset=$charset", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true
    ]);

    echo "Connected to MySQL server.\n";

    // 1. Create database if not exists
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `stocksense_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `stocksense_db`");
    echo "Using database stocksense_db.\n";

    // 2. Read and execute database.sql
    $sql = file_get_contents(__DIR__ . '/database.sql');
    $pdo->exec($sql);
    echo "Base tables created or confirmed.\n";

    // 3. Ensure any existing tables have new columns safely
    $alterStatements = [
        "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `is_demo` TINYINT(1) DEFAULT 0",
        "ALTER TABLE `businesses` ADD COLUMN IF NOT EXISTS `address` TEXT DEFAULT NULL",
        "ALTER TABLE `businesses` ADD COLUMN IF NOT EXISTS `gstin` VARCHAR(50) DEFAULT NULL",
        "ALTER TABLE `businesses` ADD COLUMN IF NOT EXISTS `invoice_note` TEXT DEFAULT NULL",
        "ALTER TABLE `businesses` ADD COLUMN IF NOT EXISTS `currency_symbol` VARCHAR(10) DEFAULT '₹'",
        "ALTER TABLE `suppliers` ADD COLUMN IF NOT EXISTS `gstin` VARCHAR(50) DEFAULT NULL AFTER `company`",
        "ALTER TABLE `products` MODIFY COLUMN `stock_quantity` DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        "ALTER TABLE `products` MODIFY COLUMN `min_stock` DECIMAL(12,2) NOT NULL DEFAULT 5.00",
        "ALTER TABLE `products` MODIFY COLUMN `unit` VARCHAR(20) DEFAULT 'Piece'",
        "ALTER TABLE `purchases` ADD COLUMN IF NOT EXISTS `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `purchase_date`",
        "ALTER TABLE `purchases` ADD COLUMN IF NOT EXISTS `additional_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `subtotal`",
        "ALTER TABLE `purchases` ADD COLUMN IF NOT EXISTS `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `additional_cost`",
        "ALTER TABLE `purchases` ADD COLUMN IF NOT EXISTS `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        "ALTER TABLE `purchases` ADD COLUMN IF NOT EXISTS `due_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        "ALTER TABLE `purchases` ADD COLUMN IF NOT EXISTS `due_date` DATE DEFAULT NULL",
        "ALTER TABLE `sales` ADD COLUMN IF NOT EXISTS `discount_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00",
        "ALTER TABLE `sales` ADD COLUMN IF NOT EXISTS `tax_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00",
        "ALTER TABLE `sale_items` ADD COLUMN IF NOT EXISTS `product_name` VARCHAR(150) DEFAULT NULL",
        "ALTER TABLE `sale_items` ADD COLUMN IF NOT EXISTS `unit` VARCHAR(20) DEFAULT 'Piece'",
        "ALTER TABLE `sale_items` MODIFY COLUMN `quantity` DECIMAL(12,2) NOT NULL",
        "ALTER TABLE `purchase_items` ADD COLUMN IF NOT EXISTS `product_name` VARCHAR(150) DEFAULT NULL",
        "ALTER TABLE `purchase_items` ADD COLUMN IF NOT EXISTS `unit` VARCHAR(20) DEFAULT 'Piece'",
        "ALTER TABLE `purchase_items` ADD COLUMN IF NOT EXISTS `allocated_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `subtotal`",
        "ALTER TABLE `purchase_items` ADD COLUMN IF NOT EXISTS `landed_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `allocated_cost`",
        "ALTER TABLE `purchase_items` ADD COLUMN IF NOT EXISTS `selling_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `landed_cost`",
        "ALTER TABLE `purchase_items` MODIFY COLUMN `quantity` DECIMAL(12,2) NOT NULL",
        "ALTER TABLE `stock_movements` MODIFY COLUMN `quantity` DECIMAL(12,2) NOT NULL",
        "ALTER TABLE `stock_movements` MODIFY COLUMN `previous_stock` DECIMAL(12,2) NOT NULL",
        "ALTER TABLE `stock_movements` MODIFY COLUMN `new_stock` DECIMAL(12,2) NOT NULL"
    ];

    foreach ($alterStatements as $stmt) {
        try {
            $pdo->exec($stmt);
        } catch (Exception $e) {
            // column or alter might already be applied or MariaDB syntax difference
            echo "Notice on alter: " . $e->getMessage() . "\n";
        }
    }

    echo "Database schema synchronized successfully!\n";

} catch (PDOException $e) {
    die("Database setup failed: " . $e->getMessage() . "\n");
}
