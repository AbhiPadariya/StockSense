<?php
// purchases.php - Purchases & Supplier Dues Ledger

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Purchases & Supplier Dues';

$filterSupplier = (int)($_GET['supplier_id'] ?? 0);
$filterStatus = trim($_GET['status'] ?? '');
$filterReminder = trim($_GET['reminder'] ?? '');
$search = trim($_GET['search'] ?? '');

// Fetch suppliers for filter dropdown
$stmtSups = $pdo->prepare("SELECT id, name, company FROM suppliers WHERE business_id = ? ORDER BY company ASC, name ASC");
$stmtSups->execute([$businessId]);
$suppliers = $stmtSups->fetchAll();

// Build query
$query = "SELECT 
    p.*,
    s.name as supplier_name,
    s.company as supplier_company,
    s.phone as supplier_phone,
    DATEDIFF(p.due_date, CURDATE()) as days_until_due
FROM purchases p
LEFT JOIN suppliers s ON p.supplier_id = s.id
WHERE p.business_id = ?";

$params = [$businessId];

if ($filterSupplier > 0) {
    $query .= " AND p.supplier_id = ?";
    $params[] = $filterSupplier;
}

if ($filterStatus !== '') {
    $query .= " AND p.payment_status = ?";
    $params[] = $filterStatus;
}

if ($filterReminder === 'overdue') {
    $query .= " AND p.due_amount > 0 AND p.due_date < CURDATE()";
} elseif ($filterReminder === 'today') {
    $query .= " AND p.due_amount > 0 AND p.due_date = CURDATE()";
} elseif ($filterReminder === 'upcoming') {
    $query .= " AND p.due_amount > 0 AND p.due_date > CURDATE()";
}

