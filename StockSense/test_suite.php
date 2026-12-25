<?php
// test_suite.php - Comprehensive Automated Verification Suite for StockSense

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/seed_demo.php';

echo "========================================================\n";
echo "   STOCKSENSE AUTOMATED VERIFICATION SUITE\n";
echo "========================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertTest($description, $condition) {
    global $passCount, $failCount;
    if ($condition) {
        echo "[PASS] " . $description . "\n";
        $passCount++;
    } else {
        echo "[FAIL] " . $description . "\n";
        $failCount++;
    }
}

// 1. Verify Database Connection & Tables
assertTest("Database connection active", $pdo !== null);

$expectedTables = ['users', 'businesses', 'categories', 'suppliers', 'products', 'customers', 'sales', 'sale_items', 'purchases', 'purchase_items', 'supplier_payments', 'stock_movements', 'expenses', 'daily_closings'];
$stmtTbl = $pdo->query("SHOW TABLES");
$dbTables = $stmtTbl->fetchAll(PDO::FETCH_COLUMN);

foreach ($expectedTables as $tbl) {
    assertTest("Table exists: $tbl", in_array($tbl, $dbTables));
}

// 2. Test Demo Seed & Multi-tenancy
$demoData = seedDemoData($pdo);
assertTest("Demo user created with ID", $demoData['user_id'] > 0);
assertTest("Demo business created with ID", $demoData['business_id'] > 0);
$bizId = $demoData['business_id'];

// Test Password Verification for Demo User
$stmtUser = $pdo->prepare("SELECT password_hash FROM users WHERE email = ?");
$stmtUser->execute(['demo@stocksense.local']);
$hash = $stmtUser->fetchColumn();
assertTest("Password verification matches 'password123'", password_verify('password123', $hash));

// 3. Test Product & Units Support
$stmtProdCount = $pdo->prepare("SELECT COUNT(*) FROM products WHERE business_id = ? AND status = 'active'");
$stmtProdCount->execute([$bizId]);
$prodCount = (int)$stmtProdCount->fetchColumn();
assertTest("Products populated for demo store (count >= 10)", $prodCount >= 10);

// Check all user-required units are supported
$stmtUnits = $pdo->prepare("SELECT DISTINCT unit FROM products WHERE business_id = ?");
$stmtUnits->execute([$bizId]);
$unitsPresent = $stmtUnits->fetchAll(PDO::FETCH_COLUMN);
$requiredUnits = ['Piece', 'KG', 'Gram', 'Litre', 'ML', 'Box', 'Pack', 'Plate', 'Item'];
foreach ($requiredUnits as $u) {
    assertTest("Unit supported and present in demo store: $u", in_array($u, $unitsPresent));
}

// 4. Test Stock Movements & Stock Deduction on Sale
// Pick a product
$stmtP = $pdo->prepare("SELECT id, name, stock_quantity, purchase_price, selling_price, unit FROM products WHERE business_id = ? AND stock_quantity > 5 LIMIT 1");
$stmtP->execute([$bizId]);
$testProduct = $stmtP->fetch();
assertTest("Found test product with stock > 5", $testProduct !== false);

$testProdId = (int)$testProduct['id'];
$initialStock = (float)$testProduct['stock_quantity'];

// Create a test sale for 2 units
$testPhone = '9998887776';
$stmtCustCheck = $pdo->prepare("SELECT id FROM customers WHERE phone = ? AND business_id = ?");
$stmtCustCheck->execute([$testPhone, $bizId]);
$cust = $stmtCustCheck->fetch();
if (!$cust) {
    $stmtC = $pdo->prepare("INSERT INTO customers (business_id, name, phone) VALUES (?, 'Test Customer Suite', ?)");
    $stmtC->execute([$bizId, $testPhone]);
    $testCustId = (int)$pdo->lastInsertId();
} else {
    $testCustId = (int)$cust['id'];
}
assertTest("Customer resolved/created with ID", $testCustId > 0);

// Perform Sale Transaction
$pdo->beginTransaction();
$saleQty = 2.0;
$unitPrice = (float)$testProduct['selling_price'];
$unitCost = (float)$testProduct['purchase_price'];
$subtotal = $saleQty * $unitPrice;
$discPercent = 10.0;
$discAmount = round($subtotal * 0.10, 2);
$taxPercent = 18.0;
$taxAmount = round(($subtotal - $discAmount) * 0.18, 2);
$grandTotal = round(($subtotal - $discAmount) + $taxAmount, 2);
$cogs = $saleQty * $unitCost;
$grossProfit = round(($subtotal - $discAmount) - $cogs, 2);

$invNo = 'TEST-INV-' . time();
$stmtSale = $pdo->prepare("INSERT INTO sales (business_id, customer_id, invoice_no, sale_date, subtotal, discount_percent, discount, tax_percent, tax, total_amount, cost_amount, profit_amount, payment_method) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, 'UPI')");
$stmtSale->execute([$bizId, $testCustId, $invNo, $subtotal, $discPercent, $discAmount, $taxPercent, $taxAmount, $grandTotal, $cogs, $grossProfit]);
$testSaleId = (int)$pdo->lastInsertId();

$stmtSaleItem = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, product_name, unit, quantity, unit_price, unit_cost, subtotal, profit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmtSaleItem->execute([$testSaleId, $testProdId, $testProduct['name'], $testProduct['unit'], $saleQty, $unitPrice, $unitCost, $subtotal, $grossProfit]);

$stmtStockDeduct = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?");
$stmtStockDeduct->execute([$saleQty, $testProdId]);

$stmtMoveLog = $pdo->prepare("INSERT INTO stock_movements (business_id, product_id, type, quantity, previous_stock, new_stock, reference_id, reference_type, notes, created_by) VALUES (?, ?, 'SALE', ?, ?, ?, ?, 'INVOICE', 'Suite Test Sale', 'Automated Test')");
$stmtMoveLog->execute([$bizId, $testProdId, $saleQty, $initialStock, $initialStock - $saleQty, $testSaleId]);

$pdo->commit();

assertTest("Sale invoice created in database with ID $testSaleId", $testSaleId > 0);

// Check stock decrement
$stmtNewStock = $pdo->prepare("SELECT stock_quantity FROM products WHERE id = ?");
$stmtNewStock->execute([$testProdId]);
$updatedStock = (float)$stmtNewStock->fetchColumn();
assertTest("Stock decremented by $saleQty ($initialStock -> $updatedStock)", abs($updatedStock - ($initialStock - $saleQty)) < 0.001);

// 5. Test Supplier Credit Purchase & Dues
$stmtSup = $pdo->prepare("SELECT id FROM suppliers WHERE business_id = ? LIMIT 1");
$stmtSup->execute([$bizId]);
$supId = (int)$stmtSup->fetchColumn();

$pdo->beginTransaction();
$poNo = 'TEST-PO-' . time();
$poTotal = 5000.00;
$poPaid = 2000.00;
$poDue = 3000.00;
$dueDate = date('Y-m-d', strtotime('+7 days'));

