<?php
// reports.php - Recreated Analytics, Adjustable Reports, PDF, Print & CSV Export Center

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Reports Center';

$tab = trim($_GET['tab'] ?? 'sales');
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01')); // start of current month
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));     // today

$defaultPaper = in_array($tab, ['stock', 'closing', 'purchases', 'sales'], true) ? 'a4_l' : 'a4_p';
$opts = parsePdfExportOptions([
    'paper'        => $defaultPaper,
    'density'      => 'normal',
    'show_summary' => '1',
    'show_notes'   => '1',
]);
$showExtra = ($_GET['show_extra'] ?? '1') === '1';

$titles = [
    'sales'         => 'Sales & Invoices Report',
    'purchases'     => 'Purchases & Inward Stock Report',
    'stock'         => 'Stock Valuation & Inventory Report',
    'profit'        => 'Gross & Net Profit Statement',
    'customers'     => 'Customer Ranking & LTV Report',
    'suppliers'     => 'Supplier Volume & Balance Report',
    'supplier_dues' => 'Supplier Pending Dues & Overdue Report',
    'expenses'      => 'Operating Expenses Category Report',
    'closing'       => 'Daily Closing & Reconciliation Report'
];
$reportTitle = $titles[$tab] ?? 'Business Report';
$periodTabs = ['sales', 'purchases', 'profit', 'expenses', 'closing'];
$subtitleText = in_array($tab, $periodTabs, true)
    ? ('Period: ' . formatDate($fromDate) . ' to ' . formatDate($toDate))
    : ('Live Snapshot as of ' . date('d M Y'));

$metaHeader = [
    ['Report Title', $reportTitle],
    ['Store Name', $currentBusiness['name'] ?: APP_NAME],
    ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
    ['Report Scope', $subtitleText],
    ['Generated On', date('d M Y, h:i A')]
];

$exportAction = $_GET['export'] ?? '';