if ($search !== '') {
    $query .= " AND (p.invoice_no LIKE ? OR s.name LIKE ? OR s.company LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$query .= " ORDER BY p.due_date ASC, p.id DESC";

$stmtPurchases = $pdo->prepare($query);
$stmtPurchases->execute($params);
$purchases = $stmtPurchases->fetchAll();

// Aggregates
$totalPurchased = 0.0;
$totalPaid = 0.0;
$totalDue = 0.0;
$overdueCount = 0;
$dueTodayCount = 0;
$upcomingCount = 0;

foreach ($purchases as $p) {
    $totalPurchased += (float)$p['total_amount'];
    $totalPaid += (float)$p['paid_amount'];
    $totalDue += (float)$p['due_amount'];

    if ((float)$p['due_amount'] > 0) {
        $days = (int)($p['days_until_due'] ?? 0);
        if ($days < 0) $overdueCount++;
        elseif ($days === 0) $dueTodayCount++;
        else $upcomingCount++;
    }
}

$exportMode = $_GET['export'] ?? '';
$metaRows = [
    ['Report', 'Purchases & Supplier Dues Ledger'],
    ['Store', $currentBusiness['name'] ?: APP_NAME],
    ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
    ['Generated On', date('d M Y, h:i A')],
    ['Total Records', count($purchases)]
];

// Summary CSV Export
if ($exportMode === 'csv') {
    $rows = [];
    foreach ($purchases as $p) {
        $rows[] = [
            $p['invoice_no'],
            $p['supplier_company'] ?: $p['supplier_name'] ?: 'None',
            formatDate($p['purchase_date']),
            number_format((float)$p['subtotal'], 2, '.', ''),
            number_format((float)$p['additional_cost'], 2, '.', ''),
            number_format((float)$p['tax_amount'], 2, '.', ''),
            number_format((float)$p['total_amount'], 2, '.', ''),
            number_format((float)$p['paid_amount'], 2, '.', ''),
            number_format((float)$p['due_amount'], 2, '.', ''),
            $p['due_date'] ? formatDate($p['due_date']) : '-',
            strtoupper((string)$p['payment_status']),
            $p['payment_method']
        ];
    }
    $totals = [
        'TOTAL (' . count($purchases) . ' POs)', '', '', '', '', '',
        number_format($totalPurchased, 2, '.', ''),
        number_format($totalPaid, 2, '.', ''),
        number_format($totalDue, 2, '.', ''),
        '', '', ''
    ];
    exportStructuredCsv(
        'StockSense_Purchases_' . date('Ymd_His') . '.csv',
        ['PO / Invoice No', 'Supplier', 'Purchase Date', 'Subtotal', 'Extra Freight/Cost', 'Tax', 'Total Bill', 'Paid Amount', 'Due Amount', 'Due Date', 'Status', 'Payment Mode'],
        $rows,
        $metaRows,
        [$totals]
    );
}

// Detailed Itemized PO CSV Export
if ($exportMode === 'csv_items') {
    $poIds = array_column($purchases, 'id');
    $poMap = [];
    foreach ($purchases as $p) {
        $poMap[(int)$p['id']] = $p;
    }
    $itemRows = [];
    $sumLineSub = 0.0;
    if (!empty($poIds)) {
        $inClause = implode(',', array_map('intval', $poIds));
        $stmtItems = $pdo->query("SELECT 
            pi.*,
            COALESCE(pi.product_name, pr.name) as item_name,
            COALESCE(pi.unit, pr.unit, 'Piece') as item_unit,
            pr.sku as product_sku,
            c.name as category_name
        FROM purchase_items pi
        LEFT JOIN products pr ON pi.product_id = pr.id
        LEFT JOIN categories c ON pr.category_id = c.id
        WHERE pi.purchase_id IN ($inClause)
        ORDER BY pi.purchase_id DESC, pi.id ASC");
        while ($it = $stmtItems->fetch()) {
            $po = $poMap[(int)$it['purchase_id']] ?? [];
            $sub = (float)$it['subtotal'];
            $sumLineSub += $sub;
            $itemRows[] = [
                $po['invoice_no'] ?? '',
                formatDate($po['purchase_date'] ?? ''),
                $po['supplier_company'] ?? $po['supplier_name'] ?? '',
                $it['item_name'],
                $it['product_sku'] ?: '-',
                $it['category_name'] ?: '-',
                number_format((float)$it['quantity'], 2, '.', ''),
                $it['item_unit'],
                number_format((float)$it['unit_price'], 2, '.', ''),
                number_format((float)($it['allocated_cost'] ?? 0), 2, '.', ''),
                number_format((float)($it['landed_cost'] ?: $it['unit_price']), 2, '.', ''),
                number_format((float)($it['selling_price'] ?? 0), 2, '.', ''),
                number_format($sub, 2, '.', ''),
                strtoupper((string)($po['payment_status'] ?? ''))
            ];
        }
    }
    exportStructuredCsv(
        'StockSense_Purchase_Items_' . date('Ymd_His') . '.csv',
        ['PO / Invoice No', 'Purchase Date', 'Supplier', 'Product Name', 'SKU', 'Category', 'Quantity', 'Unit', 'Wholesale Rate', 'Allocated Extra', 'Landed Cost/Unit', 'Selling Price', 'Line Subtotal', 'PO Status'],
        $itemRows,
        $metaRows,
        [['TOTAL ITEMS (' . count($itemRows) . ')', '', '', '', '', '', '', '', '', '', '', '', number_format($sumLineSub, 2, '.', ''), '']]
    );
}

// PDF Ledger Export
if ($exportMode === 'pdf') {
    $opts = parsePdfExportOptions(['paper' => 'a4_l', 'density' => 'normal', 'show_summary' => '1']);
    $cols = [
        ['label' => 'PO / Bill #', 'weight' => 14, 'align' => 'L'],
        ['label' => 'Supplier', 'weight' => 23, 'align' => 'L'],
        ['label' => 'Date', 'weight' => 11, 'align' => 'L'],
        ['label' => 'Total Bill', 'weight' => 13, 'align' => 'R'],
        ['label' => 'Paid', 'weight' => 12, 'align' => 'R'],
        ['label' => 'Due Amount', 'weight' => 13, 'align' => 'R'],
        ['label' => 'Due Date', 'weight' => 11, 'align' => 'L'],
        ['label' => 'Status', 'weight' => 10, 'align' => 'C'],
    ];
    $pdfRows = [];
    foreach ($purchases as $p) {
        $pdfRows[] = [
            $p['invoice_no'],
            $p['supplier_company'] ?: $p['supplier_name'] ?: 'Vendor',
            formatDate($p['purchase_date']),
            pdfCurrency($p['total_amount'], $currentBusiness),
            pdfCurrency($p['paid_amount'], $currentBusiness),
            pdfCurrency($p['due_amount'], $currentBusiness),
            $p['due_date'] ? formatDate($p['due_date']) : '-',
            strtoupper((string)$p['payment_status'])
        ];
    }
    $tRow = ['TOTAL (' . count($purchases) . ')', '', '', pdfCurrency($totalPurchased, $currentBusiness), pdfCurrency($totalPaid, $currentBusiness), pdfCurrency($totalDue, $currentBusiness), '', ''];
    exportReportPdf($currentBusiness, 'Purchases & Supplier Dues Ledger', 'Supplier Purchase Bills & Payment Status', [
        ['label' => 'Total Purchased', 'value' => pdfCurrency($totalPurchased, $currentBusiness)],
        ['label' => 'Paid to Date', 'value' => pdfCurrency($totalPaid, $currentBusiness)],
        ['label' => 'Pending Dues', 'value' => pdfCurrency($totalDue, $currentBusiness)],
        ['label' => 'Overdue Bills', 'value' => (string)$overdueCount],
    ], $cols, $pdfRows, $opts, $tRow, 'StockSense_Purchases_' . date('Ymd_His') . '.pdf');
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
      <div style="font-size: 13pt; font-weight: 800;">PURCHASES &amp; SUPPLIER DUES LEDGER</div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<div class="no-print" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.2rem; font-weight: 700;">Purchases &amp; Supplier Dues</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">Track supplier purchase bills, payment settlements, and overdue reminders.</p>
  </div>
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print</span>
    </button>
    <a href="<?= baseUrl('purchases.php?' . http_build_query(array_merge($_GET, ['export' => 'pdf']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>
    <a href="<?= baseUrl('purchases.php?' . http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export CSV</span>
    </a>
    <a href="<?= baseUrl('purchases.php?' . http_build_query(array_merge($_GET, ['export' => 'csv_items']))) ?>" class="btn btn-secondary btn-sm" title="Export full itemized products across all filtered purchase orders">
      <span>Items CSV</span>
    </a>
    <a href="<?= baseUrl('supplier_payment.php') ?>" class="btn btn-success btn-sm">
      Record Supplier Payment
    </a>
    <a href="<?= baseUrl('purchase_new.php') ?>" class="btn btn-primary btn-sm">
      + New Purchase Bill
    </a>
  </div>
</div>

<!-- Metrics Cards -->
<div class="metrics-grid" style="margin-bottom: 1.25rem;">
  <div class="metric-card">
    <div class="metric-label">Total Purchased (Cost)</div>
    <div class="metric-value"><?= formatCurrency($totalPurchased) ?></div>
    <div class="metric-sub"><?= count($purchases) ?> order(s)</div>
  </div>

  <div class="metric-card">
    <div class="metric-label">Paid to Date</div>
    <div class="metric-value" style="color: var(--success);"><?= formatCurrency($totalPaid) ?></div>
    <div class="metric-sub">Cleared from cash/bank</div>
  </div>

  <div class="metric-card" style="<?= ($totalDue > 0) ? 'border-color: #fecaca; background: #fff5f5;' : '' ?>">
    <div class="metric-label" style="<?= ($totalDue > 0) ? 'color: var(--danger-text);' : '' ?>">Pending Dues</div>
    <div class="metric-value" style="color: var(--danger);"><?= formatCurrency($totalDue) ?></div>
    <div class="metric-sub">Across filtered purchases</div>
  </div>

  <div class="metric-card" style="<?= ($overdueCount > 0) ? 'border-color: #fca5a5; background: #fef2f2;' : '' ?>">
    <div class="metric-label" style="<?= ($overdueCount > 0) ? 'color: var(--danger-text);' : '' ?>">Overdue Invoices</div>
    <div class="metric-value" style="color: var(--danger);"><?= $overdueCount ?></div>
    <div class="metric-sub"><?= $dueTodayCount ?> due today &bull; <?= $upcomingCount ?> upcoming</div>
  </div>
</div>

<!-- Filters -->
<div class="card no-print" style="margin-bottom: 1.25rem;">
  <div class="card-body" style="padding: 1rem;">
    <form method="GET" action="<?= baseUrl('purchases.php') ?>" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: flex-end;">
      
      <div style="flex: 2; min-width: 200px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Search PO # / Supplier</label>
        <div class="search-input-wrapper">
          <svg class="search-icon" width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
          <input type="text" name="search" class="form-control" placeholder="PO number, supplier..." value="<?= htmlspecialchars($search) ?>">
        </div>
      </div>

      <div style="flex: 1; min-width: 150px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Supplier</label>
        <select name="supplier_id" class="form-control">
          <option value="">All Suppliers</option>
          <?php foreach ($suppliers as $sup): ?>
            <option value="<?= $sup['id'] ?>" <?= ($filterSupplier === (int)$sup['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($sup['company'] ?: $sup['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="flex: 1; min-width: 130px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Payment Status</label>
        <select name="status" class="form-control">
          <option value="">All Statuses</option>
          <option value="paid" <?= ($filterStatus === 'paid') ? 'selected' : '' ?>>Fully Paid</option>
          <option value="partial" <?= ($filterStatus === 'partial') ? 'selected' : '' ?>>Partial Paid</option>
          <option value="unpaid" <?= ($filterStatus === 'unpaid') ? 'selected' : '' ?>>Unpaid</option>
        </select>
      </div>

      <div style="flex: 1; min-width: 140px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Due Reminder</label>
        <select name="reminder" class="form-control">
          <option value="">All Reminders</option>
          <option value="overdue" <?= ($filterReminder === 'overdue') ? 'selected' : '' ?>>Overdue Dues</option>
          <option value="today" <?= ($filterReminder === 'today') ? 'selected' : '' ?>>Due Today</option>
          <option value="upcoming" <?= ($filterReminder === 'upcoming') ? 'selected' : '' ?>>Upcoming Dues</option>
        </select>
      </div>

      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-primary">Filter</button>
        <?php if ($search || $filterSupplier || $filterStatus || $filterReminder): ?>
          <a href="<?= baseUrl('purchases.php') ?>" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Purchases Table -->
<div class="card">
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>PO / Invoice #</th>
          <th>Supplier</th>
          <th>Purchase Date</th>
          <th class="text-right">Total Bill</th>
          <th class="text-right">Paid</th>
          <th class="text-right">Due Amount</th>
          <th>Due Date</th>
          <th>Status &amp; Reminder</th>
          <th class="text-right no-print">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($purchases)): ?>
          <tr>
            <td colspan="9" class="text-center" style="padding: 3rem; color: var(--text-muted);">
              No purchase orders found. Click <strong>+ New Purchase Bill</strong> to record your supplier purchases!
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($purchases as $p): 
            $due = (float)$p['due_amount'];
            $days = (int)($p['days_until_due'] ?? 0);
          ?>
            <tr>
              <td>
                <a href="<?= baseUrl('purchase_view.php?id=' . $p['id']) ?>" style="font-weight: 700; font-family: monospace; color: var(--primary); text-decoration: none;">
                  <?= htmlspecialchars($p['invoice_no']) ?>
                </a>
                <?php if ($p['notes']): ?>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= htmlspecialchars($p['notes']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <a href="<?= baseUrl('supplier_view.php?id=' . $p['supplier_id']) ?>" style="font-weight: 600; color: var(--text-main); text-decoration: none;">
                  <?= htmlspecialchars($p['supplier_company'] ?: $p['supplier_name'] ?: 'Unknown') ?>
                </a>
                <?php if ($p['supplier_phone']): ?>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= htmlspecialchars($p['supplier_phone']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= formatDate($p['purchase_date']) ?></td>
              <td class="text-right" style="font-weight: 600;">
                <?= formatCurrency($p['total_amount']) ?>
              </td>
              <td class="text-right" style="color: var(--success); font-weight: 500;">
                <?= formatCurrency($p['paid_amount']) ?>
              </td>
              <td class="text-right" style="font-weight: 700; color: <?= ($due > 0) ? 'var(--danger)' : 'inherit' ?>;">
                <?= ($due > 0) ? formatCurrency($due) : '-' ?>
              </td>
              <td>
                <?= $p['due_date'] ? formatDate($p['due_date']) : '-' ?>
              </td>
              <td>
                <?php if ($p['payment_status'] === 'paid'): ?>
                  <span class="badge badge-success">Paid</span>
                <?php elseif ($p['payment_status'] === 'partial'): ?>
                  <span class="badge badge-warning">Partial</span>
                <?php else: ?>
                  <span class="badge badge-danger">Unpaid</span>
                <?php endif; ?>

                <?php if ($due > 0 && $p['due_date']): ?>
                  <div style="margin-top: 3px;">
                    <?php if ($days < 0): ?>
                      <span class="badge badge-danger">Overdue <?= abs($days) ?>d</span>
                    <?php elseif ($days === 0): ?>
                      <span class="badge badge-warning">Due Today!</span>
                    <?php else: ?>
                      <span class="badge badge-info">Due in <?= $days ?>d</span>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
              </td>
              <td class="text-right no-print">
                <div style="display: inline-flex; gap: 0.35rem;">
                  <a href="<?= baseUrl('purchase_view.php?id=' . $p['id']) ?>" class="btn btn-secondary btn-sm" title="View &amp; Print PO Bill">
                    View
                  </a>
                  <a href="<?= baseUrl('purchase_view.php?id=' . $p['id'] . '&export=pdf') ?>" class="btn btn-secondary btn-sm" title="Download PO Bill PDF">
                    PDF
                  </a>
                  <?php if ($due > 0): ?>
                    <a href="<?= baseUrl('supplier_payment.php?purchase_id=' . $p['id']) ?>" class="btn btn-success btn-sm" title="Pay this purchase invoice">
                      Pay
                    </a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($purchases)): ?>
        <tfoot>
          <tr style="background: #f8fafc; font-weight: 700;">
            <td colspan="3">TOTAL (<?= count($purchases) ?> order(s))</td>
            <td class="text-right"><?= formatCurrency($totalPurchased) ?></td>
            <td class="text-right" style="color: var(--success);"><?= formatCurrency($totalPaid) ?></td>
            <td class="text-right" style="color: var(--danger);"><?= formatCurrency($totalDue) ?></td>
            <td colspan="3"></td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