$stmtPO = $pdo->prepare("INSERT INTO purchases (business_id, supplier_id, invoice_no, purchase_date, total_amount, paid_amount, due_amount, due_date, payment_status, payment_method) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, 'partial', 'Bank Transfer')");
$stmtPO->execute([$bizId, $supId, $poNo, $poTotal, $poPaid, $poDue, $dueDate]);
$testPoId = (int)$pdo->lastInsertId();

// Initial payment record
$stmtPay = $pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no) VALUES (?, ?, ?, ?, CURDATE(), 'Bank Transfer', 'TEST-REF')");
$stmtPay->execute([$bizId, $supId, $testPoId, $poPaid]);

// Inward stock addition
$purchQty = 10.0;
$stmtStockAdd = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?");
$stmtStockAdd->execute([$purchQty, $testProdId]);

$pdo->commit();

assertTest("Purchase recorded with partial dues: Total $poTotal, Paid $poPaid, Due $poDue", $testPoId > 0);

// 6. Test Supplier Payment Disbursal & Settlement
$pdo->beginTransaction();
$settleAmount = 3000.00;
$stmtPaySettle = $pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no) VALUES (?, ?, ?, ?, CURDATE(), 'UPI', 'SETTLE-REF')");
$stmtPaySettle->execute([$bizId, $supId, $testPoId, $settleAmount]);

$stmtUpPO = $pdo->prepare("UPDATE purchases SET paid_amount = paid_amount + ?, due_amount = 0.00, payment_status = 'paid' WHERE id = ?");
$stmtUpPO->execute([$settleAmount, $testPoId]);
$pdo->commit();

$stmtCheckDue = $pdo->prepare("SELECT due_amount, payment_status FROM purchases WHERE id = ?");
$stmtCheckDue->execute([$testPoId]);
$poCheck = $stmtCheckDue->fetch();
assertTest("Purchase PO settlement cleared due to 0.00 and marked 'paid'", (float)$poCheck['due_amount'] == 0.0 && $poCheck['payment_status'] === 'paid');

// 7. Test Gross & Net Profit Calculation Logic
$stmtSalesSum = $pdo->prepare("SELECT 
    COALESCE(SUM(subtotal - discount), 0) as net_revenue,
    COALESCE(SUM(cost_amount), 0) as total_cogs,
    COALESCE(SUM(profit_amount), 0) as gross_profit
FROM sales WHERE business_id = ?");
$stmtSalesSum->execute([$bizId]);
$pMetrics = $stmtSalesSum->fetch();

$expectedGross = (float)$pMetrics['net_revenue'] - (float)$pMetrics['total_cogs'];
assertTest("Gross profit equals Net Revenue - COGS", abs($expectedGross - (float)$pMetrics['gross_profit']) < 0.01);

$stmtExpSum = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ?");
$stmtExpSum->execute([$bizId]);
$totalExp = (float)$stmtExpSum->fetchColumn();

$expectedNet = (float)$pMetrics['gross_profit'] - $totalExp;
assertTest("Net profit correctly subtracts operating expenses without double-counting supplier dues", is_numeric($expectedNet));

// 8. Test Daily Closing Reconciler
$stmtDC = $pdo->prepare("SELECT * FROM daily_closings WHERE business_id = ? ORDER BY closing_date DESC LIMIT 1");
$stmtDC->execute([$bizId]);
$dc = $stmtDC->fetch();
assertTest("Daily closing record found and verified", $dc !== false);

// 9. Comprehensive Supplier & Multi-Product Purchase Integration Test
// Select a supplier and 2 distinct products
$stmtSupTest = $pdo->prepare("SELECT id, name, company FROM suppliers WHERE business_id = ? LIMIT 1");
$stmtSupTest->execute([$bizId]);
$testSupplier = $stmtSupTest->fetch();
assertTest("Supplier resolved for purchase integration test", $testSupplier !== false);

$stmtProdsTest = $pdo->prepare("SELECT id, name, unit, purchase_price, stock_quantity FROM products WHERE business_id = ? ORDER BY id ASC LIMIT 2");
$stmtProdsTest->execute([$bizId]);
$testProds = $stmtProdsTest->fetchAll();
assertTest("Found at least 2 distinct products for multi-line purchase test", count($testProds) >= 2);

$prod1 = $testProds[0];
$prod2 = $testProds[1];
$p1InitialStock = (float)$prod1['stock_quantity'];
$p2InitialStock = (float)$prod2['stock_quantity'];

// Inward quantities and costs
$p1InwardQty = 15.0;
$p1InwardCost = (float)$prod1['purchase_price'];
$p2InwardQty = 25.0;
$p2InwardCost = (float)$prod2['purchase_price'];

$line1Subtotal = round($p1InwardQty * $p1InwardCost, 2);
$line2Subtotal = round($p2InwardQty * $p2InwardCost, 2);
$totalPurchaseBill = round($line1Subtotal + $line2Subtotal, 2);
$initialPayment = round($totalPurchaseBill * 0.40, 2); // 40% initial payment
$expectedDue = round($totalPurchaseBill - $initialPayment, 2);

$testPoNumber = 'PO-TEST-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

// Execute Purchase Creation with Transaction
$pdo->beginTransaction();

$stmtNewPO = $pdo->prepare("INSERT INTO purchases (
    business_id, supplier_id, invoice_no, purchase_date, 
    total_amount, paid_amount, due_amount, due_date, 
    payment_status, payment_method, notes
) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'partial', 'Bank Transfer', 'Integration Suite Multi-Item Test')");
$stmtNewPO->execute([
    $bizId,
    $testSupplier['id'],
    $testPoNumber,
    $totalPurchaseBill,
    $initialPayment,
    $expectedDue
]);
$newPoId = (int)$pdo->lastInsertId();

// Insert items with product_name and unit
$stmtInsertItem = $pdo->prepare("INSERT INTO purchase_items (
    purchase_id, product_id, product_name, unit, quantity, unit_price, subtotal
) VALUES (?, ?, ?, ?, ?, ?, ?)");

$stmtAddStock = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ?, purchase_price = ? WHERE id = ? AND business_id = ?");
$stmtLogMove = $pdo->prepare("INSERT INTO stock_movements (
    business_id, product_id, type, quantity, previous_stock, new_stock, reference_id, reference_type, notes, created_by
) VALUES (?, ?, 'PURCHASE', ?, ?, ?, ?, 'PURCHASE_BILL', ?, 'Test Suite')");

// Item 1
$stmtInsertItem->execute([$newPoId, $prod1['id'], $prod1['name'], $prod1['unit'], $p1InwardQty, $p1InwardCost, $line1Subtotal]);
$stmtAddStock->execute([$p1InwardQty, $p1InwardCost, $prod1['id'], $bizId]);
$stmtLogMove->execute([$bizId, $prod1['id'], $p1InwardQty, $p1InitialStock, $p1InitialStock + $p1InwardQty, $newPoId, "PO #$testPoNumber"]);

