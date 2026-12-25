<?php
// suppliers.php - Suppliers Directory & Combined Balances

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Suppliers';

$search = trim($_GET['search'] ?? '');

$query = "SELECT 
    s.*,
    COUNT(p.id) as total_orders,
    COALESCE(SUM(p.total_amount), 0) as total_purchased,
    COALESCE(SUM(p.paid_amount), 0) as total_paid,
    COALESCE(SUM(p.due_amount), 0) as combined_outstanding,
    SUM(CASE WHEN p.due_amount > 0 AND p.due_date <= CURDATE() THEN 1 ELSE 0 END) as overdue_count
FROM suppliers s
LEFT JOIN purchases p ON s.id = p.supplier_id
WHERE s.business_id = ?";

$params = [$businessId];

if ($search !== '') {
    $query .= " AND (s.name LIKE ? OR s.company LIKE ? OR s.phone LIKE ? OR s.email LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$query .= " GROUP BY s.id ORDER BY combined_outstanding DESC, s.name ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$suppliers = $stmt->fetchAll();

// Combined outstanding balance across all suppliers
$totalAllOutstanding = 0.0;
$totalAllPurchased = 0.0;
$totalAllPaid = 0.0;
$totalAllOrders = 0;
foreach ($suppliers as $s) {
    $totalAllOutstanding += (float)$s['combined_outstanding'];
    $totalAllPurchased += (float)$s['total_purchased'];
    $totalAllPaid += (float)$s['total_paid'];
    $totalAllOrders += (int)$s['total_orders'];
}

$exportMode = $_GET['export'] ?? '';
$metaRows = [
    ['Report', 'Suppliers & Accounts Payable Directory'],
    ['Store', $currentBusiness['name'] ?: APP_NAME],
    ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
    ['Generated On', date('d M Y, h:i A')],
    ['Suppliers', count($suppliers)]
];

if ($exportMode === 'csv') {
    $rows = [];
    foreach ($suppliers as $s) {
        $rows[] = [
            $s['company'] ?: $s['name'],
            $s['name'],
            $s['gstin'] ?: '-',
            $s['phone'] ?: '-',
            $s['email'] ?: '-',
            $s['address'] ?: '-',
            (int)$s['total_orders'],
            number_format((float)$s['total_purchased'], 2, '.', ''),
            number_format((float)$s['total_paid'], 2, '.', ''),
            number_format((float)$s['combined_outstanding'], 2, '.', '')
        ];
    }
    $tRow = [
        'TOTAL (' . count($suppliers) . ')', '', '', '', '', '',
        $totalAllOrders,
        number_format($totalAllPurchased, 2, '.', ''),
        number_format($totalAllPaid, 2, '.', ''),
        number_format($totalAllOutstanding, 2, '.', '')
    ];
    exportStructuredCsv(
        'StockSense_Suppliers_' . date('Ymd_His') . '.csv',
        ['Company Name', 'Contact Person', 'GSTIN', 'Phone', 'Email', 'Address', 'Total Orders', 'Total Purchased', 'Total Paid', 'Outstanding Due'],
        $rows,
        $metaRows,
        [$tRow]
    );
}

if ($exportMode === 'pdf') {
    $opts = parsePdfExportOptions(['paper' => 'a4_l', 'density' => 'normal', 'show_summary' => '1']);
    $cols = [
        ['label' => 'Company / Contact', 'weight' => 25, 'align' => 'L'],
        ['label' => 'Phone', 'weight' => 14, 'align' => 'L'],
        ['label' => 'GSTIN / Email', 'weight' => 19, 'align' => 'L'],
        ['label' => 'Orders', 'weight' => 8, 'align' => 'C'],
        ['label' => 'Purchased', 'weight' => 12, 'align' => 'R'],
        ['label' => 'Paid', 'weight' => 11, 'align' => 'R'],
        ['label' => 'Due Balance', 'weight' => 12, 'align' => 'R'],
    ];
    $pdfRows = [];
    foreach ($suppliers as $s) {
        $supName = $s['company'] ? ($s['company'] . ' (' . $s['name'] . ')') : $s['name'];
        $contactExtra = trim(($s['gstin'] ?? '') . (!empty($s['email']) ? ' | ' . $s['email'] : ''), ' |') ?: '-';
        $pdfRows[] = [
            $supName,
            $s['phone'] ?: '-',
            $contactExtra,
            (string)(int)$s['total_orders'],
            pdfCurrency($s['total_purchased'], $currentBusiness),
            pdfCurrency($s['total_paid'], $currentBusiness),
            pdfCurrency($s['combined_outstanding'], $currentBusiness)
        ];
    }
    $tRow = ['TOTAL (' . count($suppliers) . ')', '', '', (string)$totalAllOrders, pdfCurrency($totalAllPurchased, $currentBusiness), pdfCurrency($totalAllPaid, $currentBusiness), pdfCurrency($totalAllOutstanding, $currentBusiness)];
    exportReportPdf($currentBusiness, 'Suppliers & Payables Ledger', 'Vendor Balances & Purchasing Summary', [
        ['label' => 'Suppliers', 'value' => (string)count($suppliers)],
        ['label' => 'Total Purchased', 'value' => pdfCurrency($totalAllPurchased, $currentBusiness)],
        ['label' => 'Total Paid', 'value' => pdfCurrency($totalAllPaid, $currentBusiness)],
        ['label' => 'Outstanding Due', 'value' => pdfCurrency($totalAllOutstanding, $currentBusiness)],
    ], $cols, $pdfRows, $opts, $tRow, 'StockSense_Suppliers_' . date('Ymd_His') . '.pdf');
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
      <div style="font-size: 13pt; font-weight: 800;">SUPPLIERS &amp; BALANCES LEDGER</div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<div class="no-print" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.2rem; font-weight: 700;">Suppliers &amp; Vendors</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">Manage vendor contacts, purchase orders, and combined outstanding balances.</p>
  </div>
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print</span>
    </button>
    <a href="<?= baseUrl('suppliers.php?' . http_build_query(array_merge($_GET, ['export' => 'pdf']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>
    <a href="<?= baseUrl('suppliers.php?' . http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export CSV</span>
    </a>
    <a href="<?= baseUrl('purchases.php') ?>" class="btn btn-secondary btn-sm">
      Purchase Orders
    </a>
    <a href="<?= baseUrl('supplier_payment.php') ?>" class="btn btn-success btn-sm">
      Record Supplier Payment
    </a>
    <a href="<?= baseUrl('supplier_add.php') ?>" class="btn btn-primary btn-sm">
      + Add Supplier
    </a>
  </div>
</div>

<!-- Financial Summary Cards -->
<div class="metrics-grid" style="margin-bottom: 1.25rem;">
  <div class="metric-card">
    <div class="metric-label">Suppliers Count</div>
    <div class="metric-value"><?= count($suppliers) ?></div>
  </div>
  <div class="metric-card">
    <div class="metric-label">Total Purchased (Cost)</div>
    <div class="metric-value"><?= formatCurrency($totalAllPurchased) ?></div>
  </div>
  <div class="metric-card">
    <div class="metric-label">Total Amount Paid</div>
    <div class="metric-value" style="color: var(--success);"><?= formatCurrency($totalAllPaid) ?></div>
  </div>
  <div class="metric-card" style="<?= ($totalAllOutstanding > 0) ? 'border-color: #fecaca; background: #fff5f5;' : '' ?>">
    <div class="metric-label" style="<?= ($totalAllOutstanding > 0) ? 'color: var(--danger-text);' : '' ?>">Combined Outstanding Due</div>
    <div class="metric-value" style="color: var(--danger);"><?= formatCurrency($totalAllOutstanding) ?></div>
  </div>
</div>

<!-- Search Bar -->
<div class="card no-print" style="margin-bottom: 1.25rem;">
  <div class="card-body" style="padding: 1rem;">
    <form method="GET" action="<?= baseUrl('suppliers.php') ?>" style="display: flex; gap: 0.75rem; align-items: center;">
      <div class="search-input-wrapper">
        <svg class="search-icon" width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        <input type="text" name="search" class="form-control" placeholder="Search supplier by company, contact person, phone, email..." value="<?= htmlspecialchars($search) ?>">
      </div>
      <button type="submit" class="btn btn-primary">Search</button>
      <?php if ($search): ?>
        <a href="<?= baseUrl('suppliers.php') ?>" class="btn btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<!-- Suppliers Table -->
<div class="card">
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Company / Contact Person</th>
          <th>Mobile Phone</th>
          <th>Email Address</th>
          <th class="text-center">Orders</th>
          <th class="text-right">Total Purchased</th>
          <th class="text-right">Total Paid</th>
          <th class="text-right">Combined Outstanding</th>
          <th class="text-right no-print">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($suppliers)): ?>
          <tr>
            <td colspan="8" class="text-center" style="padding: 3rem; color: var(--text-muted);">
              No suppliers found. Click <strong>+ Add Supplier</strong> to register your first vendor!
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($suppliers as $s): 
            $due = (float)$s['combined_outstanding'];
          ?>
            <tr>
              <td>
                <a href="<?= baseUrl('supplier_view.php?id=' . $s['id']) ?>" style="font-weight: 700; color: var(--primary); text-decoration: none;">
                  <?= htmlspecialchars($s['company'] ?: $s['name']) ?>
                </a>
                <div style="font-size: 0.75rem; color: var(--text-muted);">
                  Contact: <?= htmlspecialchars($s['name']) ?>
                </div>
              </td>
              <td style="font-family: monospace;">
                <?= htmlspecialchars($s['phone'] ?: '-') ?>
              </td>
              <td>
                <?= htmlspecialchars($s['email'] ?: '-') ?>
              </td>
              <td class="text-center">
                <span class="badge badge-secondary"><?= (int)$s['total_orders'] ?></span>
              </td>
              <td class="text-right">
                <?= formatCurrency($s['total_purchased']) ?>
              </td>
              <td class="text-right" style="color: var(--success);">
                <?= formatCurrency($s['total_paid']) ?>
              </td>
              <td class="text-right">
                <?php if ($due > 0): ?>
                  <span style="font-weight: 700; color: var(--danger);">
                    <?= formatCurrency($due) ?>
                  </span>
                  <?php if ($s['overdue_count'] > 0): ?>
                    <div style="font-size: 0.7rem;"><span class="badge badge-danger">Has Overdue Dues</span></div>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="badge badge-success">Fully Cleared</span>
                <?php endif; ?>
              </td>
              <td class="text-right no-print">
                <div style="display: inline-flex; gap: 0.35rem;">
                  <a href="<?= baseUrl('supplier_view.php?id=' . $s['id']) ?>" class="btn btn-secondary btn-sm" title="View Full Purchase History & Ledger">
                    View
                  </a>
                  <?php if ($due > 0): ?>
                    <a href="<?= baseUrl('supplier_payment.php?supplier_id=' . $s['id']) ?>" class="btn btn-success btn-sm" title="Pay Supplier Balance">
                      Pay
                    </a>
                  <?php endif; ?>
                  <a href="<?= baseUrl('purchases.php?supplier_id=' . $s['id']) ?>" class="btn btn-secondary btn-sm" title="View Purchase Orders">
                    Orders
                  </a>
                  <a href="<?= baseUrl('supplier_edit.php?id=' . $s['id']) ?>" class="btn btn-secondary btn-sm" title="Edit Contact">
                    Edit
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($suppliers)): ?>
        <tfoot>
          <tr style="background: #f8fafc; font-weight: 700;">
            <td colspan="3">TOTAL (<?= count($suppliers) ?> supplier(s))</td>
            <td class="text-center"><?= $totalAllOrders ?></td>
            <td class="text-right"><?= formatCurrency($totalAllPurchased) ?></td>
            <td class="text-right" style="color: var(--success);"><?= formatCurrency($totalAllPaid) ?></td>
            <td class="text-right" style="color: var(--danger);"><?= formatCurrency($totalAllOutstanding) ?></td>
            <td class="no-print"></td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

