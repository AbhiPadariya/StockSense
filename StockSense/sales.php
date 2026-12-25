<?php
// sales.php - Sales Invoices Listing & Filter Hub

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Sales & Invoices';

$search = trim($_GET['search'] ?? '');
$method = trim($_GET['method'] ?? '');
$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');

$query = "SELECT 
    s.*,
    c.name as customer_name,
    c.phone as customer_phone,
    COUNT(si.id) as item_count
FROM sales s
LEFT JOIN customers c ON s.customer_id = c.id
LEFT JOIN sale_items si ON s.id = si.sale_id
WHERE s.business_id = ?";

$params = [$businessId];

if ($search !== '') {
    $query .= " AND (s.invoice_no LIKE ? OR c.name LIKE ? OR c.phone LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($method !== '') {
    $query .= " AND s.payment_method = ?";
    $params[] = $method;
}

if ($fromDate !== '') {
    $query .= " AND s.sale_date >= ?";
    $params[] = $fromDate;
}

if ($toDate !== '') {
    $query .= " AND s.sale_date <= ?";
    $params[] = $toDate;
}

$query .= " GROUP BY s.id ORDER BY s.id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$sales = $stmt->fetchAll();

// Totals for the current filtered list
$totalFilteredRevenue = 0.0;
$totalFilteredProfit = 0.0;
$totalFilteredTax = 0.0;
$totalFilteredDiscount = 0.0;
foreach ($sales as $s) {
    $totalFilteredRevenue += (float)$s['total_amount'];
    $totalFilteredProfit += (float)$s['profit_amount'];
    $totalFilteredTax += (float)$s['tax'];
    $totalFilteredDiscount += (float)$s['discount'];
}

$exportMode = $_GET['export'] ?? '';
$metaRows = [
    ['Report', 'Sales & Customer Invoices'],
    ['Store', $currentBusiness['name'] ?: APP_NAME],
    ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
    ['Generated On', date('d M Y, h:i A')],
    ['Total Invoices', count($sales)]
];

// Summary CSV Export
if ($exportMode === 'csv') {
    $rows = [];
    $sumSub = 0.0;
    foreach ($sales as $s) {
        $sumSub += (float)$s['subtotal'];
        $rows[] = [
            $s['invoice_no'],
            formatDate($s['sale_date']),
            $s['customer_name'] ?: 'Walk-in Customer',
            $s['customer_phone'] ?: '',
            (int)$s['item_count'],
            $s['payment_method'],
            number_format((float)$s['subtotal'], 2, '.', ''),
            number_format((float)$s['discount'], 2, '.', ''),
            number_format((float)$s['tax'], 2, '.', ''),
            number_format((float)$s['total_amount'], 2, '.', ''),
            number_format((float)$s['profit_amount'], 2, '.', '')
        ];
    }
    $totals = [
        'TOTAL (' . count($sales) . ')', '', '', '', '', '',
        number_format($sumSub, 2, '.', ''),
        number_format($totalFilteredDiscount, 2, '.', ''),
        number_format($totalFilteredTax, 2, '.', ''),
        number_format($totalFilteredRevenue, 2, '.', ''),
        number_format($totalFilteredProfit, 2, '.', '')
    ];
    exportStructuredCsv(
        'StockSense_Sales_' . date('Ymd_His') . '.csv',
        ['Invoice No', 'Date', 'Customer Name', 'Phone', 'Item Lines', 'Payment Method', 'Subtotal', 'Discount', 'GST Tax', 'Total Amount', 'Gross Profit'],
        $rows,
        $metaRows,
        [$totals]
    );
}