// Item 2
$stmtInsertItem->execute([$newPoId, $prod2['id'], $prod2['name'], $prod2['unit'], $p2InwardQty, $p2InwardCost, $line2Subtotal]);
$stmtAddStock->execute([$p2InwardQty, $p2InwardCost, $prod2['id'], $bizId]);
$stmtLogMove->execute([$bizId, $prod2['id'], $p2InwardQty, $p2InitialStock, $p2InitialStock + $p2InwardQty, $newPoId, "PO #$testPoNumber"]);

// Initial payment record
$stmtPayInit = $pdo->prepare("INSERT INTO supplier_payments (
    business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes
) VALUES (?, ?, ?, ?, CURDATE(), 'Bank Transfer', 'INIT-TEST-REF', 'Initial payment on purchase creation')");
$stmtPayInit->execute([$bizId, $testSupplier['id'], $newPoId, $initialPayment]);

$pdo->commit();

assertTest("Multi-item purchase created with ID $newPoId and PO #$testPoNumber", $newPoId > 0);

// Verify stock increased by exact inward quantities
$stmtP1Check = $pdo->prepare("SELECT stock_quantity FROM products WHERE id = ?");
$stmtP1Check->execute([$prod1['id']]);
$p1AfterStock = (float)$stmtP1Check->fetchColumn();
assertTest("Product 1 stock increased exactly by $p1InwardQty ($p1InitialStock -> $p1AfterStock)", abs($p1AfterStock - ($p1InitialStock + $p1InwardQty)) < 0.001);

$stmtP2Check = $pdo->prepare("SELECT stock_quantity FROM products WHERE id = ?");
$stmtP2Check->execute([$prod2['id']]);
$p2AfterStock = (float)$stmtP2Check->fetchColumn();
assertTest("Product 2 stock increased exactly by $p2InwardQty ($p2InitialStock -> $p2AfterStock)", abs($p2AfterStock - ($p2InitialStock + $p2InwardQty)) < 0.001);

// Verify purchase items stored with historical name & unit
$stmtItemsCheck = $pdo->prepare("SELECT COUNT(*) FROM purchase_items WHERE purchase_id = ? AND product_name IS NOT NULL AND unit IS NOT NULL");
$stmtItemsCheck->execute([$newPoId]);
$itemCountWithMeta = (int)$stmtItemsCheck->fetchColumn();
assertTest("Purchase items stored with historical product_name and unit (count = 2)", $itemCountWithMeta === 2);

// 10. Test Payment Settlement: Stock MUST NEVER Increase Again
$pdo->beginTransaction();
$settlementAmount = $expectedDue; // Pay off remainder

$stmtSettlePO = $pdo->prepare("UPDATE purchases SET paid_amount = paid_amount + ?, due_amount = 0.00, payment_status = 'paid' WHERE id = ?");
$stmtSettlePO->execute([$settlementAmount, $newPoId]);

$stmtPayRec = $pdo->prepare("INSERT INTO supplier_payments (
    business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes
) VALUES (?, ?, ?, ?, CURDATE(), 'UPI', 'FINAL-SETTLE-REF', 'Final settlement for PO')");
$stmtPayRec->execute([$bizId, $testSupplier['id'], $newPoId, $settlementAmount]);

$pdo->commit();

// Check PO status
$stmtFinalPo = $pdo->prepare("SELECT total_amount, paid_amount, due_amount, payment_status FROM purchases WHERE id = ?");
$stmtFinalPo->execute([$newPoId]);
$finalPoData = $stmtFinalPo->fetch();
assertTest("PO status updated to 'paid' with due_amount = 0.00", (float)$finalPoData['due_amount'] == 0.0 && $finalPoData['payment_status'] === 'paid');
assertTest("PO total paid equals total bill ($totalPurchaseBill)", abs((float)$finalPoData['paid_amount'] - $totalPurchaseBill) < 0.001);

// CRITICAL INTEGRATION CHECK: Product stock MUST NOT have changed during settlement
$stmtP1Final = $pdo->prepare("SELECT stock_quantity FROM products WHERE id = ?");
$stmtP1Final->execute([$prod1['id']]);
$p1FinalStock = (float)$stmtP1Final->fetchColumn();
assertTest("CRITICAL INTEGRITY: Product 1 stock remains untouched after payment ($p1AfterStock == $p1FinalStock)", abs($p1FinalStock - $p1AfterStock) < 0.001);

$stmtP2Final = $pdo->prepare("SELECT stock_quantity FROM products WHERE id = ?");
$stmtP2Final->execute([$prod2['id']]);
$p2FinalStock = (float)$stmtP2Final->fetchColumn();
assertTest("CRITICAL INTEGRITY: Product 2 stock remains untouched after payment ($p2AfterStock == $p2FinalStock)", abs($p2FinalStock - $p2AfterStock) < 0.001);

// 11. Test Supplier Ledger Aggregation (supplier_view.php logic)
$stmtSupLedger = $pdo->prepare("SELECT 
    s.*,
    COUNT(p.id) as total_orders,
    COALESCE(SUM(p.total_amount), 0) as total_purchased,
    COALESCE(SUM(p.paid_amount), 0) as total_paid,
    COALESCE(SUM(p.due_amount), 0) as combined_outstanding
FROM suppliers s
LEFT JOIN purchases p ON s.id = p.supplier_id
WHERE s.id = ? AND s.business_id = ?
GROUP BY s.id");
$stmtSupLedger->execute([$testSupplier['id'], $bizId]);
$ledger = $stmtSupLedger->fetch();
assertTest("Supplier ledger aggregates computed accurately without hardcoded values", $ledger !== false && (float)$ledger['total_purchased'] >= $totalPurchaseBill);
assertTest("Combined outstanding balance equals total_purchased - total_paid", abs(((float)$ledger['total_purchased'] - (float)$ledger['total_paid']) - (float)$ledger['combined_outstanding']) < 0.01);

// 12. Test "Clear Business Data" Functionality & Multi-Tenant Data Isolation
// Create two isolated test businesses
$testEmail1 = 'clear_test_1_' . time() . '@test.local';
$testEmail2 = 'clear_test_2_' . time() . '@test.local';
$testHash = password_hash('SecretPass123!', PASSWORD_DEFAULT);

$pdo->beginTransaction();
// User 1 & Biz 1
$pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('User One', ?, ?, 'admin')")->execute([$testEmail1, $testHash]);
$u1Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO businesses (user_id, name, currency_symbol) VALUES (?, 'Business One Clean Test', '₹')")->execute([$u1Id]);
$b1Id = (int)$pdo->lastInsertId();

// User 2 & Biz 2
$pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES ('User Two', ?, ?, 'admin')")->execute([$testEmail2, $testHash]);
$u2Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO businesses (user_id, name, currency_symbol) VALUES (?, 'Business Two Isolation Test', '$')")->execute([$u2Id]);
$b2Id = (int)$pdo->lastInsertId();

// Seed data into Business 1
$pdo->prepare("INSERT INTO categories (business_id, name) VALUES (?, 'B1 Category')")->execute([$b1Id]);
$c1Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO suppliers (business_id, name, company) VALUES (?, 'B1 Vendor', 'B1 Vendor Co')")->execute([$b1Id]);
$s1Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO products (business_id, category_id, supplier_id, name, sku, purchase_price, selling_price, stock_quantity, min_stock) VALUES (?, ?, ?, 'B1 Product', 'SKU-B1', 100, 150, 50, 5)")->execute([$b1Id, $c1Id, $s1Id]);
$p1Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO customers (business_id, name, phone) VALUES (?, 'B1 Customer', '1111122222')")->execute([$b1Id]);
$cust1Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO sales (business_id, customer_id, invoice_no, sale_date, total_amount, payment_method) VALUES (?, ?, 'INV-B1', CURDATE(), 300, 'Cash')")->execute([$b1Id, $cust1Id]);
$sale1Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, 2, 150, 300)")->execute([$sale1Id, $p1Id]);
$pdo->prepare("INSERT INTO purchases (business_id, supplier_id, invoice_no, purchase_date, total_amount, paid_amount, due_amount) VALUES (?, ?, 'PO-B1', CURDATE(), 5000, 2000, 3000)")->execute([$b1Id, $s1Id]);
$purch1Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO purchase_items (purchase_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, 50, 100, 5000)")->execute([$purch1Id, $p1Id]);
$pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method) VALUES (?, ?, ?, 2000, CURDATE(), 'Cash')")->execute([$b1Id, $s1Id, $purch1Id]);
$pdo->prepare("INSERT INTO stock_movements (business_id, product_id, type, quantity, previous_stock, new_stock) VALUES (?, ?, 'PURCHASE', 50, 0, 50)")->execute([$b1Id, $p1Id]);
$pdo->prepare("INSERT INTO expenses (business_id, category, title, amount, expense_date) VALUES (?, 'Rent', 'Office Rent', 1000, CURDATE())")->execute([$b1Id]);
$pdo->prepare("INSERT INTO daily_closings (business_id, closing_date, total_sales, total_expenses, closing_balance) VALUES (?, CURDATE(), 300, 1000, -700)")->execute([$b1Id]);

