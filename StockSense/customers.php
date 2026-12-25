<?php
// customers.php - Customers Directory & Purchase Records

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Customers';

$search = trim($_GET['search'] ?? '');

$query = "SELECT 
    c.*,
    COUNT(s.id) as total_purchases,
    COALESCE(SUM(s.total_amount), 0) as total_spent,
    MAX(s.sale_date) as last_purchase_date
FROM customers c
LEFT JOIN sales s ON c.id = s.customer_id
WHERE c.business_id = ?";

$params = [$businessId];

if ($search !== '') {
    $query .= " AND (c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$query .= " GROUP BY c.id ORDER BY total_spent DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$sumOrders = 0;
$sumSpent = 0.0;
foreach ($customers as $c) {
    $sumOrders += (int)$c['total_purchases'];
    $sumSpent += (float)$c['total_spent'];
}

$exportMode = $_GET['export'] ?? '';
$metaRows = [
    ['Report', 'Customers & Purchase Summary Directory'],
    ['Store', $currentBusiness['name'] ?: APP_NAME],
    ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
    ['Generated On', date('d M Y, h:i A')],
    ['Customers', count($customers)]
];

if ($exportMode === 'csv') {
    $rows = [];
    foreach ($customers as $c) {
        $rows[] = [
            $c['name'],
            $c['phone'] ?: '-',
            $c['email'] ?: '-',
            $c['address'] ?: '-',
            (int)$c['total_purchases'],
            number_format((float)$c['total_spent'], 2, '.', ''),
            formatDate($c['last_purchase_date'])
        ];
    }
    $tRow = ['TOTAL (' . count($customers) . ')', '', '', '', $sumOrders, number_format($sumSpent, 2, '.', ''), ''];
    exportStructuredCsv(
        'StockSense_Customers_' . date('Ymd_His') . '.csv',
        ['Customer Name', 'Mobile Phone', 'Email', 'Address', 'Total Orders', 'Total Spent', 'Last Purchase Date'],
        $rows,
        $metaRows,
        [$tRow]
    );
}

if ($exportMode === 'pdf') {
    $opts = parsePdfExportOptions(['paper' => 'a4_l', 'density' => 'normal', 'show_summary' => '1']);
    $cols = [
        ['label' => 'Customer Name', 'weight' => 23, 'align' => 'L'],
        ['label' => 'Mobile', 'weight' => 14, 'align' => 'L'],
        ['label' => 'Email', 'weight' => 19, 'align' => 'L'],
        ['label' => 'Address', 'weight' => 18, 'align' => 'L'],
        ['label' => 'Orders', 'weight' => 8, 'align' => 'C'],
        ['label' => 'Total Spent', 'weight' => 13, 'align' => 'R'],
        ['label' => 'Last Order', 'weight' => 12, 'align' => 'L'],
    ];
    $pdfRows = [];
    foreach ($customers as $c) {
        $pdfRows[] = [
            $c['name'],
            $c['phone'] ?: '-',
            $c['email'] ?: '-',
            $c['address'] ?: '-',
            (string)(int)$c['total_purchases'],
            pdfCurrency($c['total_spent'], $currentBusiness),
            formatDate($c['last_purchase_date'])
        ];
    }
    $tRow = ['TOTAL (' . count($customers) . ')', '', '', '', (string)$sumOrders, pdfCurrency($sumSpent, $currentBusiness), ''];
    exportReportPdf($currentBusiness, 'Customers Directory', 'Registered Customers & Lifetime Spend', [
        ['label' => 'Customers', 'value' => (string)count($customers)],
        ['label' => 'Total Orders', 'value' => (string)$sumOrders],
        ['label' => 'Lifetime Sales', 'value' => pdfCurrency($sumSpent, $currentBusiness)],
    ], $cols, $pdfRows, $opts, $tRow, 'StockSense_Customers_' . date('Ymd_His') . '.pdf');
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
      <div style="font-size: 13pt; font-weight: 800;">CUSTOMERS DIRECTORY</div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<div class="no-print" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.2rem; font-weight: 700;">Customer Profiles &amp; History</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">Customers are automatically registered upon completing their first sale at the POS counter.</p>
  </div>
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print</span>
    </button>
    <a href="<?= baseUrl('customers.php?' . http_build_query(array_merge($_GET, ['export' => 'pdf']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>
    <a href="<?= baseUrl('customers.php?' . http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export CSV</span>
    </a>
    <a href="<?= baseUrl('sale_new.php') ?>" class="btn btn-primary btn-sm">
      + New Sale
    </a>
  </div>
</div>

<!-- Search Bar -->
<div class="card no-print" style="margin-bottom: 1.25rem;">
  <div class="card-body" style="padding: 1rem;">
    <form method="GET" action="<?= baseUrl('customers.php') ?>" style="display: flex; gap: 0.75rem; align-items: center;">
      <div class="search-input-wrapper">
        <svg class="search-icon" width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
        <input type="text" name="search" class="form-control" placeholder="Search by customer name, mobile number, or email..." value="<?= htmlspecialchars($search) ?>">
      </div>
      <button type="submit" class="btn btn-primary">Search</button>
      <?php if ($search): ?>
        <a href="<?= baseUrl('customers.php') ?>" class="btn btn-secondary">Clear</a>
      <?php endif; ?>
    </form>
  </div>
</div>

<div class="card">
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Customer Name</th>
          <th>Mobile Phone</th>
          <th>Email Address</th>
          <th>Address</th>
          <th class="text-center">Orders</th>
          <th class="text-right">Total Spent</th>
          <th>Last Purchase</th>
          <th class="text-right no-print">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($customers)): ?>
          <tr>
            <td colspan="8" class="text-center" style="padding: 3rem; color: var(--text-muted);">
              No customers found. Customers are registered seamlessly when sales are generated at the POS!
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($customers as $c): ?>
            <tr>
              <td>
                <a href="<?= baseUrl('customer_history.php?id=' . $c['id']) ?>" style="font-weight: 700; color: var(--primary); text-decoration: none;">
                  <?= htmlspecialchars($c['name']) ?>
                </a>
              </td>
              <td style="font-family: monospace;">
                <?= htmlspecialchars($c['phone']) ?>
              </td>
              <td>
                <?= htmlspecialchars($c['email'] ?: '-') ?>
              </td>
              <td style="font-size: 0.8125rem; color: var(--text-muted);">
                <?= htmlspecialchars($c['address'] ?: '-') ?>
              </td>
              <td class="text-center">
                <span class="badge badge-secondary"><?= (int)$c['total_purchases'] ?></span>
              </td>
              <td class="text-right" style="font-weight: 700; color: var(--text-main);">
                <?= formatCurrency($c['total_spent']) ?>
              </td>
              <td style="font-size: 0.8125rem;">
                <?= formatDate($c['last_purchase_date']) ?>
              </td>
              <td class="text-right no-print">
                <a href="<?= baseUrl('customer_history.php?id=' . $c['id']) ?>" class="btn btn-secondary btn-sm" title="View Full Purchase History">
                  Purchase Ledger &rarr;
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($customers)): ?>
        <tfoot>
          <tr style="background: #f8fafc; font-weight: 700;">
            <td colspan="4">TOTAL (<?= count($customers) ?> customer(s))</td>
            <td class="text-center"><?= $sumOrders ?></td>
            <td class="text-right"><?= formatCurrency($sumSpent) ?></td>
            <td></td>
            <td class="no-print"></td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

