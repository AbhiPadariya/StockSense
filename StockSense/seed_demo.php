<?php
// seed_demo.php - Populate or refresh Demo Business data for StockSense

require_once __DIR__ . '/config/db.php';

function seedDemoData($pdo) {
    $demoEmail = 'demo@stocksense.local';
    $demoPassword = 'password123';
    $passwordHash = password_hash($demoPassword, PASSWORD_DEFAULT);

    // 1. Check or create demo user
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$demoEmail]);
    $demoUser = $stmt->fetch();

    if (!$demoUser) {
        $stmt = $pdo->prepare("INSERT INTO users (name, email, phone, password_hash, role, is_demo) VALUES (?, ?, ?, ?, 'admin', 1)");
        $stmt->execute(['Demo Store Admin', $demoEmail, '+91 98765 43210', $passwordHash]);
        $userId = (int)$pdo->lastInsertId();
    } else {
        $userId = (int)$demoUser['id'];
        // Update password and is_demo flag
        $stmt = $pdo->prepare("UPDATE users SET password_hash = ?, is_demo = 1 WHERE id = ?");
        $stmt->execute([$passwordHash, $userId]);
    }

    // 2. Check or create demo business
    $stmt = $pdo->prepare("SELECT id FROM businesses WHERE user_id = ?");
    $stmt->execute([$userId]);
    $demoBiz = $stmt->fetch();

    if ($demoBiz) {
        $bizId = (int)$demoBiz['id'];
        // Clean existing demo data for fresh seed
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
        $pdo->prepare("DELETE FROM sale_items WHERE sale_id IN (SELECT id FROM sales WHERE business_id = ?)")->execute([$bizId]);
        $pdo->prepare("DELETE FROM purchase_items WHERE purchase_id IN (SELECT id FROM purchases WHERE business_id = ?)")->execute([$bizId]);
        $tables = ['stock_movements', 'sales', 'supplier_payments', 'purchases', 'products', 'customers', 'suppliers', 'categories', 'expenses', 'daily_closings'];
        foreach ($tables as $tbl) {
            $pdo->prepare("DELETE FROM $tbl WHERE business_id = ?")->execute([$bizId]);
        }
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

        $stmt = $pdo->prepare("UPDATE businesses SET name = ?, owner_name = ?, phone = ?, email = ?, address = ?, gstin = ?, currency_symbol = ?, invoice_note = ? WHERE id = ?");
        $stmt->execute([
            'StockSense Supermart',
            'Rajesh Kumar',
            '+91 98765 43210',
            'demo@stocksense.local',
            'Shop #14, Market Road, Commercial Complex, Mumbai - 400001',
            '27AABCU9603R1ZM',
            '₹',
            'Thank you for shopping with StockSense! Goods once sold can be exchanged within 7 days with original invoice.',
            $bizId
        ]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO businesses (user_id, name, owner_name, phone, email, address, gstin, currency_symbol, invoice_note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $userId,
            'StockSense Supermart',
            'Rajesh Kumar',
            '+91 98765 43210',
            'demo@stocksense.local',
            'Shop #14, Market Road, Commercial Complex, Mumbai - 400001',
            '27AABCU9603R1ZM',
            '₹',
            'Thank you for shopping with StockSense! Goods once sold can be exchanged within 7 days with original invoice.'
        ]);
        $bizId = (int)$pdo->lastInsertId();
    }

    // 3. Seed Categories
    $categories = array_unique(array_merge([
        'Groceries & Staples',
        'Beverages & Dairy',
        'Snacks & Confectionery',
        'Electronics & Accessories',
        'Personal Care & Household'
    ], getStandardProductCategories()));
    $catMap = [];
    foreach ($categories as $catName) {
        $stmt = $pdo->prepare("INSERT INTO categories (business_id, name) VALUES (?, ?)");
        $stmt->execute([$bizId, $catName]);
        $catMap[$catName] = (int)$pdo->lastInsertId();
    }

    // 4. Seed Suppliers
    $suppliers = [
        [
            'name' => 'Amit Sharma',
            'company' => 'Metro Mega Wholesalers',
            'email' => 'orders@metrowholesale.in',
            'phone' => '+91 98200 11223',
            'address' => 'Wholesale Market, Sector 18, Vashi, Navi Mumbai',
            'notes' => 'Primary supplier for groceries and bulk grains'
        ],
        [
            'name' => 'Sanjay Patel',
            'company' => 'Prime Tech Distributors',
            'email' => 'contact@primetech.co.in',
            'phone' => '+91 98211 44556',
            'address' => 'Lamington Road, Grant Road East, Mumbai',
            'notes' => 'Electronics, chargers, adapters, cables'
        ],
        [
            'name' => 'Pooja Reddy',
            'company' => 'GreenField Organic Farms',
            'email' => 'supply@greenfieldfarms.org',
            'phone' => '+91 98333 77889',
            'address' => 'Agricultural Zone, Pune Highway',
            'notes' => 'Dairy, fresh juices, and organic produce'
        ],
        [
            'name' => 'Vikram Malhotra',
            'company' => 'Apex FMCG Logistics',
            'email' => 'dispatch@apexfmcg.com',
            'phone' => '+91 98199 99001',
            'address' => 'Bhiwandi Warehousing Hub, Thane',
            'notes' => 'Soaps, detergents, packaged snacks'
        ]
    ];
    $supMap = [];
    foreach ($suppliers as $s) {
        $stmt = $pdo->prepare("INSERT INTO suppliers (business_id, name, company, email, phone, address, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$bizId, $s['name'], $s['company'], $s['email'], $s['phone'], $s['address'], $s['notes']]);
        $supMap[$s['company']] = (int)$pdo->lastInsertId();
    }

    // 5. Seed Products (covering all required units: Piece, KG, Gram, Litre, ML, Box, Pack, Plate, Item)
    $products = [
        [
            'name' => 'Organic Basmati Rice (Premium)',
            'sku' => 'GRO-RICE-01',
            'category' => 'Groceries & Staples',
            'supplier' => 'Metro Mega Wholesalers',
            'unit' => 'KG',
            'purchase_price' => 90.00,
            'selling_price' => 125.00,
            'stock_quantity' => 8.00,
            'min_stock' => 25.00, // LOW STOCK
            'notes' => 'Aged premium long grain basmati'
        ],
        [
            'name' => 'Aashirvaad Whole Wheat Atta',
            'sku' => 'GRO-ATTA-02',
            'category' => 'Groceries & Staples',
            'supplier' => 'Metro Mega Wholesalers',
            'unit' => 'Pack',
            'purchase_price' => 240.00,
            'selling_price' => 295.00,
            'stock_quantity' => 45.00,
            'min_stock' => 10.00,
            'notes' => '10kg flour pack'
        ],
        [
            'name' => 'Tata Tea Gold Leaf',
            'sku' => 'BEV-TEA-03',
            'category' => 'Beverages & Dairy',
            'supplier' => 'Metro Mega Wholesalers',
            'unit' => 'Gram',
            'purchase_price' => 0.80,
            'selling_price' => 1.20,
            'stock_quantity' => 15000.00,
            'min_stock' => 2000.00,
            'notes' => 'Loose premium CTC tea leaves'
        ],
        [
            'name' => 'Amul Pure Cow Ghee',
            'sku' => 'GRO-GHEE-04',
            'category' => 'Beverages & Dairy',
            'supplier' => 'GreenField Organic Farms',
            'unit' => 'Litre',
            'purchase_price' => 520.00,
            'selling_price' => 650.00,
            'stock_quantity' => 4.00,
            'min_stock' => 12.00, // LOW STOCK
            'notes' => 'Clarified pure butter tin'
        ],
        [
            'name' => 'Dettol Antiseptic Liquid',
            'sku' => 'HOU-DETT-05',
            'category' => 'Personal Care & Household',
            'supplier' => 'Apex FMCG Logistics',
            'unit' => 'ML',
            'purchase_price' => 0.35,
            'selling_price' => 0.50,
            'stock_quantity' => 25000.00,
            'min_stock' => 5000.00,
            'notes' => 'Disinfectant solution'
        ],
        [
            'name' => 'Ultra Bass Wireless Earbuds',
            'sku' => 'ELE-EAR-06',
            'category' => 'Electronics & Accessories',
            'supplier' => 'Prime Tech Distributors',
            'unit' => 'Piece',
            'purchase_price' => 850.00,
            'selling_price' => 1499.00,
            'stock_quantity' => 22.00,
            'min_stock' => 5.00,
            'notes' => 'Bluetooth 5.3 with environmental noise cancellation'
        ],
        [
            'name' => 'Fast Charging Type-C Braided Cable',
            'sku' => 'ELE-CAB-07',
            'category' => 'Electronics & Accessories',
            'supplier' => 'Prime Tech Distributors',
            'unit' => 'Item',
            'purchase_price' => 110.00,
            'selling_price' => 299.00,
            'stock_quantity' => 0.00, // OUT OF STOCK
            'min_stock' => 15.00,
            'notes' => '65W fast charge 1.5m cable'
        ],
        [
            'name' => 'Cadbury Celebrations Gift Assortment',
            'sku' => 'SNA-CAD-08',
            'category' => 'Snacks & Confectionery',
            'supplier' => 'Apex FMCG Logistics',
            'unit' => 'Box',
            'purchase_price' => 180.00,
            'selling_price' => 250.00,
            'stock_quantity' => 3.00, // LOW STOCK
            'min_stock' => 15.00,
            'notes' => 'Special occasion assorted chocolate gift box'
        ],
        [
            'name' => 'Fresh Malai Paneer',
            'sku' => 'DAI-PAN-09',
            'category' => 'Beverages & Dairy',
            'supplier' => 'GreenField Organic Farms',
            'unit' => 'Plate',
            'purchase_price' => 65.00,
            'selling_price' => 95.00,
            'stock_quantity' => 28.00,
            'min_stock' => 10.00,
            'notes' => 'Fresh daily cottage cheese block'
        ],
        [
            'name' => 'Roasted California Almonds',
            'sku' => 'GRO-ALM-10',
            'category' => 'Groceries & Staples',
            'supplier' => 'Metro Mega Wholesalers',
            'unit' => 'Gram',
            'purchase_price' => 0.90,
            'selling_price' => 1.35,
            'stock_quantity' => 8500.00,
            'min_stock' => 1500.00,
            'notes' => 'Salted & roasted premium almonds'
        ],
        [
            'name' => 'Cotton Bath Towel (70x140cm)',
            'sku' => 'HOU-TOW-11',
            'category' => 'Personal Care & Household',
            'supplier' => 'Apex FMCG Logistics',
            'unit' => 'Piece',
            'purchase_price' => 220.00,
            'selling_price' => 399.00,
            'stock_quantity' => 35.00,
            'min_stock' => 8.00,
            'notes' => '100% combed cotton towel'
        ]
    ];

    $prodMap = [];
    foreach ($products as $p) {
        $catId = $catMap[$p['category']] ?? null;
        $supId = $supMap[$p['supplier']] ?? null;
        $stmt = $pdo->prepare("INSERT INTO products (business_id, category_id, supplier_id, name, sku, unit, purchase_price, selling_price, stock_quantity, min_stock, notes, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
        $stmt->execute([
            $bizId,
            $catId,
            $supId,
            $p['name'],
            $p['sku'],
            $p['unit'],
            $p['purchase_price'],
            $p['selling_price'],
            $p['stock_quantity'],
            $p['min_stock'],
            $p['notes']
        ]);
        $prodId = (int)$pdo->lastInsertId();
        $prodMap[$p['sku']] = array_merge($p, ['id' => $prodId]);

        // Record initial stock movement
        $stmt = $pdo->prepare("INSERT INTO stock_movements (business_id, product_id, type, quantity, previous_stock, new_stock, notes, created_by) VALUES (?, ?, 'STOCK_IN', ?, 0, ?, 'Initial inventory stock setup', 'System Seed')");
        $stmt->execute([$bizId, $prodId, $p['stock_quantity'], $p['stock_quantity']]);
    }

    // 6. Seed Customers
    $customers = [
        [
            'name' => 'Rohan Verma',
            'phone' => '9820123456',
            'email' => 'rohan.v@gmail.com',
            'address' => 'B-202, Sunrise Towers, Andheri West, Mumbai'
        ],
        [
            'name' => 'Sneha Nair',
            'phone' => '9820987654',
            'email' => 'sneha.nair@hotmail.com',
            'address' => 'Flat 4B, Palm Grove, Bandra, Mumbai'
        ],
        [
            'name' => 'Anand Gupta',
            'phone' => '9819112233',
            'email' => 'anand.gupta@outlook.com',
            'address' => 'Shop 5, Linking Road, Khar, Mumbai'
        ],
        [
            'name' => 'Priya Sharma',
            'phone' => '9870334455',
            'email' => 'priya.s@yahoo.com',
            'address' => '12, Silver Beach Apts, Juhu, Mumbai'
        ]
    ];
    $custMap = [];
    foreach ($customers as $c) {
        $stmt = $pdo->prepare("INSERT INTO customers (business_id, name, phone, email, address) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$bizId, $c['name'], $c['phone'], $c['email'], $c['address']]);
        $custMap[$c['phone']] = (int)$pdo->lastInsertId();
    }

    // 7. Seed Purchases & Supplier Dues
    $stmtPurchItem = $pdo->prepare("INSERT INTO purchase_items (purchase_id, product_id, product_name, unit, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?)");

    // Purchase 1: Fully Paid (Metro Mega Wholesalers)
    $supMetro = $supMap['Metro Mega Wholesalers'];
    $stmt = $pdo->prepare("INSERT INTO purchases (business_id, supplier_id, invoice_no, purchase_date, total_amount, paid_amount, due_amount, due_date, payment_status, payment_method, notes) VALUES (?, ?, 'PO-2026-101', DATE_SUB(CURDATE(), INTERVAL 14 DAY), 18500.00, 18500.00, 0.00, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'paid', 'Bank Transfer', 'Bulk grocery order delivered')");
    $stmt->execute([$bizId, $supMetro]);
    $purch1Id = (int)$pdo->lastInsertId();

    $stmtPurchItem->execute([$purch1Id, $prodMap['GRO-RICE-01']['id'], 'Organic Basmati Rice (Premium)', 'KG', 150.00, 90.00, 13500.00]);
    $stmtPurchItem->execute([$purch1Id, $prodMap['GRO-ATTA-02']['id'], 'Aashirvaad Whole Wheat Atta', 'Pack', 20.00, 250.00, 5000.00]);

    $stmt = $pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes) VALUES (?, ?, ?, 18500.00, DATE_SUB(CURDATE(), INTERVAL 10 DAY), 'Bank Transfer', 'NEFT-MMW-98421', 'Cleared full invoice')");
    $stmt->execute([$bizId, $supMetro, $purch1Id]);

    // Purchase 2: Partial Payment with OVERDUE DUE (Prime Tech Distributors)
    $supPrime = $supMap['Prime Tech Distributors'];
    $stmt = $pdo->prepare("INSERT INTO purchases (business_id, supplier_id, invoice_no, purchase_date, total_amount, paid_amount, due_amount, due_date, payment_status, payment_method, notes) VALUES (?, ?, 'PO-2026-108', DATE_SUB(CURDATE(), INTERVAL 10 DAY), 25000.00, 10000.00, 15000.00, DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'partial', 'UPI', 'Audio accessories and fast chargers')");
    $stmt->execute([$bizId, $supPrime]);
    $purch2Id = (int)$pdo->lastInsertId();

    $stmtPurchItem->execute([$purch2Id, $prodMap['ELE-EAR-06']['id'], 'Ultra Bass Wireless Earbuds', 'Piece', 20.00, 850.00, 17000.00]);
    $stmtPurchItem->execute([$purch2Id, $prodMap['ELE-CAB-07']['id'], 'Fast Charging Type-C Braided Cable', 'Item', 80.00, 100.00, 8000.00]);

    $stmt = $pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes) VALUES (?, ?, ?, 10000.00, DATE_SUB(CURDATE(), INTERVAL 8 DAY), 'UPI', 'UPI-REF-887102', 'Advance paid on delivery')");
    $stmt->execute([$bizId, $supPrime, $purch2Id]);

    // Purchase 3: Partial Payment DUE TODAY (GreenField Organic Farms)
    $supGreen = $supMap['GreenField Organic Farms'];
    $stmt = $pdo->prepare("INSERT INTO purchases (business_id, supplier_id, invoice_no, purchase_date, total_amount, paid_amount, due_amount, due_date, payment_status, payment_method, notes) VALUES (?, ?, 'PO-2026-112', DATE_SUB(CURDATE(), INTERVAL 4 DAY), 8400.00, 4000.00, 4400.00, CURDATE(), 'partial', 'Cash', 'Fresh dairy and ghee batch')");
    $stmt->execute([$bizId, $supGreen]);
    $purch3Id = (int)$pdo->lastInsertId();

    $stmtPurchItem->execute([$purch3Id, $prodMap['GRO-GHEE-04']['id'], 'Amul Pure Cow Ghee', 'Litre', 10.00, 520.00, 5200.00]);
    $stmtPurchItem->execute([$purch3Id, $prodMap['DAI-PAN-09']['id'], 'Fresh Malai Paneer', 'Plate', 40.00, 80.00, 3200.00]);

    $stmt = $pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes) VALUES (?, ?, ?, 4000.00, DATE_SUB(CURDATE(), INTERVAL 4 DAY), 'Cash', 'CASH-REC-104', 'Partial cash paid')");
    $stmt->execute([$bizId, $supGreen, $purch3Id]);

    // Purchase 4: UPCOMING DUE (Apex FMCG Logistics)
    $supApex = $supMap['Apex FMCG Logistics'];
    $stmt = $pdo->prepare("INSERT INTO purchases (business_id, supplier_id, invoice_no, purchase_date, total_amount, paid_amount, due_amount, due_date, payment_status, payment_method, notes) VALUES (?, ?, 'PO-2026-119', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 14200.00, 5000.00, 9200.00, DATE_ADD(CURDATE(), INTERVAL 5 DAY), 'partial', 'Bank Transfer', 'Soaps, detergents and gift boxes')");
    $stmt->execute([$bizId, $supApex]);
    $purch4Id = (int)$pdo->lastInsertId();

    $stmtPurchItem->execute([$purch4Id, $prodMap['SNA-CAD-08']['id'], 'Cadbury Celebrations Gift Assortment', 'Box', 30.00, 180.00, 5400.00]);
    $stmtPurchItem->execute([$purch4Id, $prodMap['HOU-TOW-11']['id'], 'Cotton Bath Towel (70x140cm)', 'Piece', 40.00, 220.00, 8800.00]);

    $stmt = $pdo->prepare("INSERT INTO supplier_payments (business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes) VALUES (?, ?, ?, 5000.00, DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'Bank Transfer', 'NEFT-APEX-4412', 'Token advance payment')");
    $stmt->execute([$bizId, $supApex, $purch4Id]);

    // 8. Seed Sales & Invoices
    // Sale 1: Rohan Verma (Card)
    $subtotal1 = 2998.00;
    $disc1 = 149.90; // 5%
    $tax1 = 142.41; // 5% GST
    $total1 = 2990.51;
    $cost1 = 1700.00;
    $profit1 = ($subtotal1 - $disc1) - $cost1; // 2848.10 - 1700 = 1148.10

    $stmt = $pdo->prepare("INSERT INTO sales (business_id, customer_id, invoice_no, sale_date, subtotal, discount_percent, discount, tax_percent, tax, total_amount, cost_amount, profit_amount, payment_method, payment_status, notes) VALUES (?, ?, 'INV-20261010-001', DATE_SUB(CURDATE(), INTERVAL 4 DAY), ?, 5.00, ?, 5.00, ?, ?, ?, ?, 'Card', 'paid', 'Weekend electronics sale')");
    $stmt->execute([$bizId, $custMap['9820123456'], $subtotal1, $disc1, $tax1, $total1, $cost1, $profit1]);
    $sale1Id = (int)$pdo->lastInsertId();

    $earId = $prodMap['ELE-EAR-06']['id'];
    $stmt = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, product_name, unit, quantity, unit_price, unit_cost, subtotal, profit) VALUES (?, ?, 'Ultra Bass Wireless Earbuds', 'Piece', 2.00, 1499.00, 850.00, 2998.00, 1298.00)");
    $stmt->execute([$sale1Id, $earId]);

    // Sale 2: Sneha Nair (UPI)
    $subtotal2 = 1240.00; // 2 Aashirvaad packs (590) + 1 Ghee (650)
    $disc2 = 62.00; // 5%
    $tax2 = 0.00; // 0% GST (grocery staple exempt)
    $total2 = 1178.00;
    $cost2 = 1000.00; // (2*240) + 520
    $profit2 = ($subtotal2 - $disc2) - $cost2; // 1178 - 1000 = 178

    $stmt = $pdo->prepare("INSERT INTO sales (business_id, customer_id, invoice_no, sale_date, subtotal, discount_percent, discount, tax_percent, tax, total_amount, cost_amount, profit_amount, payment_method, payment_status, notes) VALUES (?, ?, 'INV-20261011-002', DATE_SUB(CURDATE(), INTERVAL 3 DAY), ?, 5.00, ?, 0.00, ?, ?, ?, ?, 'UPI', 'paid', 'Monthly household groceries')");
    $stmt->execute([$bizId, $custMap['9820987654'], $subtotal2, $disc2, $tax2, $total2, $cost2, $profit2]);
    $sale2Id = (int)$pdo->lastInsertId();

    $attaId = $prodMap['GRO-ATTA-02']['id'];
    $gheeId = $prodMap['GRO-GHEE-04']['id'];
    $stmt = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, product_name, unit, quantity, unit_price, unit_cost, subtotal, profit) VALUES (?, ?, 'Aashirvaad Whole Wheat Atta', 'Pack', 2.00, 295.00, 240.00, 590.00, 110.00)");
    $stmt->execute([$sale2Id, $attaId]);
    $stmt = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, product_name, unit, quantity, unit_price, unit_cost, subtotal, profit) VALUES (?, ?, 'Amul Pure Cow Ghee', 'Litre', 1.00, 650.00, 520.00, 650.00, 130.00)");
    $stmt->execute([$sale2Id, $gheeId]);

    // Sale 3: Anand Gupta (Cash) - Today
    $subtotal3 = 899.00; // Towel (399) + Cadbury (250) + 2 Paneer (190) + Rice 0.5kg (60)
    $disc3 = 0.00; // 0%
    $tax3 = 44.95; // 5%
    $total3 = 943.95;
    $cost3 = 540.00;
    $profit3 = ($subtotal3 - $disc3) - $cost3;

    $stmt = $pdo->prepare("INSERT INTO sales (business_id, customer_id, invoice_no, sale_date, subtotal, discount_percent, discount, tax_percent, tax, total_amount, cost_amount, profit_amount, payment_method, payment_status, notes) VALUES (?, ?, 'INV-20261014-003', CURDATE(), ?, 0.00, ?, 5.00, ?, ?, ?, ?, 'Cash', 'paid', 'Walk-in cash counter sale')");
    $stmt->execute([$bizId, $custMap['9819112233'], $subtotal3, $disc3, $tax3, $total3, $cost3, $profit3]);
    $sale3Id = (int)$pdo->lastInsertId();

    $towId = $prodMap['HOU-TOW-11']['id'];
    $cadId = $prodMap['SNA-CAD-08']['id'];
    $stmt = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, product_name, unit, quantity, unit_price, unit_cost, subtotal, profit) VALUES (?, ?, 'Cotton Bath Towel (70x140cm)', 'Piece', 1.00, 399.00, 220.00, 399.00, 179.00)");
    $stmt->execute([$sale3Id, $towId]);
    $stmt = $pdo->prepare("INSERT INTO sale_items (sale_id, product_id, product_name, unit, quantity, unit_price, unit_cost, subtotal, profit) VALUES (?, ?, 'Cadbury Celebrations Gift Assortment', 'Box', 2.00, 250.00, 180.00, 500.00, 140.00)");
    $stmt->execute([$sale3Id, $cadId]);

    // 9. Seed Operating Expenses
    $expenses = [
        [
            'category' => 'Rent',
            'title' => 'Commercial Shop Monthly Lease',
            'amount' => 35000.00,
            'payment_method' => 'Bank Transfer',
            'expense_date' => date('Y-m-01'),
            'notes' => 'Store premise rent paid to landlord'
        ],
        [
            'category' => 'Electricity',
            'title' => 'Monthly Electricity Utility Bill',
            'amount' => 4850.00,
            'payment_method' => 'UPI',
            'expense_date' => date('Y-m-05'),
            'notes' => 'Power bill for shop air conditioning and lighting'
        ],
        [
            'category' => 'Salaries',
            'title' => 'Store Assistant & Cashier Salary',
            'amount' => 28000.00,
            'payment_method' => 'Bank Transfer',
            'expense_date' => date('Y-m-07'),
            'notes' => 'Staff payroll for September'
        ],
        [
            'category' => 'Transport',
            'title' => 'Local Freight & Delivery Tempo',
            'amount' => 1800.00,
            'payment_method' => 'Cash',
            'expense_date' => date('Y-m-10'),
            'notes' => 'Transport of wholesale goods from Bhiwandi warehouse'
        ],
        [
            'category' => 'Maintenance',
            'title' => 'Air Conditioner Cleaning & Servicing',
            'amount' => 1250.00,
            'payment_method' => 'Cash',
            'expense_date' => date('Y-m-12'),
            'notes' => 'Filter clean and gas check'
        ],
        [
            'category' => 'Other',
            'title' => 'Office Stationery and Cleaning Supplies',
            'amount' => 650.00,
            'payment_method' => 'Cash',
            'expense_date' => date('Y-m-13'),
            'notes' => 'Mop, sanitizer, receipt rolls'
        ]
    ];

    foreach ($expenses as $ex) {
        $stmt = $pdo->prepare("INSERT INTO expenses (business_id, category, title, amount, payment_method, expense_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$bizId, $ex['category'], $ex['title'], $ex['amount'], $ex['payment_method'], $ex['expense_date'], $ex['notes']]);
    }

    // 10. Seed Daily Closing for yesterday
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $stmt = $pdo->prepare("INSERT INTO daily_closings (business_id, closing_date, cash_sales, upi_sales, card_sales, other_sales, total_sales, total_expenses, supplier_payments, total_collection, closing_balance, notes, closed_by) VALUES (?, ?, 4500.00, 3200.00, 2100.00, 0.00, 9800.00, 1900.00, 4000.00, 9800.00, 3900.00, 'All cash counted and matched register drawer perfectly.', 'Demo Store Admin') ON DUPLICATE KEY UPDATE total_sales = VALUES(total_sales)");
    $stmt->execute([$bizId, $yesterday]);

    return [
        'user_id' => $userId,
        'business_id' => $bizId,
        'email' => $demoEmail,
        'password' => $demoPassword
    ];
}

// If run via CLI directly:
if (php_sapi_name() === 'cli') {
    $res = seedDemoData($pdo);
    echo "Demo account and business seeded successfully!\n";
    echo "Login Email: " . $res['email'] . "\n";
    echo "Login Password: " . $res['password'] . "\n";
}