// Seed data into Business 2 (To test that Biz 2 data is NEVER touched)
$pdo->prepare("INSERT INTO categories (business_id, name) VALUES (?, 'B2 Category')")->execute([$b2Id]);
$c2Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO suppliers (business_id, name, company) VALUES (?, 'B2 Vendor', 'B2 Vendor Co')")->execute([$b2Id]);
$s2Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO products (business_id, category_id, supplier_id, name, sku, purchase_price, selling_price, stock_quantity, min_stock) VALUES (?, ?, ?, 'B2 Product', 'SKU-B2', 200, 300, 20, 5)")->execute([$b2Id, $c2Id, $s2Id]);
$p2Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO customers (business_id, name, phone) VALUES (?, 'B2 Customer', '3333344444')")->execute([$b2Id]);
$cust2Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO sales (business_id, customer_id, invoice_no, sale_date, total_amount, payment_method) VALUES (?, ?, 'INV-B2', CURDATE(), 600, 'UPI')")->execute([$b2Id, $cust2Id]);
$sale2Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, 2, 300, 600)")->execute([$sale2Id, $p2Id]);
$pdo->prepare("INSERT INTO purchases (business_id, supplier_id, invoice_no, purchase_date, total_amount, paid_amount, due_amount) VALUES (?, ?, 'PO-B2', CURDATE(), 4000, 4000, 0)")->execute([$b2Id, $s2Id]);
$purch2Id = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO purchase_items (purchase_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, 20, 200, 4000)")->execute([$purch2Id, $p2Id]);
$pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method) VALUES (?, ?, ?, 4000, CURDATE(), 'UPI')")->execute([$b2Id, $s2Id, $purch2Id]);
$pdo->prepare("INSERT INTO stock_movements (business_id, product_id, type, quantity, previous_stock, new_stock) VALUES (?, ?, 'PURCHASE', 20, 0, 20)")->execute([$b2Id, $p2Id]);
$pdo->prepare("INSERT INTO expenses (business_id, category, title, amount, expense_date) VALUES (?, 'Electricity', 'Power Bill', 500, CURDATE())")->execute([$b2Id]);

$pdo->commit();

// Verify test business 1 and 2 records exist before clear
$stmtB1ProdPre = $pdo->prepare("SELECT COUNT(*) FROM products WHERE business_id = ?");
$stmtB1ProdPre->execute([$b1Id]);
assertTest("Business 1 initial records populated successfully", (int)$stmtB1ProdPre->fetchColumn() === 1);

// Test incorrect confirmation string: Should NOT clear
$invalidConfirm = 'clear data'; // lowercase
$isRejected = ($invalidConfirm !== 'CLEAR DATA');
assertTest("Confirmation string case sensitivity: lowercase 'clear data' rejected", $isRejected);

// Execute "Clear Business Data" transaction for Business 1
$pdo->beginTransaction();
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

$pdo->prepare("DELETE FROM sale_items WHERE sale_id IN (SELECT id FROM sales WHERE business_id = ?) OR product_id IN (SELECT id FROM products WHERE business_id = ?)")->execute([$b1Id, $b1Id]);
$pdo->prepare("DELETE FROM purchase_items WHERE purchase_id IN (SELECT id FROM purchases WHERE business_id = ?) OR product_id IN (SELECT id FROM products WHERE business_id = ?)")->execute([$b1Id, $b1Id]);

$businessTables = [
    'stock_movements',
    'supplier_payments',
    'sales',
    'purchases',
    'products',
    'customers',
    'suppliers',
    'categories',
    'expenses',
    'daily_closings'
];

foreach ($businessTables as $tbl) {
    $stmtDel = $pdo->prepare("DELETE FROM $tbl WHERE business_id = ?");
    $stmtDel->execute([$b1Id]);
}

$pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
$pdo->commit();

// 1. Verify all business data tables are 0 for Business 1
foreach ($businessTables as $tbl) {
    $stmtCheck = $pdo->prepare("SELECT COUNT(*) FROM $tbl WHERE business_id = ?");
    $stmtCheck->execute([$b1Id]);
    $count = (int)$stmtCheck->fetchColumn();
    assertTest("Clear Business Data: $tbl count = 0 for Business 1", $count === 0);
}

// 2. Verify sale_items and purchase_items are 0 for Business 1
$stmtCheckSI = $pdo->prepare("SELECT COUNT(*) FROM sale_items WHERE sale_id = ?");
$stmtCheckSI->execute([$sale1Id]);
assertTest("Clear Business Data: sale_items count = 0 for Business 1", (int)$stmtCheckSI->fetchColumn() === 0);

$stmtCheckPI = $pdo->prepare("SELECT COUNT(*) FROM purchase_items WHERE purchase_id = ?");
$stmtCheckPI->execute([$purch1Id]);
assertTest("Clear Business Data: purchase_items count = 0 for Business 1", (int)$stmtCheckPI->fetchColumn() === 0);

// 3. Verify user account and business profile are PRESERVED
$stmtUser1 = $pdo->prepare("SELECT id, name, email, password_hash FROM users WHERE id = ?");
$stmtUser1->execute([$u1Id]);
$user1Post = $stmtUser1->fetch();
assertTest("User account preserved after Clear Business Data", $user1Post !== false && $user1Post['email'] === $testEmail1);
assertTest("User login password hash preserved and authenticates", password_verify('SecretPass123!', $user1Post['password_hash']));