// Itemized Sale Lines CSV Export
if ($exportMode === 'csv_items') {
    $saleIds = array_column($sales, 'id');
    $saleMap = [];
    foreach ($sales as $s) {
        $saleMap[(int)$s['id']] = $s;
    }
    $itemRows = [];
    $sumLineTotal = 0.0;
    if (!empty($saleIds)) {
        $inClause = implode(',', array_map('intval', $saleIds));
        $stmtItems = $pdo->query("SELECT si.*, p.sku as product_sku
            FROM sale_items si
            LEFT JOIN products p ON si.product_id = p.id
            WHERE si.sale_id IN ($inClause)
            ORDER BY si.sale_id DESC, si.id ASC");
        while ($it = $stmtItems->fetch()) {
            $inv = $saleMap[(int)$it['sale_id']] ?? [];
            $sub = (float)$it['subtotal'];
            $sumLineTotal += $sub;
            $itemRows[] = [
                $inv['invoice_no'] ?? '',
                formatDate($inv['sale_date'] ?? ''),
                $inv['customer_name'] ?: 'Walk-in Customer',
                $inv['customer_phone'] ?? '',
                $it['product_name'],
                $it['product_sku'] ?: '-',
                number_format((float)$it['quantity'], 2, '.', ''),
                $it['unit'],
                number_format((float)$it['unit_price'], 2, '.', ''),
                number_format($sub, 2, '.', ''),
                $inv['payment_method'] ?? ''
            ];
        }
    }
    exportStructuredCsv(
        'StockSense_Sale_Items_' . date('Ymd_His') . '.csv',
        ['Invoice No', 'Sale Date', 'Customer Name', 'Phone', 'Product Name', 'SKU', 'Quantity', 'Unit', 'Unit Price', 'Line Total', 'Payment Mode'],
        $itemRows,
        $metaRows,
        [['TOTAL ITEMS (' . count($itemRows) . ')', '', '', '', '', '', '', '', '', number_format($sumLineTotal, 2, '.', ''), '']]
    );
}

// PDF Export
if ($exportMode === 'pdf') {
    $opts = parsePdfExportOptions(['paper' => 'a4_l', 'density' => 'normal', 'show_summary' => '1']);
    $cols = [
        ['label' => 'Invoice #', 'weight' => 14, 'align' => 'L'],
        ['label' => 'Date', 'weight' => 11, 'align' => 'L'],
        ['label' => 'Customer', 'weight' => 21, 'align' => 'L'],
        ['label' => 'Items', 'weight' => 7, 'align' => 'C'],
        ['label' => 'Mode', 'weight' => 9, 'align' => 'C'],
        ['label' => 'Discount', 'weight' => 11, 'align' => 'R'],
        ['label' => 'GST', 'weight' => 10, 'align' => 'R'],
        ['label' => 'Total', 'weight' => 13, 'align' => 'R'],
        ['label' => 'Profit', 'weight' => 12, 'align' => 'R'],
    ];
    $pdfRows = [];
    foreach ($sales as $s) {
        $pdfRows[] = [
            $s['invoice_no'],
            formatDate($s['sale_date']),
            ($s['customer_name'] ?: 'Walk-in Customer') . ($s['customer_phone'] ? ' (' . $s['customer_phone'] . ')' : ''),
            (string)(int)$s['item_count'],
            $s['payment_method'],
            pdfCurrency($s['discount'], $currentBusiness),
            pdfCurrency($s['tax'], $currentBusiness),
            pdfCurrency($s['total_amount'], $currentBusiness),
            pdfCurrency($s['profit_amount'], $currentBusiness)
        ];
    }
    $tRow = ['TOTAL (' . count($sales) . ')', '', '', '', '', pdfCurrency($totalFilteredDiscount, $currentBusiness), pdfCurrency($totalFilteredTax, $currentBusiness), pdfCurrency($totalFilteredRevenue, $currentBusiness), pdfCurrency($totalFilteredProfit, $currentBusiness)];
    exportReportPdf($currentBusiness, 'Sales & Invoices Ledger', 'Customer Tax Invoices Summary', [
        ['label' => 'Invoices', 'value' => (string)count($sales)],
        ['label' => 'Total Revenue', 'value' => pdfCurrency($totalFilteredRevenue, $currentBusiness)],
        ['label' => 'Gross Profit', 'value' => pdfCurrency($totalFilteredProfit, $currentBusiness)],
        ['label' => 'GST Collected', 'value' => pdfCurrency($totalFilteredTax, $currentBusiness)],
    ], $cols, $pdfRows, $opts, $tRow, 'StockSense_Sales_' . date('Ymd_His') . '.pdf');
}

require_once __DIR__ . '/includes/header.php';
?>

<style>@media print { @page { size: A4 landscape; margin: 9mm; } }</style>

<div class="print-only-header">
  <div style="display: flex; justify-content: space-between; align-items: flex-start;">
    <div>
      <div style="font-size: 16pt; font-weight: 800; color: #2563eb;"><?= htmlspecialchars($currentBusiness['name'] ?: APP_NAME) ?></div>
      <div style="font-size: 8.5pt; color: #475569;"><?= htmlspecialchars($currentBusiness['address'] ?? '') ?> <?= !empty($currentBusiness['gstin']) ? ' | GSTIN: ' . htmlspecialchars($currentBusiness['gstin']) : '' ?></div>
    </div>
    <div style="text-align: right;">
      <div style="font-size: 13pt; font-weight: 800;">SALES &amp; INVOICES LEDGER</div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<div class="no-print" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.2rem; font-weight: 700;">Sales Invoices History</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">View, print, search, and export all generated customer tax invoices.</p>
  </div>
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print</span>
    </button>
    <a href="<?= baseUrl('sales.php?' . http_build_query(array_merge($_GET, ['export' => 'pdf']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>
    <a href="<?= baseUrl('sales.php?' . http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export CSV</span>
    </a>
    <a href="<?= baseUrl('sales.php?' . http_build_query(array_merge($_GET, ['export' => 'csv_items']))) ?>" class="btn btn-secondary btn-sm" title="Export full sold line-items CSV">
      <span>Items CSV</span>
    </a>
    <a href="<?= baseUrl('sale_new.php') ?>" class="btn btn-primary btn-sm">
      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
      <span>New Sale</span>
    </a>
  </div>
</div>

<!-- Summary Row -->
<div class="metrics-grid" style="margin-bottom: 1.25rem;">
  <div class="metric-card">
    <div class="metric-label">Invoices Count</div>
    <div class="metric-value"><?= count($sales) ?></div>
  </div>
  <div class="metric-card">
    <div class="metric-label">Total Revenue</div>
    <div class="metric-value" style="color: var(--primary);"><?= formatCurrency($totalFilteredRevenue) ?></div>
  </div>
  <div class="metric-card">
    <div class="metric-label">Total Gross Profit</div>
    <div class="metric-value" style="color: var(--success);"><?= formatCurrency($totalFilteredProfit) ?></div>
  </div>
  <div class="metric-card">
    <div class="metric-label">Total GST Collected</div>
    <div class="metric-value"><?= formatCurrency($totalFilteredTax) ?></div>
  </div>
</div>

<!-- Filter Bar -->
<div class="card no-print" style="margin-bottom: 1.25rem;">
  <div class="card-body" style="padding: 1rem;">
    <form method="GET" action="<?= baseUrl('sales.php') ?>" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: flex-end;">
      
      <div style="flex: 2; min-width: 200px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Search Invoice / Customer</label>
        <div class="search-input-wrapper">
          <svg class="search-icon" width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
          <input type="text" name="search" class="form-control" placeholder="Invoice #, Customer name, phone..." value="<?= htmlspecialchars($search) ?>">
        </div>
      </div>

      <div style="flex: 1; min-width: 140px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Payment Method</label>
        <select name="method" class="form-control">
          <option value="">All Methods</option>
          <?php foreach (getSupportedPaymentMethods() as $m): ?>
            <option value="<?= $m ?>" <?= ($method === $m) ? 'selected' : '' ?>><?= $m ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="flex: 1; min-width: 130px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">From Date</label>
        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($fromDate) ?>">
      </div>

      <div style="flex: 1; min-width: 130px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">To Date</label>
        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($toDate) ?>">
      </div>

      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-primary">Filter</button>
        <?php if ($search || $method || $fromDate || $toDate): ?>
          <a href="<?= baseUrl('sales.php') ?>" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Sales Table -->
<div class="card">
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Invoice #</th>
          <th>Date</th>
          <th>Customer</th>
          <th class="text-center">Items</th>
          <th>Method</th>
          <th class="text-right">Discount</th>
          <th class="text-right">GST</th>
          <th class="text-right">Total Amount</th>
          <th class="text-right no-print">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($sales)): ?>
          <tr>
            <td colspan="9" class="text-center" style="padding: 3rem; color: var(--text-muted);">
              No invoices found matching current criteria.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($sales as $s): ?>
            <tr>
              <td>
                <a href="<?= baseUrl('invoice.php?id=' . $s['id']) ?>" style="font-weight: 700; font-family: monospace; color: var(--primary); text-decoration: none;">
                  <?= htmlspecialchars($s['invoice_no']) ?>
                </a>
              </td>
              <td><?= formatDate($s['sale_date']) ?></td>
              <td>
                <div style="font-weight: 600;"><?= htmlspecialchars($s['customer_name'] ?: 'Walk-in Customer') ?></div>
                <?php if ($s['customer_phone']): ?>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= htmlspecialchars($s['customer_phone']) ?></div>
                <?php endif; ?>
              </td>
              <td class="text-center">
                <span class="badge badge-secondary"><?= (int)$s['item_count'] ?> item(s)</span>
              </td>
              <td>
                <span class="badge badge-secondary"><?= htmlspecialchars($s['payment_method']) ?></span>
              </td>
              <td class="text-right" style="color: var(--danger);">
                <?= ((float)$s['discount'] > 0) ? '- ' . formatCurrency($s['discount']) : '-' ?>
              </td>
              <td class="text-right" style="color: var(--text-muted);">
                <?= ((float)$s['tax'] > 0) ? '+ ' . formatCurrency($s['tax']) : '-' ?>
              </td>
              <td class="text-right" style="font-weight: 700;">
                <?= formatCurrency($s['total_amount']) ?>
              </td>
              <td class="text-right no-print">
                <div style="display: inline-flex; gap: 0.35rem;">
                  <a href="<?= baseUrl('invoice.php?id=' . $s['id']) ?>" class="btn btn-secondary btn-sm" title="View &amp; Print Invoice">
                    View
                  </a>
                  <a href="<?= baseUrl('invoice.php?id=' . $s['id'] . '&export=pdf') ?>" class="btn btn-secondary btn-sm" title="Download PDF">
                    PDF
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($sales)): ?>
        <tfoot>
          <tr style="background: #f8fafc; font-weight: 700;">
            <td colspan="5">TOTAL (<?= count($sales) ?> invoice(s))</td>
            <td class="text-right" style="color: var(--danger);"><?= formatCurrency($totalFilteredDiscount) ?></td>
            <td class="text-right"><?= formatCurrency($totalFilteredTax) ?></td>
            <td class="text-right"><?= formatCurrency($totalFilteredRevenue) ?></td>
            <td class="no-print"></td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