// -------------------------------------------------------------
// 1. SALES REPORT DATA
// -------------------------------------------------------------
if ($tab === 'sales') {
    $stmt = $pdo->prepare("SELECT 
        s.*,
        c.name as customer_name,
        c.phone as customer_phone
    FROM sales s
    LEFT JOIN customers c ON s.customer_id = c.id
    WHERE s.business_id = ? AND s.sale_date BETWEEN ? AND ?
    ORDER BY s.sale_date DESC, s.id DESC");
    $stmt->execute([$businessId, $fromDate, $toDate]);
    $reportData = $stmt->fetchAll();

    $sumSub = 0.0; $sumDisc = 0.0; $sumTax = 0.0; $sumRev = 0.0; $sumProfit = 0.0;
    foreach ($reportData as $r) {
        $sumSub += (float)$r['subtotal'];
        $sumDisc += (float)$r['discount'];
        $sumTax += (float)$r['tax'];
        $sumRev += (float)$r['total_amount'];
        $sumProfit += (float)$r['profit_amount'];
    }

    if ($exportAction === 'csv') {
        $headers = ['Invoice No', 'Date', 'Customer Name'];
        if ($showExtra) $headers[] = 'Phone';
        $headers = array_merge($headers, ['Payment Method', 'Subtotal', 'Discount', 'GST Tax', 'Total Amount', 'Gross Profit']);

        $rows = [];
        foreach ($reportData as $row) {
            $r = [$row['invoice_no'], formatDate($row['sale_date']), $row['customer_name'] ?: 'Walk-in Customer'];
            if ($showExtra) $r[] = $row['customer_phone'] ?: '';
            $r = array_merge($r, [
                $row['payment_method'],
                number_format((float)$row['subtotal'], 2, '.', ''),
                number_format((float)$row['discount'], 2, '.', ''),
                number_format((float)$row['tax'], 2, '.', ''),
                number_format((float)$row['total_amount'], 2, '.', ''),
                number_format((float)$row['profit_amount'], 2, '.', '')
            ]);
            $rows[] = $r;
        }
        $totalRow = ['TOTAL (' . count($reportData) . ')', '', ''];
        if ($showExtra) $totalRow[] = '';
        $totalRow = array_merge($totalRow, [
            '',
            number_format($sumSub, 2, '.', ''),
            number_format($sumDisc, 2, '.', ''),
            number_format($sumTax, 2, '.', ''),
            number_format($sumRev, 2, '.', ''),
            number_format($sumProfit, 2, '.', '')
        ]);
        exportStructuredCsv('StockSense_SalesReport_' . $fromDate . '_to_' . $toDate . '.csv', $headers, $rows, $metaHeader, [$totalRow]);
    }

    if ($exportAction === 'pdf') {
        $cols = [
            ['label' => 'Invoice #', 'weight' => 15, 'align' => 'L'],
            ['label' => 'Date', 'weight' => 11, 'align' => 'L'],
            ['label' => 'Customer', 'weight' => 18, 'align' => 'L'],
        ];
        if ($showExtra) $cols[] = ['label' => 'Phone', 'weight' => 12, 'align' => 'L'];
        $cols = array_merge($cols, [
            ['label' => 'Mode', 'weight' => 8, 'align' => 'C'],
            ['label' => 'Subtotal', 'weight' => 11, 'align' => 'R'],
            ['label' => 'Disc.', 'weight' => 9, 'align' => 'R'],
            ['label' => 'GST', 'weight' => 9, 'align' => 'R'],
            ['label' => 'Total', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Profit', 'weight' => 11, 'align' => 'R'],
        ]);
        $pdfRows = [];
        foreach ($reportData as $row) {
            $r = [$row['invoice_no'], formatDate($row['sale_date']), $row['customer_name'] ?: 'Walk-in Customer'];
            if ($showExtra) $r[] = $row['customer_phone'] ?: '-';
            $r = array_merge($r, [
                $row['payment_method'],
                pdfCurrency($row['subtotal'], $currentBusiness),
                pdfCurrency($row['discount'], $currentBusiness),
                pdfCurrency($row['tax'], $currentBusiness),
                pdfCurrency($row['total_amount'], $currentBusiness),
                pdfCurrency($row['profit_amount'], $currentBusiness)
            ]);
            $pdfRows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', '', ''];
        if ($showExtra) $tRow[] = '';
        $tRow = array_merge($tRow, [
            '',
            pdfCurrency($sumSub, $currentBusiness),
            pdfCurrency($sumDisc, $currentBusiness),
            pdfCurrency($sumTax, $currentBusiness),
            pdfCurrency($sumRev, $currentBusiness),
            pdfCurrency($sumProfit, $currentBusiness)
        ]);
        exportReportPdf($currentBusiness, $reportTitle, $subtitleText, [
            ['label' => 'Invoices', 'value' => (string)count($reportData)],
            ['label' => 'Total Revenue', 'value' => pdfCurrency($sumRev, $currentBusiness)],
            ['label' => 'Gross Profit', 'value' => pdfCurrency($sumProfit, $currentBusiness)],
            ['label' => 'GST Tax', 'value' => pdfCurrency($sumTax, $currentBusiness)],
        ], $cols, $pdfRows, $opts, $tRow, 'StockSense_SalesReport_' . $fromDate . '_to_' . $toDate . '.pdf');
    }
}

// -------------------------------------------------------------
// 1B. PURCHASES REPORT DATA
// -------------------------------------------------------------
elseif ($tab === 'purchases') {
    $stmt = $pdo->prepare("SELECT 
        p.*,
        s.name as supplier_name,
        s.company as supplier_company,
        s.phone as supplier_phone
    FROM purchases p
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    WHERE p.business_id = ? AND p.purchase_date BETWEEN ? AND ?
    ORDER BY p.purchase_date DESC, p.id DESC");
    $stmt->execute([$businessId, $fromDate, $toDate]);
    $reportData = $stmt->fetchAll();

    $sumSub = 0.0; $sumExtra = 0.0; $sumTax = 0.0; $sumTotal = 0.0; $sumPaid = 0.0; $sumDue = 0.0;
    foreach ($reportData as $r) {
        $sumSub += (float)$r['subtotal'];
        $sumExtra += (float)$r['additional_cost'];
        $sumTax += (float)$r['tax_amount'];
        $sumTotal += (float)$r['total_amount'];
        $sumPaid += (float)$r['paid_amount'];
        $sumDue += (float)$r['due_amount'];
    }

    if ($exportAction === 'csv') {
        $headers = ['PO / Bill No', 'Date', 'Supplier'];
        if ($showExtra) $headers[] = 'Supplier Phone';
        $headers = array_merge($headers, ['Subtotal', 'Extra Cost', 'Tax', 'Total Bill', 'Paid Amount', 'Due Amount', 'Status', 'Payment Mode']);
        $rows = [];
        foreach ($reportData as $row) {
            $r = [$row['invoice_no'], formatDate($row['purchase_date']), $row['supplier_company'] ?: $row['supplier_name'] ?: 'Vendor'];
            if ($showExtra) $r[] = $row['supplier_phone'] ?: '';
            $r = array_merge($r, [
                number_format((float)$row['subtotal'], 2, '.', ''),
                number_format((float)$row['additional_cost'], 2, '.', ''),
                number_format((float)$row['tax_amount'], 2, '.', ''),
                number_format((float)$row['total_amount'], 2, '.', ''),
                number_format((float)$row['paid_amount'], 2, '.', ''),
                number_format((float)$row['due_amount'], 2, '.', ''),
                strtoupper((string)$row['payment_status']),
                $row['payment_method']
            ]);
            $rows[] = $r;
        }
        $totalRow = ['TOTAL (' . count($reportData) . ')', '', ''];
        if ($showExtra) $totalRow[] = '';
        $totalRow = array_merge($totalRow, [
            number_format($sumSub, 2, '.', ''),
            number_format($sumExtra, 2, '.', ''),
            number_format($sumTax, 2, '.', ''),
            number_format($sumTotal, 2, '.', ''),
            number_format($sumPaid, 2, '.', ''),
            number_format($sumDue, 2, '.', ''),
            '', ''
        ]);
        exportStructuredCsv('StockSense_PurchasesReport_' . $fromDate . '_to_' . $toDate . '.csv', $headers, $rows, $metaHeader, [$totalRow]);
    }

    if ($exportAction === 'pdf') {
        $cols = [
            ['label' => 'PO / Bill #', 'weight' => 14, 'align' => 'L'],
            ['label' => 'Date', 'weight' => 11, 'align' => 'L'],
            ['label' => 'Supplier', 'weight' => 20, 'align' => 'L'],
        ];
        if ($showExtra) {
            $cols[] = ['label' => 'Subtotal', 'weight' => 11, 'align' => 'R'];
            $cols[] = ['label' => 'Extra/Tax', 'weight' => 10, 'align' => 'R'];
        }
        $cols = array_merge($cols, [
            ['label' => 'Total Bill', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Paid', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Due', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Status', 'weight' => 9, 'align' => 'C'],
        ]);
        $pdfRows = [];
        foreach ($reportData as $row) {
            $r = [$row['invoice_no'], formatDate($row['purchase_date']), $row['supplier_company'] ?: $row['supplier_name'] ?: 'Vendor'];
            if ($showExtra) {
                $r[] = pdfCurrency($row['subtotal'], $currentBusiness);
                $r[] = pdfCurrency((float)$row['additional_cost'] + (float)$row['tax_amount'], $currentBusiness);
            }
            $r = array_merge($r, [
                pdfCurrency($row['total_amount'], $currentBusiness),
                pdfCurrency($row['paid_amount'], $currentBusiness),
                pdfCurrency($row['due_amount'], $currentBusiness),
                strtoupper((string)$row['payment_status'])
            ]);
            $pdfRows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', '', ''];
        if ($showExtra) {
            $tRow[] = pdfCurrency($sumSub, $currentBusiness);
            $tRow[] = pdfCurrency($sumExtra + $sumTax, $currentBusiness);
        }
        $tRow = array_merge($tRow, [
            pdfCurrency($sumTotal, $currentBusiness),
            pdfCurrency($sumPaid, $currentBusiness),
            pdfCurrency($sumDue, $currentBusiness),
            ''
        ]);
        exportReportPdf($currentBusiness, $reportTitle, $subtitleText, [
            ['label' => 'Orders', 'value' => (string)count($reportData)],
            ['label' => 'Total Purchased', 'value' => pdfCurrency($sumTotal, $currentBusiness)],
            ['label' => 'Total Paid', 'value' => pdfCurrency($sumPaid, $currentBusiness)],
            ['label' => 'Outstanding Due', 'value' => pdfCurrency($sumDue, $currentBusiness)],
        ], $cols, $pdfRows, $opts, $tRow, 'StockSense_PurchasesReport_' . $fromDate . '_to_' . $toDate . '.pdf');
    }
}

// -------------------------------------------------------------
// 2. STOCK REPORT DATA
// -------------------------------------------------------------
elseif ($tab === 'stock') {
    $stmt = $pdo->prepare("SELECT 
        p.*,
        c.name as category_name,
        s.name as supplier_name,
        s.company as supplier_company,
        (p.stock_quantity * p.purchase_price) as cost_valuation,
        (p.stock_quantity * p.selling_price) as retail_valuation
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    WHERE p.business_id = ? AND p.status = 'active'
    ORDER BY p.stock_quantity ASC");
    $stmt->execute([$businessId]);
    $reportData = $stmt->fetchAll();

    $sumStock = 0.0; $sumCostVal = 0.0; $sumRetailVal = 0.0; $lowCount = 0;
    foreach ($reportData as $r) {
        $sumStock += (float)$r['stock_quantity'];
        $sumCostVal += (float)$r['cost_valuation'];
        $sumRetailVal += (float)$r['retail_valuation'];
        if ($r['stock_quantity'] <= $r['min_stock']) $lowCount++;
    }

    if ($exportAction === 'csv') {
        $headers = ['Product Name', 'SKU', 'Category'];
        if ($showExtra) $headers[] = 'Supplier';
        $headers = array_merge($headers, ['Unit', 'Purchase Cost', 'Selling Price', 'Current Stock', 'Min Stock', 'Cost Valuation', 'Retail Valuation', 'Status']);
        $rows = [];
        foreach ($reportData as $row) {
            $status = ($row['stock_quantity'] <= 0) ? 'Out of Stock' : (($row['stock_quantity'] <= $row['min_stock']) ? 'Low Stock' : 'In Stock');
            $r = [$row['name'], $row['sku'], $row['category_name'] ?: 'None'];
            if ($showExtra) $r[] = $row['supplier_company'] ?: $row['supplier_name'] ?: '-';
            $r = array_merge($r, [
                $row['unit'],
                number_format((float)$row['purchase_price'], 2, '.', ''),
                number_format((float)$row['selling_price'], 2, '.', ''),
                number_format((float)$row['stock_quantity'], 2, '.', ''),
                number_format((float)$row['min_stock'], 2, '.', ''),
                number_format((float)$row['cost_valuation'], 2, '.', ''),
                number_format((float)$row['retail_valuation'], 2, '.', ''),
                $status
            ]);
            $rows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ' SKUs)', '', ''];
        if ($showExtra) $tRow[] = '';
        $tRow = array_merge($tRow, ['', '', '', number_format($sumStock, 2, '.', ''), '', number_format($sumCostVal, 2, '.', ''), number_format($sumRetailVal, 2, '.', ''), '']);
        exportStructuredCsv('StockSense_StockReport_' . date('Ymd') . '.csv', $headers, $rows, $metaHeader, [$tRow]);
    }

    if ($exportAction === 'pdf') {
        $cols = [
            ['label' => 'Product Name', 'weight' => 24, 'align' => 'L'],
            ['label' => 'SKU', 'weight' => 11, 'align' => 'L'],
            ['label' => 'Category', 'weight' => 13, 'align' => 'L'],
            ['label' => 'Cost Price', 'weight' => 10, 'align' => 'R'],
            ['label' => 'Sell Price', 'weight' => 10, 'align' => 'R'],
            ['label' => 'Stock', 'weight' => 10, 'align' => 'C'],
            ['label' => 'Cost Val.', 'weight' => 12, 'align' => 'R'],
        ];
        if ($showExtra) $cols[] = ['label' => 'Retail Val.', 'weight' => 12, 'align' => 'R'];
        $cols[] = ['label' => 'Status', 'weight' => 10, 'align' => 'C'];

        $pdfRows = [];
        foreach ($reportData as $row) {
            $status = ($row['stock_quantity'] <= 0) ? 'Out of Stock' : (($row['stock_quantity'] <= $row['min_stock']) ? 'Low Stock' : 'In Stock');
            $r = [
                $row['name'],
                $row['sku'],
                $row['category_name'] ?: '-',
                pdfCurrency($row['purchase_price'], $currentBusiness),
                pdfCurrency($row['selling_price'], $currentBusiness),
                formatQty($row['stock_quantity'], $row['unit']),
                pdfCurrency($row['cost_valuation'], $currentBusiness)
            ];
            if ($showExtra) $r[] = pdfCurrency($row['retail_valuation'], $currentBusiness);
            $r[] = $status;
            $pdfRows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', '', '', '', '', formatQty($sumStock) . ' units', pdfCurrency($sumCostVal, $currentBusiness)];
        if ($showExtra) $tRow[] = pdfCurrency($sumRetailVal, $currentBusiness);
        $tRow[] = '';

        exportReportPdf($currentBusiness, $reportTitle, $subtitleText, [
            ['label' => 'Total SKUs', 'value' => (string)count($reportData)],
            ['label' => 'Physical Units', 'value' => number_format($sumStock)],
            ['label' => 'Cost Valuation', 'value' => pdfCurrency($sumCostVal, $currentBusiness)],
            ['label' => 'Retail Valuation', 'value' => pdfCurrency($sumRetailVal, $currentBusiness)],
        ], $cols, $pdfRows, $opts, $tRow, 'StockSense_StockReport_' . date('Ymd') . '.pdf');
    }
}

// -------------------------------------------------------------
// 3. PROFIT REPORT DATA
// -------------------------------------------------------------
elseif ($tab === 'profit') {
    $stmtP = $pdo->prepare("SELECT 
        COALESCE(SUM(subtotal), 0) as total_subtotal,
        COALESCE(SUM(discount), 0) as total_discount,
        COALESCE(SUM(subtotal - discount), 0) as net_sales_revenue,
        COALESCE(SUM(cost_amount), 0) as total_cogs,
        COALESCE(SUM(profit_amount), 0) as total_gross_profit,
        COALESCE(SUM(tax), 0) as total_tax_collected
    FROM sales 
    WHERE business_id = ? AND sale_date BETWEEN ? AND ?");
    $stmtP->execute([$businessId, $fromDate, $toDate]);
    $profitSales = $stmtP->fetch();

    $stmtE = $pdo->prepare("SELECT 
        COALESCE(SUM(amount), 0) as total_expenses,
        COALESCE(SUM(CASE WHEN category = 'Rent' THEN amount ELSE 0 END), 0) as rent,
        COALESCE(SUM(CASE WHEN category = 'Electricity' THEN amount ELSE 0 END), 0) as electricity,
        COALESCE(SUM(CASE WHEN category = 'Salaries' THEN amount ELSE 0 END), 0) as salaries,
        COALESCE(SUM(CASE WHEN category = 'Transport' THEN amount ELSE 0 END), 0) as transport,
        COALESCE(SUM(CASE WHEN category = 'Maintenance' THEN amount ELSE 0 END), 0) as maintenance,
        COALESCE(SUM(CASE WHEN category = 'Other' THEN amount ELSE 0 END), 0) as other
    FROM expenses 
    WHERE business_id = ? AND expense_date BETWEEN ? AND ?");
    $stmtE->execute([$businessId, $fromDate, $toDate]);
    $profitExpenses = $stmtE->fetch();

    $netRevenue = (float)$profitSales['net_sales_revenue'];
    $cogs = (float)$profitSales['total_cogs'];
    $grossProfit = (float)$profitSales['total_gross_profit'];
    $operatingExpenses = (float)$profitExpenses['total_expenses'];
    $netProfit = $grossProfit - $operatingExpenses;
    $profitMargin = ($netRevenue > 0) ? round(($netProfit / $netRevenue) * 100, 2) : 0.0;

    if ($exportAction === 'csv') {
        $headers = ['Section', 'Line Item', 'Amount'];
        $rows = [
            ['Trading Revenue', 'Gross Counter Sales Subtotal', number_format((float)$profitSales['total_subtotal'], 2, '.', '')],
            ['Trading Revenue', 'Less: Customer Discounts Allowed', '-' . number_format((float)$profitSales['total_discount'], 2, '.', '')],
            ['Trading Revenue', 'Net Sales Revenue (Excluding Tax)', number_format($netRevenue, 2, '.', '')],
            ['Trading Cost', 'Less: Cost of Goods Sold (COGS)', '-' . number_format($cogs, 2, '.', '')],
            ['Gross Profit', 'Gross Profit', number_format($grossProfit, 2, '.', '')],
            ['Operating Expenses', 'Shop Premise Rent', number_format((float)$profitExpenses['rent'], 2, '.', '')],
            ['Operating Expenses', 'Electricity & Utilities', number_format((float)$profitExpenses['electricity'], 2, '.', '')],
            ['Operating Expenses', 'Staff Salaries & Payroll', number_format((float)$profitExpenses['salaries'], 2, '.', '')],
            ['Operating Expenses', 'Freight & Transport', number_format((float)$profitExpenses['transport'], 2, '.', '')],
            ['Operating Expenses', 'Repairs & Maintenance', number_format((float)$profitExpenses['maintenance'], 2, '.', '')],
            ['Operating Expenses', 'Other General Admin Expenses', number_format((float)$profitExpenses['other'], 2, '.', '')],
            ['Operating Expenses', 'Total Operating Expenses', '-' . number_format($operatingExpenses, 2, '.', '')],
        ];
        $summaryRows = [
            ['RESULT', 'Net Business Profit', number_format($netProfit, 2, '.', '')],
            ['RESULT', 'Net Profit Margin (%)', $profitMargin . '%'],
        ];
        exportStructuredCsv('StockSense_ProfitLoss_' . $fromDate . '_to_' . $toDate . '.csv', $headers, $rows, $metaHeader, $summaryRows);
    }

    if ($exportAction === 'pdf') {
        $cols = [
            ['label' => 'Category', 'weight' => 26, 'align' => 'L'],
            ['label' => 'Statement Line Item', 'weight' => 52, 'align' => 'L'],
            ['label' => 'Amount', 'weight' => 22, 'align' => 'R'],
        ];
        $rows = [
            ['Trading Revenue', 'Gross Counter Sales Subtotal', pdfCurrency($profitSales['total_subtotal'], $currentBusiness)],
            ['Trading Revenue', 'Less: Customer Discounts Allowed', '- ' . pdfCurrency($profitSales['total_discount'], $currentBusiness)],
            ['Trading Revenue', 'Net Sales Revenue (Excluding Tax)', pdfCurrency($netRevenue, $currentBusiness)],
            ['Cost of Goods', 'Less: Cost of Products Sold (COGS)', '- ' . pdfCurrency($cogs, $currentBusiness)],
            ['Gross Profit', 'Gross Profit (Revenue - COGS)', pdfCurrency($grossProfit, $currentBusiness)],
            ['Overhead Expense', 'Shop Premise Rent', pdfCurrency($profitExpenses['rent'], $currentBusiness)],
            ['Overhead Expense', 'Electricity & Utilities', pdfCurrency($profitExpenses['electricity'], $currentBusiness)],
            ['Overhead Expense', 'Staff Salaries & Payroll', pdfCurrency($profitExpenses['salaries'], $currentBusiness)],
            ['Overhead Expense', 'Freight & Transport', pdfCurrency($profitExpenses['transport'], $currentBusiness)],
            ['Overhead Expense', 'Repairs & Maintenance', pdfCurrency($profitExpenses['maintenance'], $currentBusiness)],
            ['Overhead Expense', 'Other Admin Expenses', pdfCurrency($profitExpenses['other'], $currentBusiness)],
            ['Overhead Expense', 'Total Operating Expenses', '- ' . pdfCurrency($operatingExpenses, $currentBusiness)],
        ];
        $tRow = ['NET RESULT', 'Net Business Profit (' . $profitMargin . '% Margin)', pdfCurrency($netProfit, $currentBusiness)];
        exportReportPdf(
            $currentBusiness,
            $reportTitle,
            $subtitleText,
            [
                ['label' => 'Net Revenue', 'value' => pdfCurrency($netRevenue, $currentBusiness)],
                ['label' => 'COGS', 'value' => pdfCurrency($cogs, $currentBusiness)],
                ['label' => 'Gross Profit', 'value' => pdfCurrency($grossProfit, $currentBusiness)],
                ['label' => 'Net Profit (' . $profitMargin . '%)', 'value' => pdfCurrency($netProfit, $currentBusiness)],
            ],
            $cols,
            $rows,
            $opts,
            $tRow,
            'StockSense_ProfitLoss_' . $fromDate . '_to_' . $toDate . '.pdf',
            'Direct supplier purchases are inventory capital conversions reflected in COGS when sold, preventing double-counting.'
        );
    }
}

// -------------------------------------------------------------
// 4. CUSTOMER REPORT DATA
// -------------------------------------------------------------
elseif ($tab === 'customers') {
    $stmt = $pdo->prepare("SELECT 
        c.*,
        COUNT(s.id) as total_orders,
        COALESCE(SUM(s.total_amount), 0) as total_spent,
        COALESCE(SUM(s.discount), 0) as total_discounts,
        MAX(s.sale_date) as last_order_date
    FROM customers c
    LEFT JOIN sales s ON c.id = s.customer_id
    WHERE c.business_id = ?
    GROUP BY c.id
    ORDER BY total_spent DESC");
    $stmt->execute([$businessId]);
    $reportData = $stmt->fetchAll();

    $sumOrders = 0; $sumSpent = 0.0; $sumDisc = 0.0;
    foreach ($reportData as $r) {
        $sumOrders += (int)$r['total_orders'];
        $sumSpent += (float)$r['total_spent'];
        $sumDisc += (float)$r['total_discounts'];
    }

    if ($exportAction === 'csv') {
        $headers = ['Customer Name', 'Phone'];
        if ($showExtra) { $headers[] = 'Email'; $headers[] = 'Address'; }
        $headers = array_merge($headers, ['Total Orders', 'Total Spent', 'Total Discounts', 'Last Order Date']);
        $rows = [];
        foreach ($reportData as $row) {
            $r = [$row['name'], $row['phone']];
            if ($showExtra) { $r[] = $row['email']; $r[] = $row['address']; }
            $r = array_merge($r, [
                (int)$row['total_orders'],
                number_format((float)$row['total_spent'], 2, '.', ''),
                number_format((float)$row['total_discounts'], 2, '.', ''),
                formatDate($row['last_order_date'])
            ]);
            $rows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', ''];
        if ($showExtra) { $tRow[] = ''; $tRow[] = ''; }
        $tRow = array_merge($tRow, [(string)$sumOrders, number_format($sumSpent, 2, '.', ''), number_format($sumDisc, 2, '.', ''), '']);
        exportStructuredCsv('StockSense_CustomerReport_' . date('Ymd') . '.csv', $headers, $rows, $metaHeader, [$tRow]);
    }

    if ($exportAction === 'pdf') {
        $cols = [
            ['label' => 'Customer Name', 'weight' => 24, 'align' => 'L'],
            ['label' => 'Phone', 'weight' => 15, 'align' => 'L'],
        ];
        if ($showExtra) $cols[] = ['label' => 'Email', 'weight' => 19, 'align' => 'L'];
        $cols = array_merge($cols, [
            ['label' => 'Orders', 'weight' => 9, 'align' => 'C'],
            ['label' => 'Total Spent', 'weight' => 14, 'align' => 'R'],
            ['label' => 'Discounts', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Last Order', 'weight' => 13, 'align' => 'L'],
        ]);
        $pdfRows = [];
        foreach ($reportData as $row) {
            $r = [$row['name'], $row['phone'] ?: '-'];
            if ($showExtra) $r[] = $row['email'] ?: '-';
            $r = array_merge($r, [
                (string)(int)$row['total_orders'],
                pdfCurrency($row['total_spent'], $currentBusiness),
                pdfCurrency($row['total_discounts'], $currentBusiness),
                formatDate($row['last_order_date'])
            ]);
            $pdfRows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', ''];
        if ($showExtra) $tRow[] = '';
        $tRow = array_merge($tRow, [(string)$sumOrders, pdfCurrency($sumSpent, $currentBusiness), pdfCurrency($sumDisc, $currentBusiness), '']);
        exportReportPdf($currentBusiness, $reportTitle, $subtitleText, [
            ['label' => 'Customers', 'value' => (string)count($reportData)],
            ['label' => 'Total Orders', 'value' => (string)$sumOrders],
            ['label' => 'Total Spent', 'value' => pdfCurrency($sumSpent, $currentBusiness)],
            ['label' => 'Discounts', 'value' => pdfCurrency($sumDisc, $currentBusiness)],
        ], $cols, $pdfRows, $opts, $tRow, 'StockSense_CustomerReport_' . date('Ymd') . '.pdf');
    }
}

// -------------------------------------------------------------
// 5. SUPPLIER REPORT DATA
// -------------------------------------------------------------
elseif ($tab === 'suppliers') {
    $stmt = $pdo->prepare("SELECT 
        s.*,
        COUNT(p.id) as total_orders,
        COALESCE(SUM(p.total_amount), 0) as total_purchased,
        COALESCE(SUM(p.paid_amount), 0) as total_paid,
        COALESCE(SUM(p.due_amount), 0) as total_due
    FROM suppliers s
    LEFT JOIN purchases p ON s.id = p.supplier_id
    WHERE s.business_id = ?
    GROUP BY s.id
    ORDER BY total_purchased DESC");
    $stmt->execute([$businessId]);
    $reportData = $stmt->fetchAll();

    $sumOrders = 0; $sumPurch = 0.0; $sumPaid = 0.0; $sumDue = 0.0;
    foreach ($reportData as $r) {
        $sumOrders += (int)$r['total_orders'];
        $sumPurch += (float)$r['total_purchased'];
        $sumPaid += (float)$r['total_paid'];
        $sumDue += (float)$r['total_due'];
    }

    if ($exportAction === 'csv') {
        $headers = ['Company Name', 'Contact Person', 'Phone'];
        if ($showExtra) { $headers[] = 'Email'; $headers[] = 'GSTIN'; }
        $headers = array_merge($headers, ['Total Orders', 'Total Purchased', 'Total Paid', 'Outstanding Due']);
        $rows = [];
        foreach ($reportData as $row) {
            $r = [$row['company'] ?: $row['name'], $row['name'], $row['phone']];
            if ($showExtra) { $r[] = $row['email']; $r[] = $row['gstin'] ?? ''; }
            $r = array_merge($r, [
                (int)$row['total_orders'],
                number_format((float)$row['total_purchased'], 2, '.', ''),
                number_format((float)$row['total_paid'], 2, '.', ''),
                number_format((float)$row['total_due'], 2, '.', '')
            ]);
            $rows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', '', ''];
        if ($showExtra) { $tRow[] = ''; $tRow[] = ''; }
        $tRow = array_merge($tRow, [(string)$sumOrders, number_format($sumPurch, 2, '.', ''), number_format($sumPaid, 2, '.', ''), number_format($sumDue, 2, '.', '')]);
        exportStructuredCsv('StockSense_SupplierReport_' . date('Ymd') . '.csv', $headers, $rows, $metaHeader, [$tRow]);
    }

    if ($exportAction === 'pdf') {
        $cols = [
            ['label' => 'Company / Contact', 'weight' => 25, 'align' => 'L'],
            ['label' => 'Phone', 'weight' => 14, 'align' => 'L'],
        ];
        if ($showExtra) $cols[] = ['label' => 'Email / GSTIN', 'weight' => 19, 'align' => 'L'];
        $cols = array_merge($cols, [
            ['label' => 'Orders', 'weight' => 8, 'align' => 'C'],
            ['label' => 'Purchased', 'weight' => 13, 'align' => 'R'],
            ['label' => 'Paid', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Due Balance', 'weight' => 13, 'align' => 'R'],
        ]);
        $pdfRows = [];
        foreach ($reportData as $row) {
            $supTitle = $row['company'] ? ($row['company'] . ' (' . $row['name'] . ')') : $row['name'];
            $r = [$supTitle, $row['phone'] ?: '-'];
            if ($showExtra) {
                $r[] = trim(($row['email'] ?: '') . (!empty($row['gstin']) ? ' | ' . $row['gstin'] : ''), ' |') ?: '-';
            }
            $r = array_merge($r, [
                (string)(int)$row['total_orders'],
                pdfCurrency($row['total_purchased'], $currentBusiness),
                pdfCurrency($row['total_paid'], $currentBusiness),
                pdfCurrency($row['total_due'], $currentBusiness)
            ]);
            $pdfRows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', ''];
        if ($showExtra) $tRow[] = '';
        $tRow = array_merge($tRow, [(string)$sumOrders, pdfCurrency($sumPurch, $currentBusiness), pdfCurrency($sumPaid, $currentBusiness), pdfCurrency($sumDue, $currentBusiness)]);
        exportReportPdf($currentBusiness, $reportTitle, $subtitleText, [
            ['label' => 'Suppliers', 'value' => (string)count($reportData)],
            ['label' => 'Total Purchased', 'value' => pdfCurrency($sumPurch, $currentBusiness)],
            ['label' => 'Total Paid', 'value' => pdfCurrency($sumPaid, $currentBusiness)],
            ['label' => 'Outstanding Due', 'value' => pdfCurrency($sumDue, $currentBusiness)],
        ], $cols, $pdfRows, $opts, $tRow, 'StockSense_SupplierReport_' . date('Ymd') . '.pdf');
    }
}

// -------------------------------------------------------------
// 6. SUPPLIER DUE REPORT DATA
// -------------------------------------------------------------
elseif ($tab === 'supplier_dues') {
    $stmt = $pdo->prepare("SELECT 
        p.*,
        s.name as supplier_name,
        s.company as supplier_company,
        s.phone as supplier_phone,
        DATEDIFF(p.due_date, CURDATE()) as days_until_due
    FROM purchases p
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    WHERE p.business_id = ? AND p.due_amount > 0
    ORDER BY p.due_date ASC, p.due_amount DESC");
    $stmt->execute([$businessId]);
    $reportData = $stmt->fetchAll();

    $sumBill = 0.0; $sumPaid = 0.0; $sumDue = 0.0;
    foreach ($reportData as $r) {
        $sumBill += (float)$r['total_amount'];
        $sumPaid += (float)$r['paid_amount'];
        $sumDue += (float)$r['due_amount'];
    }

    if ($exportAction === 'csv') {
        $headers = ['PO / Invoice No', 'Supplier Company', 'Contact Person'];
        if ($showExtra) $headers[] = 'Phone';
        $headers = array_merge($headers, ['Purchase Date', 'Total Amount', 'Paid Amount', 'Due Amount', 'Due Date', 'Status']);
        $rows = [];
        foreach ($reportData as $row) {
            $days = (int)($row['days_until_due'] ?? 0);
            $st = ($days < 0) ? ('Overdue ' . abs($days) . 'd') : (($days === 0) ? 'Due Today' : ('Due in ' . $days . 'd'));
            $r = [$row['invoice_no'], $row['supplier_company'] ?: $row['supplier_name'], $row['supplier_name']];
            if ($showExtra) $r[] = $row['supplier_phone'];
            $r = array_merge($r, [
                formatDate($row['purchase_date']),
                number_format((float)$row['total_amount'], 2, '.', ''),
                number_format((float)$row['paid_amount'], 2, '.', ''),
                number_format((float)$row['due_amount'], 2, '.', ''),
                formatDate($row['due_date']),
                $st
            ]);
            $rows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', '', ''];
        if ($showExtra) $tRow[] = '';
        $tRow = array_merge($tRow, ['', number_format($sumBill, 2, '.', ''), number_format($sumPaid, 2, '.', ''), number_format($sumDue, 2, '.', ''), '', '']);
        exportStructuredCsv('StockSense_SupplierDueReport_' . date('Ymd') . '.csv', $headers, $rows, $metaHeader, [$tRow]);
    }

    if ($exportAction === 'pdf') {
        $cols = [
            ['label' => 'PO / Bill #', 'weight' => 14, 'align' => 'L'],
            ['label' => 'Supplier', 'weight' => 22, 'align' => 'L'],
            ['label' => 'Bill Date', 'weight' => 11, 'align' => 'L'],
            ['label' => 'Total Bill', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Paid', 'weight' => 11, 'align' => 'R'],
            ['label' => 'Due Amount', 'weight' => 13, 'align' => 'R'],
            ['label' => 'Due Date', 'weight' => 11, 'align' => 'L'],
            ['label' => 'Reminder', 'weight' => 12, 'align' => 'C'],
        ];
        $pdfRows = [];
        foreach ($reportData as $row) {
            $days = (int)($row['days_until_due'] ?? 0);
            $st = ($days < 0) ? ('Overdue ' . abs($days) . 'd') : (($days === 0) ? 'Due Today' : ('In ' . $days . 'd'));
            $pdfRows[] = [
                $row['invoice_no'],
                ($row['supplier_company'] ?: $row['supplier_name']) . ($showExtra && $row['supplier_phone'] ? ' (' . $row['supplier_phone'] . ')' : ''),
                formatDate($row['purchase_date']),
                pdfCurrency($row['total_amount'], $currentBusiness),
                pdfCurrency($row['paid_amount'], $currentBusiness),
                pdfCurrency($row['due_amount'], $currentBusiness),
                formatDate($row['due_date']),
                $st
            ];
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', '', '', pdfCurrency($sumBill, $currentBusiness), pdfCurrency($sumPaid, $currentBusiness), pdfCurrency($sumDue, $currentBusiness), '', ''];
        exportReportPdf($currentBusiness, $reportTitle, $subtitleText, [
            ['label' => 'Pending POs', 'value' => (string)count($reportData)],
            ['label' => 'Total Billed', 'value' => pdfCurrency($sumBill, $currentBusiness)],
            ['label' => 'Paid So Far', 'value' => pdfCurrency($sumPaid, $currentBusiness)],
            ['label' => 'Total Due', 'value' => pdfCurrency($sumDue, $currentBusiness)],
        ], $cols, $pdfRows, $opts, $tRow, 'StockSense_SupplierDueReport_' . date('Ymd') . '.pdf');
    }
}

// -------------------------------------------------------------
// 7. EXPENSE REPORT DATA
// -------------------------------------------------------------
elseif ($tab === 'expenses') {
    $stmt = $pdo->prepare("SELECT * FROM expenses WHERE business_id = ? AND expense_date BETWEEN ? AND ? ORDER BY expense_date DESC");
    $stmt->execute([$businessId, $fromDate, $toDate]);
    $reportData = $stmt->fetchAll();

    $stmtCat = $pdo->prepare("SELECT category, COUNT(*) as count, SUM(amount) as total FROM expenses WHERE business_id = ? AND expense_date BETWEEN ? AND ? GROUP BY category");
    $stmtCat->execute([$businessId, $fromDate, $toDate]);
    $categoryBreakdown = $stmtCat->fetchAll();

    $sumEx = 0.0;
    foreach ($reportData as $r) $sumEx += (float)$r['amount'];

    if ($exportAction === 'csv') {
        $headers = ['Date', 'Category', 'Description', 'Amount', 'Payment Method'];
        if ($showExtra) $headers[] = 'Notes';
        $rows = [];
        foreach ($reportData as $row) {
            $r = [formatDate($row['expense_date']), $row['category'], $row['title'], number_format((float)$row['amount'], 2, '.', ''), $row['payment_method']];
            if ($showExtra) $r[] = $row['notes'];
            $rows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', '', '', number_format($sumEx, 2, '.', ''), ''];
        if ($showExtra) $tRow[] = '';
        exportStructuredCsv('StockSense_ExpenseReport_' . $fromDate . '_to_' . $toDate . '.csv', $headers, $rows, $metaHeader, [$tRow]);
    }

    if ($exportAction === 'pdf') {
        $cols = [
            ['label' => 'Date', 'weight' => 14, 'align' => 'L'],
            ['label' => 'Category', 'weight' => 16, 'align' => 'L'],
            ['label' => 'Description', 'weight' => 30, 'align' => 'L'],
            ['label' => 'Mode', 'weight' => 13, 'align' => 'C'],
        ];
        if ($showExtra) $cols[] = ['label' => 'Notes', 'weight' => 18, 'align' => 'L'];
        $cols[] = ['label' => 'Amount', 'weight' => 15, 'align' => 'R'];

        $pdfRows = [];
        foreach ($reportData as $row) {
            $r = [formatDate($row['expense_date']), $row['category'], $row['title'], $row['payment_method']];
            if ($showExtra) $r[] = $row['notes'] ?: '-';
            $r[] = pdfCurrency($row['amount'], $currentBusiness);
            $pdfRows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', '', '', ''];
        if ($showExtra) $tRow[] = '';
        $tRow[] = pdfCurrency($sumEx, $currentBusiness);

        $kpis = [['label' => 'Total Expenses', 'value' => pdfCurrency($sumEx, $currentBusiness)]];
        foreach (array_slice($categoryBreakdown, 0, 3) as $cb) {
            $kpis[] = ['label' => $cb['category'], 'value' => pdfCurrency($cb['total'], $currentBusiness)];
        }
        exportReportPdf($currentBusiness, $reportTitle, $subtitleText, $kpis, $cols, $pdfRows, $opts, $tRow, 'StockSense_ExpenseReport_' . $fromDate . '_to_' . $toDate . '.pdf');
    }
}

// -------------------------------------------------------------
// 8. DAILY CLOSING REPORT DATA
// -------------------------------------------------------------
elseif ($tab === 'closing') {
    $stmt = $pdo->prepare("SELECT * FROM daily_closings WHERE business_id = ? AND closing_date BETWEEN ? AND ? ORDER BY closing_date DESC");
    $stmt->execute([$businessId, $fromDate, $toDate]);
    $reportData = $stmt->fetchAll();

    $sumSales = 0.0; $sumCash = 0.0; $sumDig = 0.0; $sumExp = 0.0; $sumSup = 0.0;
    foreach ($reportData as $r) {
        $sumSales += (float)$r['total_sales'];
        $sumCash += (float)$r['cash_sales'];
        $sumDig += ((float)$r['upi_sales'] + (float)$r['card_sales']);
        $sumExp += (float)$r['total_expenses'];
        $sumSup += (float)$r['supplier_payments'];
    }

    if ($exportAction === 'csv') {
        $headers = ['Closing Date', 'Total Sales', 'Cash Sales', 'UPI Sales', 'Card Sales', 'Other Sales', 'Expenses', 'Supplier Payments', 'Total Collection', 'Closing Cash Balance', 'Closed By'];
        if ($showExtra) $headers[] = 'Notes';
        $rows = [];
        foreach ($reportData as $row) {
            $r = [
                formatDate($row['closing_date']),
                number_format((float)$row['total_sales'], 2, '.', ''),
                number_format((float)$row['cash_sales'], 2, '.', ''),
                number_format((float)$row['upi_sales'], 2, '.', ''),
                number_format((float)$row['card_sales'], 2, '.', ''),
                number_format((float)$row['other_sales'], 2, '.', ''),
                number_format((float)$row['total_expenses'], 2, '.', ''),
                number_format((float)$row['supplier_payments'], 2, '.', ''),
                number_format((float)$row['total_collection'], 2, '.', ''),
                number_format((float)$row['closing_balance'], 2, '.', ''),
                $row['closed_by']
            ];
            if ($showExtra) $r[] = $row['notes'];
            $rows[] = $r;
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', number_format($sumSales, 2, '.', ''), number_format($sumCash, 2, '.', ''), '', '', '', number_format($sumExp, 2, '.', ''), number_format($sumSup, 2, '.', ''), '', '', ''];
        if ($showExtra) $tRow[] = '';
        exportStructuredCsv('StockSense_DailyClosingReport_' . $fromDate . '_to_' . $toDate . '.csv', $headers, $rows, $metaHeader, [$tRow]);
    }

    if ($exportAction === 'pdf') {
        $cols = [
            ['label' => 'Date', 'weight' => 12, 'align' => 'L'],
            ['label' => 'Total Sales', 'weight' => 13, 'align' => 'R'],
            ['label' => 'Cash In', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Digital', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Expenses', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Sup. Cash', 'weight' => 12, 'align' => 'R'],
            ['label' => 'Closing Bal', 'weight' => 13, 'align' => 'R'],
            ['label' => 'Closed By', 'weight' => 14, 'align' => 'L'],
        ];
        $pdfRows = [];
        foreach ($reportData as $row) {
            $pdfRows[] = [
                formatDate($row['closing_date']),
                pdfCurrency($row['total_sales'], $currentBusiness),
                pdfCurrency($row['cash_sales'], $currentBusiness),
                pdfCurrency((float)$row['upi_sales'] + (float)$row['card_sales'], $currentBusiness),
                pdfCurrency($row['total_expenses'], $currentBusiness),
                pdfCurrency($row['supplier_payments'], $currentBusiness),
                pdfCurrency($row['closing_balance'], $currentBusiness),
                $row['closed_by'] ?: '-'
            ];
        }
        $tRow = ['TOTAL (' . count($reportData) . ')', pdfCurrency($sumSales, $currentBusiness), pdfCurrency($sumCash, $currentBusiness), pdfCurrency($sumDig, $currentBusiness), pdfCurrency($sumExp, $currentBusiness), pdfCurrency($sumSup, $currentBusiness), '', ''];
        exportReportPdf($currentBusiness, $reportTitle, $subtitleText, [
            ['label' => 'Days Closed', 'value' => (string)count($reportData)],
            ['label' => 'Total Sales', 'value' => pdfCurrency($sumSales, $currentBusiness)],
            ['label' => 'Expenses Out', 'value' => pdfCurrency($sumExp, $currentBusiness)],
            ['label' => 'Supplier Cash', 'value' => pdfCurrency($sumSup, $currentBusiness)],
        ], $cols, $pdfRows, $opts, $tRow, 'StockSense_DailyClosingReport_' . $fromDate . '_to_' . $toDate . '.pdf');
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Dynamic Print Page Setup -->
<style id="dynamicPrintPageStyle">
@media print {
  @page {
    size: <?= ($opts['paper'] === 'a4_l') ? 'A4 landscape' : 'A4 portrait' ?>;
    margin: 10mm;
  }
}
</style>

<!-- Print-Only Business Letterhead -->
<div class="print-only-header">
  <div style="display: flex; justify-content: space-between; align-items: flex-start;">
    <div>
      <div style="font-size: 16pt; font-weight: 800; color: #2563eb;"><?= htmlspecialchars($currentBusiness['name'] ?: APP_NAME) ?></div>
      <div style="font-size: 8.5pt; color: #475569;">
        <?php if (!empty($currentBusiness['address'])): ?><?= htmlspecialchars($currentBusiness['address']) ?> &bull; <?php endif; ?>
        <?php if (!empty($currentBusiness['phone'])): ?>Phone: <?= htmlspecialchars($currentBusiness['phone']) ?> &bull; <?php endif; ?>
        <?php if (!empty($currentBusiness['gstin'])): ?>GSTIN: <?= htmlspecialchars($currentBusiness['gstin']) ?><?php endif; ?>
      </div>
    </div>
    <div style="text-align: right;">
      <div style="font-size: 13pt; font-weight: 800;"><?= htmlspecialchars(strtoupper($reportTitle)) ?></div>
      <div style="font-size: 8.5pt; color: #475569;"><?= htmlspecialchars($subtitleText) ?></div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<!-- Report Navigation Tabs (Hidden when printing) -->
<div class="card no-print" style="margin-bottom: 1.25rem;">
  <div class="card-body" style="padding: 0.75rem 1rem; overflow-x: auto;">
    <div style="display: flex; gap: 0.5rem; white-space: nowrap;">
      <a href="<?= baseUrl('reports.php?tab=sales&from_date=' . urlencode($fromDate) . '&to_date=' . urlencode($toDate)) ?>" class="btn <?= ($tab === 'sales') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Sales Report</a>
      <a href="<?= baseUrl('reports.php?tab=purchases&from_date=' . urlencode($fromDate) . '&to_date=' . urlencode($toDate)) ?>" class="btn <?= ($tab === 'purchases') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Purchases Report</a>
      <a href="<?= baseUrl('reports.php?tab=stock') ?>" class="btn <?= ($tab === 'stock') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Stock Report</a>
      <a href="<?= baseUrl('reports.php?tab=profit&from_date=' . urlencode($fromDate) . '&to_date=' . urlencode($toDate)) ?>" class="btn <?= ($tab === 'profit') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Profit Report</a>
      <a href="<?= baseUrl('reports.php?tab=customers') ?>" class="btn <?= ($tab === 'customers') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Customer Report</a>
      <a href="<?= baseUrl('reports.php?tab=suppliers') ?>" class="btn <?= ($tab === 'suppliers') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Supplier Report</a>
      <a href="<?= baseUrl('reports.php?tab=supplier_dues') ?>" class="btn <?= ($tab === 'supplier_dues') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Supplier Due Report</a>
      <a href="<?= baseUrl('reports.php?tab=expenses&from_date=' . urlencode($fromDate) . '&to_date=' . urlencode($toDate)) ?>" class="btn <?= ($tab === 'expenses') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Expense Report</a>
      <a href="<?= baseUrl('reports.php?tab=closing&from_date=' . urlencode($fromDate) . '&to_date=' . urlencode($toDate)) ?>" class="btn <?= ($tab === 'closing') ? 'btn-primary' : 'btn-secondary' ?> btn-sm">Daily Closing Report</a>
    </div>
  </div>
</div>

<!-- Header with Filter & Export Actions -->
<div class="no-print" style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 1rem; margin-bottom: 0.85rem;">
  <div>
    <h2 style="font-size: 1.25rem; font-weight: 700;"><?= htmlspecialchars($reportTitle) ?></h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">
      <?php if (in_array($tab, $periodTabs, true)): ?>
        Period: <strong><?= formatDate($fromDate) ?></strong> to <strong><?= formatDate($toDate) ?></strong>
      <?php else: ?>
        Live snapshot as of <strong><?= date('d M Y') ?></strong>
      <?php endif; ?>
    </p>
  </div>

  <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
    <?php if (in_array($tab, $periodTabs, true)): ?>
      <form method="GET" action="<?= baseUrl('reports.php') ?>" style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
        <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($fromDate) ?>" style="font-size: 0.8125rem; padding: 0.4rem 0.6rem;">
        <span style="color: var(--text-muted); font-size: 0.8125rem;">to</span>
        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($toDate) ?>" style="font-size: 0.8125rem; padding: 0.4rem 0.6rem;">
        <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
      </form>
    <?php endif; ?>

    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print Report</span>
    </button>

    <a id="btnReportPdf" href="<?= baseUrl('reports.php?' . http_build_query(array_merge($_GET, ['export' => 'pdf', 'paper' => $opts['paper'], 'density' => $opts['density']]))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>

    <a id="btnReportCsv" href="<?= baseUrl('reports.php?' . http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-primary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export CSV</span>
    </a>
  </div>
</div>

<!-- Adjustable Print / PDF Bar -->
<div class="export-adjust-bar no-print">
  <div class="export-adjust-grid">
    <div style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-muted);">
      Adjust Print &amp; Export Settings:
    </div>
    <div style="display: flex; gap: 0.45rem; align-items: center;">
      <label for="repPaper" style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted);">Orientation:</label>
      <select id="repPaper" class="form-control form-control-sm" style="width: auto; font-size: 0.8rem; padding: 0.25rem 0.5rem;">
        <option value="a4_p" <?= ($opts['paper'] === 'a4_p') ? 'selected' : '' ?>>A4 Portrait</option>
        <option value="a4_l" <?= ($opts['paper'] === 'a4_l') ? 'selected' : '' ?>>A4 Landscape</option>
      </select>
    </div>
    <div style="display: flex; gap: 0.45rem; align-items: center;">
      <label for="repDensity" style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted);">Spacing:</label>
      <select id="repDensity" class="form-control form-control-sm" style="width: auto; font-size: 0.8rem; padding: 0.25rem 0.5rem;">
        <option value="normal" <?= ($opts['density'] === 'normal') ? 'selected' : '' ?>>Standard</option>
        <option value="compact" <?= ($opts['density'] === 'compact') ? 'selected' : '' ?>>Compact</option>
      </select>
    </div>
    <div class="export-toggle-group">
      <label class="export-toggle-pill"><input type="checkbox" id="chkSummary" <?= $opts['show_summary'] ? 'checked' : '' ?>> Summary Cards</label>
      <label class="export-toggle-pill"><input type="checkbox" id="chkExtra" <?= $showExtra ? 'checked' : '' ?>> Extra Details / Profit / Contact</label>
    </div>
  </div>
</div>

<!-- ========================================== -->
<!-- 1. SALES REPORT VIEW -->
<!-- ========================================== -->
<?php if ($tab === 'sales'): ?>
  <div class="metrics-grid blk-summary <?= $opts['show_summary'] ? '' : 'is-hidden-col' ?>" style="margin-bottom: 1.25rem;">
    <div class="metric-card"><div class="metric-label">Invoices Count</div><div class="metric-value"><?= count($reportData) ?></div></div>
    <div class="metric-card"><div class="metric-label">Total Revenue</div><div class="metric-value" style="color: var(--primary);"><?= formatCurrency($sumRev) ?></div></div>
    <div class="metric-card"><div class="metric-label">Gross Profit</div><div class="metric-value" style="color: var(--success);"><?= formatCurrency($sumProfit) ?></div></div>
    <div class="metric-card"><div class="metric-label">GST Tax Collected</div><div class="metric-value"><?= formatCurrency($sumTax) ?></div></div>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Invoice #</th><th>Date</th><th>Customer</th>
            <th class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>">Phone</th>
            <th>Mode</th>
            <th class="text-right">Subtotal</th><th class="text-right">Discount</th><th class="text-right">GST</th><th class="text-right">Total</th>
            <th class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>">Profit</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($reportData)): ?><tr><td colspan="10" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">No sales found for this period.</td></tr><?php endif; ?>
          <?php foreach ($reportData as $row): ?>
            <tr>
              <td><a href="<?= baseUrl('invoice.php?id=' . $row['id']) ?>" style="font-family: monospace; font-weight: 700; color: var(--primary);"><?= htmlspecialchars($row['invoice_no']) ?></a></td>
              <td><?= formatDate($row['sale_date']) ?></td>
              <td><?= htmlspecialchars($row['customer_name'] ?: 'Walk-in Customer') ?></td>
              <td class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>" style="font-size: 0.8rem;"><?= htmlspecialchars($row['customer_phone'] ?: '-') ?></td>
              <td><span class="badge badge-secondary"><?= htmlspecialchars($row['payment_method']) ?></span></td>
              <td class="text-right"><?= formatCurrency($row['subtotal']) ?></td>
              <td class="text-right" style="color: var(--danger);"><?= ((float)$row['discount'] > 0) ? '- ' . formatCurrency($row['discount']) : '-' ?></td>
              <td class="text-right"><?= ((float)$row['tax'] > 0) ? '+ ' . formatCurrency($row['tax']) : '-' ?></td>
              <td class="text-right" style="font-weight: 700;"><?= formatCurrency($row['total_amount']) ?></td>
              <td class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>" style="color: var(--success); font-weight: 600;"><?= formatCurrency($row['profit_amount']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($reportData)): ?>
          <tfoot>
            <tr style="background: #f8fafc; font-weight: 700;">
              <td colspan="3">TOTAL (<?= count($reportData) ?> invoices)</td>
              <td class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"></td>
              <td></td>
              <td class="text-right"><?= formatCurrency($sumSub) ?></td>
              <td class="text-right" style="color: var(--danger);"><?= formatCurrency($sumDisc) ?></td>
              <td class="text-right"><?= formatCurrency($sumTax) ?></td>
              <td class="text-right"><?= formatCurrency($sumRev) ?></td>
              <td class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>" style="color: var(--success);"><?= formatCurrency($sumProfit) ?></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>

<!-- ========================================== -->
<!-- 1B. PURCHASES REPORT VIEW -->
<!-- ========================================== -->
<?php elseif ($tab === 'purchases'): ?>
  <div class="metrics-grid blk-summary <?= $opts['show_summary'] ? '' : 'is-hidden-col' ?>" style="margin-bottom: 1.25rem;">
    <div class="metric-card"><div class="metric-label">Purchase Orders</div><div class="metric-value"><?= count($reportData) ?></div></div>
    <div class="metric-card"><div class="metric-label">Total Purchased</div><div class="metric-value" style="color: var(--primary);"><?= formatCurrency($sumTotal) ?></div></div>
    <div class="metric-card"><div class="metric-label">Total Paid</div><div class="metric-value" style="color: var(--success);"><?= formatCurrency($sumPaid) ?></div></div>
    <div class="metric-card"><div class="metric-label">Outstanding Due</div><div class="metric-value" style="color: var(--danger);"><?= formatCurrency($sumDue) ?></div></div>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>PO / Bill #</th><th>Date</th><th>Supplier</th>
            <th class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>">Subtotal</th>
            <th class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>">Extra / Tax</th>
            <th class="text-right">Total Bill</th><th class="text-right">Paid</th><th class="text-right">Due</th><th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($reportData)): ?><tr><td colspan="9" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">No purchases found for this period.</td></tr><?php endif; ?>
          <?php foreach ($reportData as $row): ?>
            <tr>
              <td><a href="<?= baseUrl('purchase_view.php?id=' . $row['id']) ?>" style="font-family: monospace; font-weight: 700; color: var(--primary);"><?= htmlspecialchars($row['invoice_no']) ?></a></td>
              <td><?= formatDate($row['purchase_date']) ?></td>
              <td><?= htmlspecialchars($row['supplier_company'] ?: $row['supplier_name'] ?: 'Vendor') ?></td>
              <td class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"><?= formatCurrency($row['subtotal']) ?></td>
              <td class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"><?= formatCurrency((float)$row['additional_cost'] + (float)$row['tax_amount']) ?></td>
              <td class="text-right" style="font-weight: 700;"><?= formatCurrency($row['total_amount']) ?></td>
              <td class="text-right" style="color: var(--success);"><?= formatCurrency($row['paid_amount']) ?></td>
              <td class="text-right" style="color: <?= ((float)$row['due_amount'] > 0) ? 'var(--danger)' : 'inherit' ?>; font-weight: 600;"><?= formatCurrency($row['due_amount']) ?></td>
              <td><span class="badge badge-<?= ($row['payment_status'] === 'paid') ? 'success' : (($row['payment_status'] === 'partial') ? 'warning' : 'danger') ?>"><?= strtoupper(htmlspecialchars($row['payment_status'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($reportData)): ?>
          <tfoot>
            <tr style="background: #f8fafc; font-weight: 700;">
              <td colspan="3">TOTAL (<?= count($reportData) ?> orders)</td>
              <td class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"><?= formatCurrency($sumSub) ?></td>
              <td class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"><?= formatCurrency($sumExtra + $sumTax) ?></td>
              <td class="text-right"><?= formatCurrency($sumTotal) ?></td>
              <td class="text-right" style="color: var(--success);"><?= formatCurrency($sumPaid) ?></td>
              <td class="text-right" style="color: var(--danger);"><?= formatCurrency($sumDue) ?></td>
              <td></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>

<!-- ========================================== -->
<!-- 2. STOCK REPORT VIEW -->
<!-- ========================================== -->
<?php elseif ($tab === 'stock'): ?>
  <div class="metrics-grid blk-summary <?= $opts['show_summary'] ? '' : 'is-hidden-col' ?>" style="margin-bottom: 1.25rem;">
    <div class="metric-card"><div class="metric-label">Total SKUs</div><div class="metric-value"><?= count($reportData) ?></div></div>
    <div class="metric-card"><div class="metric-label">Physical Units</div><div class="metric-value"><?= number_format($sumStock) ?></div></div>
    <div class="metric-card"><div class="metric-label">Total Cost Valuation</div><div class="metric-value" style="color: var(--primary);"><?= formatCurrency($sumCostVal) ?></div><div class="metric-sub">Capital invested in stock</div></div>
    <div class="metric-card"><div class="metric-label">Total Retail Valuation</div><div class="metric-value" style="color: var(--success);"><?= formatCurrency($sumRetailVal) ?></div><div class="metric-sub">Potential selling revenue</div></div>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Product Name / SKU</th><th>Category</th><th>Unit</th>
            <th class="text-right">Cost Price</th><th class="text-right">Selling Price</th>
            <th class="text-center">Stock</th><th class="text-right">Cost Valuation</th>
            <th class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>">Retail Valuation</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($reportData as $row):
            $isOut = ($row['stock_quantity'] <= 0);
            $isLow = (!$isOut && $row['stock_quantity'] <= $row['min_stock']);
          ?>
            <tr>
              <td>
                <div style="font-weight: 600;"><?= htmlspecialchars($row['name']) ?></div>
                <div style="font-size: 0.75rem; color: var(--text-muted); font-family: monospace;"><?= htmlspecialchars($row['sku']) ?></div>
              </td>
              <td><?= htmlspecialchars($row['category_name'] ?: 'None') ?></td>
              <td><?= htmlspecialchars($row['unit']) ?></td>
              <td class="text-right"><?= formatCurrency($row['purchase_price']) ?></td>
              <td class="text-right"><?= formatCurrency($row['selling_price']) ?></td>
              <td class="text-center" style="font-weight: 700; color: <?= $isOut ? 'var(--danger)' : ($isLow ? 'var(--warning-text)' : 'inherit') ?>;">
                <?= formatQty($row['stock_quantity'], $row['unit']) ?>
              </td>
              <td class="text-right" style="font-weight: 600;"><?= formatCurrency($row['cost_valuation']) ?></td>
              <td class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>" style="color: var(--success);"><?= formatCurrency($row['retail_valuation']) ?></td>
              <td>
                <?php if ($isOut): ?><span class="badge badge-danger">Out of Stock</span>
                <?php elseif ($isLow): ?><span class="badge badge-warning">Low Stock</span>
                <?php else: ?><span class="badge badge-success">In Stock</span><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($reportData)): ?>
          <tfoot>
            <tr style="background: #f8fafc; font-weight: 700;">
              <td colspan="5">TOTAL (<?= count($reportData) ?> SKUs)</td>
              <td class="text-center"><?= formatQty($sumStock) ?></td>
              <td class="text-right"><?= formatCurrency($sumCostVal) ?></td>
              <td class="text-right col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>" style="color: var(--success);"><?= formatCurrency($sumRetailVal) ?></td>
              <td></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>

<!-- ========================================== -->
<!-- 3. PROFIT REPORT VIEW (P&L STATEMENT) -->
<!-- ========================================== -->
<?php elseif ($tab === 'profit'): ?>
  <div class="metrics-grid blk-summary <?= $opts['show_summary'] ? '' : 'is-hidden-col' ?>" style="margin-bottom: 1.5rem;">
    <div class="metric-card"><div class="metric-label">Net Sales Revenue</div><div class="metric-value"><?= formatCurrency($netRevenue) ?></div><div class="metric-sub">After discounts &amp; excluding GST</div></div>
    <div class="metric-card"><div class="metric-label">Cost of Goods Sold (COGS)</div><div class="metric-value" style="color: var(--secondary);"><?= formatCurrency($cogs) ?></div><div class="metric-sub">Direct inventory purchase cost</div></div>
    <div class="metric-card"><div class="metric-label">Gross Profit</div><div class="metric-value" style="color: var(--success);"><?= formatCurrency($grossProfit) ?></div><div class="metric-sub">Revenue minus COGS</div></div>
    <div class="metric-card"><div class="metric-label">Net Profit Margin</div><div class="metric-value" style="color: <?= ($netProfit >= 0) ? 'var(--success)' : 'var(--danger)' ?>;"><?= $profitMargin ?>%</div><div class="metric-sub">Net Profit / Revenue</div></div>
  </div>

  <div class="card" style="max-width: 780px; margin: 0 auto;">
    <div class="card-header"><div class="card-title">Profit &amp; Loss Financial Statement</div></div>
    <div class="card-body">
      <h3 style="font-size: 0.9375rem; font-weight: 700; text-transform: uppercase; color: var(--text-muted); margin-bottom: 0.5rem; letter-spacing: 0.05em;">
        Trading Revenue &amp; Cost
      </h3>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);"><span>Gross Counter Sales Subtotal</span><span><?= formatCurrency($profitSales['total_subtotal']) ?></span></div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color); color: var(--danger);"><span>Less: Customer Discounts Allowed</span><span>- <?= formatCurrency($profitSales['total_discount']) ?></span></div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color); font-weight: 600;"><span>Net Sales Revenue (Excluding Tax)</span><span><?= formatCurrency($netRevenue) ?></span></div>
      <div class="summary-row" style="border-bottom: 2px solid var(--border-color); color: var(--secondary);"><span>Less: Cost of Products Sold (COGS)</span><span>- <?= formatCurrency($cogs) ?></span></div>
      <div class="summary-row total" style="margin-bottom: 1.5rem;"><span style="font-size: 1.1rem; color: var(--text-main);">Gross Profit</span><span style="color: var(--success); font-size: 1.25rem;"><?= formatCurrency($grossProfit) ?></span></div>

      <h3 style="font-size: 0.9375rem; font-weight: 700; text-transform: uppercase; color: var(--text-muted); margin-bottom: 0.5rem; letter-spacing: 0.05em;">
        Operating Overhead Expenses
      </h3>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);"><span>Shop Premise Rent</span><span><?= formatCurrency($profitExpenses['rent']) ?></span></div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);"><span>Electricity &amp; Utilities</span><span><?= formatCurrency($profitExpenses['electricity']) ?></span></div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);"><span>Staff Salaries &amp; Payroll</span><span><?= formatCurrency($profitExpenses['salaries']) ?></span></div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);"><span>Freight &amp; Transport</span><span><?= formatCurrency($profitExpenses['transport']) ?></span></div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);"><span>Repairs &amp; Maintenance</span><span><?= formatCurrency($profitExpenses['maintenance']) ?></span></div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);"><span>Other General Admin Expenses</span><span><?= formatCurrency($profitExpenses['other']) ?></span></div>
      <div class="summary-row" style="border-bottom: 2px solid var(--border-color); font-weight: 600; color: var(--danger);"><span>Total Operating Expenses</span><span>- <?= formatCurrency($operatingExpenses) ?></span></div>

      <div class="summary-row total" style="background: #f8fafc; padding: 1rem; border-radius: var(--radius-sm); margin-top: 1rem;">
        <span style="font-size: 1.25rem; color: var(--text-main);">Net Business Profit</span>
        <span style="font-size: 1.5rem; font-weight: 800; color: <?= ($netProfit >= 0) ? 'var(--success)' : 'var(--danger)' ?>;"><?= formatCurrency($netProfit) ?></span>
      </div>

      <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 1rem; text-align: center;">
        * Direct supplier purchases and payments are inventory capital conversions reflected in COGS when goods are sold, not double-counted as operating expenses.
      </div>
    </div>
  </div>

<!-- ========================================== -->
<!-- 4. CUSTOMER REPORT VIEW -->
<!-- ========================================== -->
<?php elseif ($tab === 'customers'): ?>
  <div class="card">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Customer Name</th><th>Phone</th>
            <th class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>">Email</th>
            <th class="text-center">Orders</th><th class="text-right">Total Spent</th>
            <th class="text-right">Total Discounts</th><th>Last Order</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($reportData)): ?><tr><td colspan="7" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">No customers found.</td></tr><?php endif; ?>
          <?php foreach ($reportData as $row): ?>
            <tr>
              <td><a href="<?= baseUrl('customer_history.php?id=' . $row['id']) ?>" style="font-weight: 700; color: var(--primary);"><?= htmlspecialchars($row['name']) ?></a></td>
              <td style="font-family: monospace;"><?= htmlspecialchars($row['phone']) ?></td>
              <td class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"><?= htmlspecialchars($row['email'] ?: '-') ?></td>
              <td class="text-center"><span class="badge badge-secondary"><?= (int)$row['total_orders'] ?></span></td>
              <td class="text-right" style="font-weight: 700;"><?= formatCurrency($row['total_spent']) ?></td>
              <td class="text-right" style="color: var(--danger);"><?= formatCurrency($row['total_discounts']) ?></td>
              <td><?= formatDate($row['last_order_date']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($reportData)): ?>
          <tfoot>
            <tr style="background: #f8fafc; font-weight: 700;">
              <td colspan="2">TOTAL (<?= count($reportData) ?> customers)</td>
              <td class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"></td>
              <td class="text-center"><?= $sumOrders ?></td>
              <td class="text-right"><?= formatCurrency($sumSpent) ?></td>
              <td class="text-right" style="color: var(--danger);"><?= formatCurrency($sumDisc) ?></td>
              <td></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>

<!-- ========================================== -->
<!-- 5. SUPPLIER REPORT VIEW -->
<!-- ========================================== -->
<?php elseif ($tab === 'suppliers'): ?>
  <div class="card">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Company / Contact</th><th>Phone</th>
            <th class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>">Email</th>
            <th class="text-center">Orders</th><th class="text-right">Purchased</th>
            <th class="text-right">Paid</th><th class="text-right">Outstanding Due</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($reportData)): ?><tr><td colspan="7" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">No suppliers found.</td></tr><?php endif; ?>
          <?php foreach ($reportData as $row): ?>
            <tr>
              <td>
                <div style="font-weight: 700;"><?= htmlspecialchars($row['company'] ?: $row['name']) ?></div>
                <div style="font-size: 0.75rem; color: var(--text-muted);"><?= htmlspecialchars($row['name']) ?></div>
              </td>
              <td><?= htmlspecialchars($row['phone'] ?: '-') ?></td>
              <td class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"><?= htmlspecialchars($row['email'] ?: '-') ?></td>
              <td class="text-center"><span class="badge badge-secondary"><?= (int)$row['total_orders'] ?></span></td>
              <td class="text-right"><?= formatCurrency($row['total_purchased']) ?></td>
              <td class="text-right" style="color: var(--success);"><?= formatCurrency($row['total_paid']) ?></td>
              <td class="text-right" style="font-weight: 700; color: <?= ((float)$row['total_due'] > 0) ? 'var(--danger)' : 'inherit' ?>;">
                <?= formatCurrency($row['total_due']) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($reportData)): ?>
          <tfoot>
            <tr style="background: #f8fafc; font-weight: 700;">
              <td colspan="2">TOTAL (<?= count($reportData) ?> suppliers)</td>
              <td class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"></td>
              <td class="text-center"><?= $sumOrders ?></td>
              <td class="text-right"><?= formatCurrency($sumPurch) ?></td>
              <td class="text-right" style="color: var(--success);"><?= formatCurrency($sumPaid) ?></td>
              <td class="text-right" style="color: var(--danger);"><?= formatCurrency($sumDue) ?></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>

<!-- ========================================== -->
<!-- 6. SUPPLIER DUE REPORT VIEW -->
<!-- ========================================== -->
<?php elseif ($tab === 'supplier_dues'): ?>
  <div class="alert alert-danger blk-summary <?= $opts['show_summary'] ? '' : 'is-hidden-col' ?>" style="margin-bottom: 1.25rem;">
    <strong>Total Outstanding Vendor Dues: <?= formatCurrency($sumDue) ?></strong> across <?= count($reportData) ?> pending purchase invoice(s).
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>PO / Bill #</th><th>Supplier</th><th>Purchase Date</th>
            <th class="text-right">Total Bill</th><th class="text-right">Paid</th><th class="text-right">Due Amount</th>
            <th>Due Date</th><th>Reminder Status</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($reportData)): ?><tr><td colspan="8" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">No outstanding supplier dues!</td></tr><?php endif; ?>
          <?php foreach ($reportData as $row):
            $days = (int)($row['days_until_due'] ?? 0);
          ?>
            <tr>
              <td><a href="<?= baseUrl('purchase_view.php?id=' . $row['id']) ?>" style="font-family: monospace; font-weight: 700; color: var(--primary);"><?= htmlspecialchars($row['invoice_no']) ?></a></td>
              <td>
                <div style="font-weight: 600;"><?= htmlspecialchars($row['supplier_company'] ?: $row['supplier_name']) ?></div>
                <div class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>" style="font-size: 0.75rem; color: var(--text-muted);"><?= htmlspecialchars($row['supplier_phone'] ?: '') ?></div>
              </td>
              <td><?= formatDate($row['purchase_date']) ?></td>
              <td class="text-right"><?= formatCurrency($row['total_amount']) ?></td>
              <td class="text-right" style="color: var(--success);"><?= formatCurrency($row['paid_amount']) ?></td>
              <td class="text-right" style="font-weight: 700; color: var(--danger);"><?= formatCurrency($row['due_amount']) ?></td>
              <td><?= formatDate($row['due_date']) ?></td>
              <td>
                <?php if ($days < 0): ?><span class="badge badge-danger">Overdue by <?= abs($days) ?>d</span>
                <?php elseif ($days === 0): ?><span class="badge badge-warning">Due Today!</span>
                <?php else: ?><span class="badge badge-info">Due in <?= $days ?>d</span><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($reportData)): ?>
          <tfoot>
            <tr style="background: #f8fafc; font-weight: 700;">
              <td colspan="3">TOTAL (<?= count($reportData) ?> pending)</td>
              <td class="text-right"><?= formatCurrency($sumBill) ?></td>
              <td class="text-right" style="color: var(--success);"><?= formatCurrency($sumPaid) ?></td>
              <td class="text-right" style="color: var(--danger);"><?= formatCurrency($sumDue) ?></td>
              <td colspan="2"></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>

<!-- ========================================== -->
<!-- 7. EXPENSE REPORT VIEW -->
<!-- ========================================== -->
<?php elseif ($tab === 'expenses'): ?>
  <div class="blk-summary <?= $opts['show_summary'] ? '' : 'is-hidden-col' ?>" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-bottom: 1.25rem;">
    <?php foreach ($categoryBreakdown as $cb): ?>
      <div class="metric-card">
        <div class="metric-label"><?= htmlspecialchars($cb['category']) ?></div>
        <div class="metric-value"><?= formatCurrency($cb['total']) ?></div>
        <div class="metric-sub"><?= $cb['count'] ?> entry(ies)</div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Date</th><th>Category</th><th>Description</th><th>Payment Mode</th>
            <th class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>">Notes</th>
            <th class="text-right">Amount</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($reportData)): ?><tr><td colspan="6" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">No expenses found for this period.</td></tr><?php endif; ?>
          <?php foreach ($reportData as $row): ?>
            <tr>
              <td><?= formatDate($row['expense_date']) ?></td>
              <td><span class="badge badge-secondary"><?= htmlspecialchars($row['category']) ?></span></td>
              <td style="font-weight: 600;"><?= htmlspecialchars($row['title']) ?></td>
              <td><?= htmlspecialchars($row['payment_method']) ?></td>
              <td class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>" style="color: var(--text-muted); font-size: 0.8rem;"><?= htmlspecialchars($row['notes'] ?: '-') ?></td>
              <td class="text-right" style="font-weight: 700; color: var(--danger);"><?= formatCurrency($row['amount']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($reportData)): ?>
          <tfoot>
            <tr style="background: #f8fafc; font-weight: 700;">
              <td colspan="4">TOTAL (<?= count($reportData) ?> expenses)</td>
              <td class="col-extra <?= $showExtra ? '' : 'is-hidden-col' ?>"></td>
              <td class="text-right" style="color: var(--danger);"><?= formatCurrency($sumEx) ?></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>

<!-- ========================================== -->
<!-- 8. DAILY CLOSING REPORT VIEW -->
<!-- ========================================== -->
<?php elseif ($tab === 'closing'): ?>
  <div class="card">
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Closing Date</th>
            <th class="text-right">Total Sales</th>
            <th class="text-right">Cash In</th>
            <th class="text-right">Digital (UPI/Card)</th>
            <th class="text-right">Expenses Out</th>
            <th class="text-right">Supplier Cash</th>
            <th class="text-right">Closing Cash</th>
            <th>Closed By</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($reportData)): ?><tr><td colspan="8" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">No daily closings recorded for this period.</td></tr><?php endif; ?>
          <?php foreach ($reportData as $row): ?>
            <tr>
              <td><a href="<?= baseUrl('daily_closing.php?date=' . $row['closing_date']) ?>" style="font-weight: 700; color: var(--primary);"><?= formatDate($row['closing_date']) ?></a></td>
              <td class="text-right" style="font-weight: 600;"><?= formatCurrency($row['total_sales']) ?></td>
              <td class="text-right"><?= formatCurrency($row['cash_sales']) ?></td>
              <td class="text-right"><?= formatCurrency($row['upi_sales'] + $row['card_sales']) ?></td>
              <td class="text-right" style="color: var(--danger);"><?= formatCurrency($row['total_expenses']) ?></td>
              <td class="text-right" style="color: var(--warning-text);"><?= formatCurrency($row['supplier_payments']) ?></td>
              <td class="text-right" style="font-weight: 700; color: var(--primary);"><?= formatCurrency($row['closing_balance']) ?></td>
              <td><?= htmlspecialchars($row['closed_by']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($reportData)): ?>
          <tfoot>
            <tr style="background: #f8fafc; font-weight: 700;">
              <td>TOTAL (<?= count($reportData) ?> days)</td>
              <td class="text-right"><?= formatCurrency($sumSales) ?></td>
              <td class="text-right"><?= formatCurrency($sumCash) ?></td>
              <td class="text-right"><?= formatCurrency($sumDig) ?></td>
              <td class="text-right" style="color: var(--danger);"><?= formatCurrency($sumExp) ?></td>
              <td class="text-right" style="color: var(--warning-text);"><?= formatCurrency($sumSup) ?></td>
              <td colspan="2"></td>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const baseUrl = <?= json_encode(baseUrl('reports.php')) ?>;
  const tab = <?= json_encode($tab) ?>;
  const fromDate = <?= json_encode($fromDate) ?>;
  const toDate = <?= json_encode($toDate) ?>;

  const repPaper = document.getElementById('repPaper');
  const repDensity = document.getElementById('repDensity');
  const chkSummary = document.getElementById('chkSummary');
  const chkExtra = document.getElementById('chkExtra');
  const btnPdf = document.getElementById('btnReportPdf');
  const btnCsv = document.getElementById('btnReportCsv');
  const pageStyleEl = document.getElementById('dynamicPrintPageStyle');

  function syncReportControls() {
    document.body.classList.toggle('print-compact', repDensity.value === 'compact');
    pageStyleEl.textContent = (repPaper.value === 'a4_l')
      ? '@media print { @page { size: A4 landscape; margin: 9mm; } }'
      : '@media print { @page { size: A4 portrait; margin: 10mm; } }';

    document.querySelectorAll('.blk-summary').forEach(el => el.classList.toggle('is-hidden-col', !chkSummary.checked));
    document.querySelectorAll('.col-extra').forEach(el => el.classList.toggle('is-hidden-col', !chkExtra.checked));

    const params = new URLSearchParams();
    params.set('tab', tab);
    params.set('from_date', fromDate);
    params.set('to_date', toDate);
    params.set('paper', repPaper.value);
    params.set('density', repDensity.value);
    params.set('show_summary', chkSummary.checked ? '1' : '0');
    params.set('show_extra', chkExtra.checked ? '1' : '0');

    const pdfP = new URLSearchParams(params.toString());
    pdfP.set('export', 'pdf');
    btnPdf.href = baseUrl + '?' + pdfP.toString();

    const csvP = new URLSearchParams(params.toString());
    csvP.set('export', 'csv');
    btnCsv.href = baseUrl + '?' + csvP.toString();
  }

  repPaper.addEventListener('change', syncReportControls);
  repDensity.addEventListener('change', syncReportControls);
  chkSummary.addEventListener('change', syncReportControls);
  chkExtra.addEventListener('change', syncReportControls);
  syncReportControls();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