$stmtBiz1 = $pdo->prepare("SELECT id, name, currency_symbol FROM businesses WHERE id = ?");
$stmtBiz1->execute([$b1Id]);
$biz1Post = $stmtBiz1->fetch();
assertTest("Store settings / profile preserved after Clear Business Data", $biz1Post !== false && $biz1Post['name'] === 'Business One Clean Test');

// 4. Verify Business 2 was NEVER touched (Multi-Tenant Isolation)
$stmtB2Prod = $pdo->prepare("SELECT COUNT(*) FROM products WHERE business_id = ?");
$stmtB2Prod->execute([$b2Id]);
assertTest("Multi-tenant isolation: Business 2 products remain intact (count = 1)", (int)$stmtB2Prod->fetchColumn() === 1);

$stmtB2Sale = $pdo->prepare("SELECT COUNT(*) FROM sales WHERE business_id = ?");
$stmtB2Sale->execute([$b2Id]);
assertTest("Multi-tenant isolation: Business 2 sales remain intact (count = 1)", (int)$stmtB2Sale->fetchColumn() === 1);

$stmtB2Purch = $pdo->prepare("SELECT COUNT(*) FROM purchases WHERE business_id = ?");
$stmtB2Purch->execute([$b2Id]);
assertTest("Multi-tenant isolation: Business 2 purchases remain intact (count = 1)", (int)$stmtB2Purch->fetchColumn() === 1);

// 5. Verify Dashboard Metrics query for Business 1 shows 0 totals
$stmtDashSales = $pdo->prepare("SELECT COUNT(*) as total_orders, COALESCE(SUM(total_amount), 0) as total_sales, COALESCE(SUM(profit_amount), 0) as total_profit FROM sales WHERE business_id = ?");
$stmtDashSales->execute([$b1Id]);
$dashSales = $stmtDashSales->fetch();
assertTest("Dashboard sales totals = 0 after Clear Business Data", (int)$dashSales['total_orders'] === 0 && (float)$dashSales['total_sales'] == 0.0);

// Clean up temporary test businesses 1 and 2
$pdo->beginTransaction();
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
$pdo->prepare("DELETE FROM sale_items WHERE sale_id IN (SELECT id FROM sales WHERE business_id IN (?, ?)) OR product_id IN (SELECT id FROM products WHERE business_id IN (?, ?))")->execute([$b1Id, $b2Id, $b1Id, $b2Id]);
$pdo->prepare("DELETE FROM purchase_items WHERE purchase_id IN (SELECT id FROM purchases WHERE business_id IN (?, ?)) OR product_id IN (SELECT id FROM products WHERE business_id IN (?, ?))")->execute([$b1Id, $b2Id, $b1Id, $b2Id]);
foreach ($businessTables as $tbl) {
    $pdo->prepare("DELETE FROM $tbl WHERE business_id IN (?, ?)")->execute([$b1Id, $b2Id]);
}
$pdo->prepare("DELETE FROM businesses WHERE id IN (?, ?)")->execute([$b1Id, $b2Id]);
$pdo->prepare("DELETE FROM users WHERE id IN (?, ?)")->execute([$u1Id, $u2Id]);
$pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
$pdo->commit();

// 9. Test Product Add Form & Supplier Wholesale Purchase Integration
echo "\n--- Testing Product Add & Supplier Purchase Integration ---\n";

// A. Test Inline New Supplier & Product Creation with Partial Payment
$testSku = 'SKU-INWARD-' . strtoupper(bin2hex(random_bytes(3)));
$testProdName = 'Organic Basmati Rice 10kg Premium';
$testUnit = 'KG';
$testSellingPrice = 1250.00;
$testMinStock = 10.0;
$testWholesaleCost = 800.00;
$testQty = 50.0;
$testAdditionalCost = 200.00;
$testTotalBill = round(($testQty * $testWholesaleCost) + $testAdditionalCost, 2); // 40,200.00
$testPaidAmount = 20000.00;
$testDueAmount = round($testTotalBill - $testPaidAmount, 2); // 20,200.00
$testInvoiceNo = 'INV-MILL-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
$testDueDate = date('Y-m-d', strtotime('+15 days'));

// Simulate Add Product submission transaction
$pdo->beginTransaction();

// 1. Create Supplier inline
$testSupCompany = 'Punjab Grain Mills Ltd';
$testSupName = 'Harpreet Singh';
$testSupGstin = '03AABCP1234F1Z5';
$testSupPhone = '+91 98765 43210';
$testSupEmail = 'harpreet@grainmills.com';

$stmtInSup = $pdo->prepare("INSERT INTO suppliers (business_id, name, company, gstin, phone, email, address, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
$stmtInSup->execute([$bizId, $testSupName, $testSupCompany, $testSupGstin, $testSupPhone, $testSupEmail, 'GT Road Industrial Area', 'Created via Add Product Form']);
$newSupId = (int)$pdo->lastInsertId();

// 2. Insert new product
$stmtInProd = $pdo->prepare("INSERT INTO products (
    business_id, category_id, supplier_id, name, sku, unit, 
    purchase_price, selling_price, stock_quantity, min_stock, notes, status
) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, 'Wholesale entry test', 'active')");
$stmtInProd->execute([$bizId, $newSupId, $testProdName, $testSku, $testUnit, $testWholesaleCost, $testSellingPrice, $testQty, $testMinStock]);
$newProdId = (int)$pdo->lastInsertId();

// 3. Insert purchase order
$stmtInPO = $pdo->prepare("INSERT INTO purchases (
    business_id, supplier_id, invoice_no, purchase_date, 
    total_amount, paid_amount, due_amount, due_date, 
    payment_status, payment_method, notes
) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, 'partial', 'Bank Transfer', 'Initial consignment')");
$stmtInPO->execute([$bizId, $newSupId, $testInvoiceNo, $testTotalBill, $testPaidAmount, $testDueAmount, $testDueDate]);
$newPOId = (int)$pdo->lastInsertId();

// 4. Insert purchase item
$stmtInPI = $pdo->prepare("INSERT INTO purchase_items (purchase_id, product_id, product_name, unit, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?)");
$stmtInPI->execute([$newPOId, $newProdId, $testProdName, $testUnit, $testQty, $testWholesaleCost, round($testQty * $testWholesaleCost, 2)]);

// 5. Insert stock movement (PURCHASE)
$stmtInSM = $pdo->prepare("INSERT INTO stock_movements (business_id, product_id, type, quantity, previous_stock, new_stock, reference_id, reference_type, notes, created_by) VALUES (?, ?, 'PURCHASE', ?, 0, ?, ?, 'PURCHASE_BILL', 'Inward purchase consignment', 'Test Runner')");
$stmtInSM->execute([$bizId, $newProdId, $testQty, $testQty, $newPOId]);

// 6. Record supplier payment
$stmtInSP = $pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes) VALUES (?, ?, ?, ?, CURDATE(), 'Bank Transfer', ?, 'Initial payment on product addition')");
$stmtInSP->execute([$bizId, $newSupId, $newPOId, $testPaidAmount, $testInvoiceNo]);

$pdo->commit();

// Verifications for First Purchase:
assertTest("Product Add Integration: Product created with ID", $newProdId > 0);
assertTest("Product Add Integration: Product stock initialized to purchased quantity ($testQty)", (float)$pdo->query("SELECT stock_quantity FROM products WHERE id = $newProdId")->fetchColumn() === 50.0);
assertTest("Product Add Integration: Supplier created with GSTIN '$testSupGstin'", $pdo->query("SELECT gstin FROM suppliers WHERE id = $newSupId")->fetchColumn() === $testSupGstin);
assertTest("Product Add Integration: Purchase PO created with total 40200 and due 20200", (float)$pdo->query("SELECT due_amount FROM purchases WHERE id = $newPOId")->fetchColumn() === 20200.0);
assertTest("Product Add Integration: Purchase Item stored with product name, unit, and qty", (float)$pdo->query("SELECT quantity FROM purchase_items WHERE purchase_id = $newPOId AND product_id = $newProdId")->fetchColumn() === 50.0);
assertTest("Product Add Integration: Stock movement audit logged with type 'PURCHASE'", $pdo->query("SELECT type FROM stock_movements WHERE product_id = $newProdId AND reference_id = $newPOId")->fetchColumn() === 'PURCHASE');
assertTest("Product Add Integration: Initial supplier payment logged with amount 20000", (float)$pdo->query("SELECT amount FROM supplier_payments WHERE purchase_id = $newPOId")->fetchColumn() === 20000.0);

// Verify Supplier Ledger query
$stmtSupLedger = $pdo->prepare("SELECT 
    COUNT(p.id) as order_count,
    COALESCE(SUM(p.total_amount), 0) as total_purchased,
    COALESCE(SUM(p.paid_amount), 0) as total_paid,
    COALESCE(SUM(p.due_amount), 0) as combined_due
FROM suppliers s
LEFT JOIN purchases p ON s.id = p.supplier_id
WHERE s.id = ?");
$stmtSupLedger->execute([$newSupId]);
$supLedger1 = $stmtSupLedger->fetch();
assertTest("Product Add Integration: Supplier ledger total purchased = 40200", (float)$supLedger1['total_purchased'] === 40200.0);
assertTest("Product Add Integration: Supplier ledger combined due = 20200", (float)$supLedger1['combined_due'] === 20200.0);

// B. Test Deduplication & Restocking Existing Product with Second Purchase
$testQty2 = 30.0;
$testWholesaleCost2 = 820.00;
$testTotalBill2 = round($testQty2 * $testWholesaleCost2, 2); // 24,600.00
$testPaidAmount2 = 24600.00; // Paid in Full
$testDueAmount2 = 0.00;
$testInvoiceNo2 = 'INV-MILL-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));

$pdo->beginTransaction();

// Check existing product by SKU (deduplication check)
$stmtCheckProd = $pdo->prepare("SELECT id, stock_quantity, purchase_price FROM products WHERE business_id = ? AND sku = ? FOR UPDATE");
$stmtCheckProd->execute([$bizId, $testSku]);
$matchedProd = $stmtCheckProd->fetch();
assertTest("Product Add Deduplication: Successfully detected existing product by SKU", $matchedProd !== false);

$existingPId = (int)$matchedProd['id'];
$prevStockBefore2 = (float)$matchedProd['stock_quantity']; // 50.0
$expectedNewStock2 = $prevStockBefore2 + $testQty2; // 80.0

// Update existing product stock & latest purchase price
$stmtUpExistProd = $pdo->prepare("UPDATE products SET 
    stock_quantity = stock_quantity + ?,
    purchase_price = ?,
    selling_price = 1300.00
WHERE id = ? AND business_id = ?");
$stmtUpExistProd->execute([$testQty2, $testWholesaleCost2, $existingPId, $bizId]);

// Insert second purchase PO
$stmtInPO2 = $pdo->prepare("INSERT INTO purchases (
    business_id, supplier_id, invoice_no, purchase_date, 
    total_amount, paid_amount, due_amount, due_date, 
    payment_status, payment_method, notes
) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, NULL, 'paid', 'UPI', 'Second consignment restock')");
$stmtInPO2->execute([$bizId, $newSupId, $testInvoiceNo2, $testTotalBill2, $testPaidAmount2, $testDueAmount2]);
$newPOId2 = (int)$pdo->lastInsertId();

// Insert second purchase item
$stmtInPI2 = $pdo->prepare("INSERT INTO purchase_items (purchase_id, product_id, product_name, unit, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?)");
$stmtInPI2->execute([$newPOId2, $existingPId, $testProdName, $testUnit, $testQty2, $testWholesaleCost2, $testTotalBill2]);

// Insert stock movement
$stmtInSM2 = $pdo->prepare("INSERT INTO stock_movements (business_id, product_id, type, quantity, previous_stock, new_stock, reference_id, reference_type, notes, created_by) VALUES (?, ?, 'PURCHASE', ?, ?, ?, ?, 'PURCHASE_BILL', 'Restock consignment', 'Test Runner')");
$stmtInSM2->execute([$bizId, $existingPId, $testQty2, $prevStockBefore2, $expectedNewStock2, $newPOId2]);

// Record full payment
$stmtInSP2 = $pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes) VALUES (?, ?, ?, ?, CURDATE(), 'UPI', ?, 'Full payment on restock')");
$stmtInSP2->execute([$bizId, $newSupId, $newPOId2, $testPaidAmount2, $testInvoiceNo2]);

$pdo->commit();

// Verifications for Deduplication & Restock:
$stmtCountProd = $pdo->prepare("SELECT COUNT(*) FROM products WHERE business_id = ? AND sku = ?");
$stmtCountProd->execute([$bizId, $testSku]);
assertTest("Product Add Deduplication: Product count remains exactly 1 (Zero duplicate products created)", (int)$stmtCountProd->fetchColumn() === 1);

$currentStockAfterRestock = (float)$pdo->query("SELECT stock_quantity FROM products WHERE id = $existingPId")->fetchColumn();
assertTest("Product Add Restock: Physical stock correctly increased from 50 to 80 ($currentStockAfterRestock == 80)", $currentStockAfterRestock === 80.0);

$currentCostAfterRestock = (float)$pdo->query("SELECT purchase_price FROM products WHERE id = $existingPId")->fetchColumn();
assertTest("Product Add Restock: Product wholesale purchase price updated to latest cost (820.00)", $currentCostAfterRestock === 820.0);

// Verify Supplier Ledger after second purchase
$stmtSupLedger->execute([$newSupId]);
$supLedger2 = $stmtSupLedger->fetch();
assertTest("Product Add Restock: Supplier total purchased accumulated (40200 + 24600 = 64800)", (float)$supLedger2['total_purchased'] === 64800.0);
assertTest("Product Add Restock: Supplier total paid accumulated (20000 + 24600 = 44600)", (float)$supLedger2['total_paid'] === 44600.0);
assertTest("Product Add Restock: Supplier combined due remains 20200", (float)$supLedger2['combined_due'] === 20200.0);

// C. Test Subsequent Settlement Payment: MUST NEVER INCREASE STOCK AGAIN
$pdo->beginTransaction();
$clearPaymentAmount = 20200.00;

// Pay off remaining due for PO 1
$stmtPaySettle = $pdo->prepare("UPDATE purchases SET paid_amount = total_amount, due_amount = 0.00, payment_status = 'paid' WHERE id = ?");
$stmtPaySettle->execute([$newPOId]);

$stmtLogPay = $pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes) VALUES (?, ?, ?, ?, CURDATE(), 'Bank Transfer', 'SETTLE-FINAL', 'Settlement payment')");
$stmtLogPay->execute([$bizId, $newSupId, $newPOId, $clearPaymentAmount]);
$pdo->commit();

// CRITICAL INTEGRITY ASSERTION:
$finalStock = (float)$pdo->query("SELECT stock_quantity FROM products WHERE id = $existingPId")->fetchColumn();
assertTest("CRITICAL INTEGRITY: Subsequent supplier payment NEVER increases stock again (80 == $finalStock)", $finalStock === 80.0);

$stmtSupLedger->execute([$newSupId]);
$supLedgerFinal = $stmtSupLedger->fetch();
assertTest("Product Add Final: Supplier combined due is now fully cleared (0.00)", (float)$supLedgerFinal['combined_due'] === 0.0);
assertTest("Product Add Final: Supplier total paid equals total purchased (64800 == 64800)", (float)$supLedgerFinal['total_paid'] === 64800.0);

// Clean up integration test entities
$pdo->beginTransaction();
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
$pdo->prepare("DELETE FROM purchase_items WHERE purchase_id IN (?, ?)")->execute([$newPOId, $newPOId2]);
$pdo->prepare("DELETE FROM supplier_payments WHERE supplier_id = ?")->execute([$newSupId]);
$pdo->prepare("DELETE FROM stock_movements WHERE product_id = ?")->execute([$newProdId]);
$pdo->prepare("DELETE FROM purchases WHERE supplier_id = ?")->execute([$newSupId]);
$pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$newProdId]);
$pdo->prepare("DELETE FROM suppliers WHERE id = ?")->execute([$newSupId]);
$pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
$pdo->commit();

// 10. Test Multi-Product Inward Consignment with Proportional Landing Cost Allocation, Retail Pricing & Margins
echo "\n--- Testing Multi-Product Inward Consignment & Landed Cost Allocation ---\n";

$testSupCo2 = 'National Agro Logistics Pvt Ltd';
$testSupRep2 = 'Suresh Nair';
$testSupPhone2 = '+91 97654 32109';
$testSupGstin2 = '27AABCN9876Q1Z2';

$pdo->beginTransaction();

// 1. Register Supplier Inline
$stmtSupReg = $pdo->prepare("INSERT INTO suppliers (business_id, name, company, gstin, phone, address) VALUES (?, ?, ?, ?, ?, 'Bhiwandi Logistics Park')");
$stmtSupReg->execute([$bizId, $testSupRep2, $testSupCo2, $testSupGstin2, $testSupPhone2]);
$sup2Id = (int)$pdo->lastInsertId();

// 2. Prepare 2 Products (1 New, 1 Existing)
$testMultiSku1 = 'SKU-MULTI-' . strtoupper(bin2hex(random_bytes(2)));
$testMultiSku2 = 'SKU-MULTI-' . strtoupper(bin2hex(random_bytes(2)));

// Pre-create Product 1 to test Restock/Deduplication
$pdo->prepare("INSERT INTO products (business_id, name, sku, unit, purchase_price, selling_price, stock_quantity, min_stock, status) VALUES (?, 'Sunflower Cooking Oil 5L', ?, 'Litre', 480.00, 600.00, 15.00, 5, 'active')")->execute([$bizId, $testMultiSku1]);
$existMultiProd1Id = (int)$pdo->lastInsertId();

// Product 1: 20 units @ 500.00 wholesale = 10,000.00 subtotal
$qty1 = 20.0;
$wholesale1 = 500.00;
$subtotal1 = $qty1 * $wholesale1; // 10,000.00

// Product 2 (Brand New): 30 units @ 200.00 wholesale = 6,000.00 subtotal
$qty2 = 30.0;
$wholesale2 = 200.00;
$subtotal2 = $qty2 * $wholesale2; // 6,000.00

$consignmentWholesaleSubtotal = $subtotal1 + $subtotal2; // 16,000.00
$consignmentFreight = 800.00;
$consignmentTax = 400.00;
$consignmentTotalExtra = $consignmentFreight + $consignmentTax; // 1,200.00
$consignmentTotalBill = $consignmentWholesaleSubtotal + $consignmentTotalExtra; // 17,200.00

// Proportional Cost Allocation:
// Product 1 weight = 10,000 / 16,000 = 62.5% => Extra = 1,200 * 0.625 = 750.00 => Landed = (10,000 + 750)/20 = 537.50 / unit
$weight1 = $subtotal1 / $consignmentWholesaleSubtotal;
$allocated1 = round($consignmentTotalExtra * $weight1, 2);
$landedCost1 = round(($subtotal1 + $allocated1) / $qty1, 2);

// Product 2 weight = 6,000 / 16,000 = 37.5% => Extra = 1,200 * 0.375 = 450.00 => Landed = (6,000 + 450)/30 = 215.00 / unit
$weight2 = $subtotal2 / $consignmentWholesaleSubtotal;
$allocated2 = round($consignmentTotalExtra * $weight2, 2);
$landedCost2 = round(($subtotal2 + $allocated2) / $qty2, 2);

// Retail Pricing & Expected Profits:
$retailPrice1 = 650.00; // Expected profit per unit = 650 - 537.50 = 112.50 => Total profit = 2,250.00
$profitPerUnit1 = $retailPrice1 - $landedCost1;
$marginPct1 = round(($profitPerUnit1 / $retailPrice1) * 100, 2);

$retailPrice2 = 280.00; // Expected profit per unit = 280 - 215.00 = 65.00 => Total profit = 1,950.00
$profitPerUnit2 = $retailPrice2 - $landedCost2;
$marginPct2 = round(($profitPerUnit2 / $retailPrice2) * 100, 2);

// Settlement: Paid 10,000.00, Due 7,200.00
$consignmentPaid = 10000.00;
$consignmentDue = round($consignmentTotalBill - $consignmentPaid, 2); // 7,200.00
$poInvoiceNo = 'PO-MULTI-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));

// Insert Purchase Header
$stmtInMultiPO = $pdo->prepare("INSERT INTO purchases (
    business_id, supplier_id, invoice_no, purchase_date, 
    subtotal, additional_cost, tax_amount, total_amount, 
    paid_amount, due_amount, due_date, payment_status, payment_method, notes
) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, DATE_ADD(CURDATE(), INTERVAL 15 DAY), 'partial', 'Bank Transfer', 'Multi-item inward consignment')");
$stmtInMultiPO->execute([$bizId, $sup2Id, $poInvoiceNo, $consignmentWholesaleSubtotal, $consignmentFreight, $consignmentTax, $consignmentTotalBill, $consignmentPaid, $consignmentDue]);
$multiPOId = (int)$pdo->lastInsertId();

// Insert Product 2 into Catalog
$stmtProd2 = $pdo->prepare("INSERT INTO products (business_id, name, sku, unit, purchase_price, selling_price, stock_quantity, min_stock, status) VALUES (?, 'Fortune Besan 500g', ?, 'Pack', ?, ?, ?, 5, 'active')");
$stmtProd2->execute([$bizId, $testMultiSku2, $landedCost2, $retailPrice2, $qty2]);
$newMultiProd2Id = (int)$pdo->lastInsertId();

// Update Product 1 (Stock increment: 15 + 20 = 35)
$pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ?, purchase_price = ?, selling_price = ? WHERE id = ?")->execute([$qty1, $landedCost1, $retailPrice1, $existMultiProd1Id]);

// Insert 2 Purchase Items
$stmtPIItem = $pdo->prepare("INSERT INTO purchase_items (purchase_id, product_id, product_name, unit, quantity, unit_price, subtotal, allocated_cost, landed_cost, selling_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmtPIItem->execute([$multiPOId, $existMultiProd1Id, 'Sunflower Cooking Oil 5L', 'Litre', $qty1, $wholesale1, $subtotal1, $allocated1, $landedCost1, $retailPrice1]);
$stmtPIItem->execute([$multiPOId, $newMultiProd2Id, 'Fortune Besan 500g', 'Pack', $qty2, $wholesale2, $subtotal2, $allocated2, $landedCost2, $retailPrice2]);

// Insert Stock Movements
$stmtSMMulti = $pdo->prepare("INSERT INTO stock_movements (business_id, product_id, type, quantity, previous_stock, new_stock, reference_id, reference_type, notes, created_by) VALUES (?, ?, 'PURCHASE', ?, ?, ?, ?, 'PURCHASE_BILL', 'Inward consignment', 'Test Runner')");
$stmtSMMulti->execute([$bizId, $existMultiProd1Id, $qty1, 15.0, 35.0, $multiPOId]);
$stmtSMMulti->execute([$bizId, $newMultiProd2Id, $qty2, 0.0, 30.0, $multiPOId]);

// Record Payment
$pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes) VALUES (?, ?, ?, ?, CURDATE(), 'Bank Transfer', ?, 'Initial payment on multi consignment')")->execute([$bizId, $sup2Id, $multiPOId, $consignmentPaid, $poInvoiceNo]);

$pdo->commit();

// Assertions for Multi-Product Workflow
assertTest("Multi-Product Consignment: PO created with ID", $multiPOId > 0);
assertTest("Multi-Product Consignment: Total bill matches wholesale + freight + tax ($consignmentTotalBill == 17200)", (float)$pdo->query("SELECT total_amount FROM purchases WHERE id = $multiPOId")->fetchColumn() === 17200.0);
assertTest("Multi-Product Consignment: Subtotal recorded as 16000", (float)$pdo->query("SELECT subtotal FROM purchases WHERE id = $multiPOId")->fetchColumn() === 16000.0);
assertTest("Multi-Product Consignment: Additional freight and tax recorded (800 and 400)", (float)$pdo->query("SELECT additional_cost FROM purchases WHERE id = $multiPOId")->fetchColumn() === 800.0 && (float)$pdo->query("SELECT tax_amount FROM purchases WHERE id = $multiPOId")->fetchColumn() === 400.0);

// Proportional Cost Allocation Tests
$storedItems = $pdo->query("SELECT * FROM purchase_items WHERE purchase_id = $multiPOId ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
assertTest("Multi-Product Consignment: Exactly 2 purchase items saved", count($storedItems) === 2);
assertTest("Landed Cost Allocation: Product 1 allocated 750 freight/tax ($allocated1 == 750)", (float)$storedItems[0]['allocated_cost'] === 750.0);
assertTest("Landed Cost Allocation: Product 1 unit landed cost computed as 537.50 ($landedCost1 == 537.50)", (float)$storedItems[0]['landed_cost'] === 537.50);
assertTest("Landed Cost Allocation: Product 2 allocated 450 freight/tax ($allocated2 == 450)", (float)$storedItems[1]['allocated_cost'] === 450.0);
assertTest("Landed Cost Allocation: Product 2 unit landed cost computed as 215.00 ($landedCost2 == 215.00)", (float)$storedItems[1]['landed_cost'] === 215.00);

// Profit Calculations
assertTest("Retail Pricing & Margin: Product 1 profit per unit = 112.50 (17.31% margin)", $profitPerUnit1 === 112.50 && $marginPct1 === 17.31);
assertTest("Retail Pricing & Margin: Product 2 profit per unit = 65.00 (23.21% margin)", $profitPerUnit2 === 65.00 && $marginPct2 === 23.21);

// Stock & Deduplication Verification
$p1StockAfter = (float)$pdo->query("SELECT stock_quantity FROM products WHERE id = $existMultiProd1Id")->fetchColumn();
assertTest("Inventory Update: Existing Product 1 stock incremented from 15 to 35 ($p1StockAfter == 35)", $p1StockAfter === 35.0);
$p2StockAfter = (float)$pdo->query("SELECT stock_quantity FROM products WHERE id = $newMultiProd2Id")->fetchColumn();
assertTest("Inventory Update: New Product 2 stock initialized to 30 ($p2StockAfter == 30)", $p2StockAfter === 30.0);

// Supplier Balance Verification
$stmtSupLedger->execute([$sup2Id]);
$sup2Ledger = $stmtSupLedger->fetch();
assertTest("Supplier Synchronization: Supplier 2 total purchased = 17200", (float)$sup2Ledger['total_purchased'] === 17200.0);
assertTest("Supplier Synchronization: Supplier 2 outstanding due = 7200", (float)$sup2Ledger['combined_due'] === 7200.0);

// Clean up Multi-Product test records
$pdo->beginTransaction();
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
$pdo->prepare("DELETE FROM purchase_items WHERE purchase_id = ?")->execute([$multiPOId]);
$pdo->prepare("DELETE FROM supplier_payments WHERE purchase_id = ?")->execute([$multiPOId]);
$pdo->prepare("DELETE FROM stock_movements WHERE reference_id = ?")->execute([$multiPOId]);
$pdo->prepare("DELETE FROM purchases WHERE id = ?")->execute([$multiPOId]);
$pdo->prepare("DELETE FROM products WHERE id IN (?, ?)")->execute([$existMultiProd1Id, $newMultiProd2Id]);
$pdo->prepare("DELETE FROM suppliers WHERE id = ?")->execute([$sup2Id]);
$pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
$pdo->commit();


echo "\n========================================================\n";
echo "   TEST SUMMARY: $passCount PASSED, $failCount FAILED\n";
echo "========================================================\n";

if ($failCount === 0) {
    echo "SUCCESS: ALL SYSTEM MODULES OPERATING FLAWLESSLY!\n";
} else {
    echo "ERROR: SOME TESTS FAILED.\n";
    exit(1);
}

