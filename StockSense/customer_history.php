<?php
// customer_history.php - Complete Customer Purchase Ledger

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Customer Purchase History';

$customerId = (int)($_GET['id'] ?? 0);

// Fetch customer
$stmtCust = $pdo->prepare("SELECT * FROM customers WHERE id = ? AND business_id = ?");
$stmtCust->execute([$customerId, $businessId]);
$customer = $stmtCust->fetch();

if (!$customer) {
    setFlash('danger', 'Customer profile not found.');
    redirect('customers.php');
}

// Fetch all sales for this customer
$stmtSales = $pdo->prepare("SELECT 
    s.*,
    COUNT(si.id) as item_count
FROM sales s
LEFT JOIN sale_items si ON s.id = si.sale_id
WHERE s.customer_id = ? AND s.business_id = ?
GROUP BY s.id
ORDER BY s.sale_date DESC, s.id DESC");
$stmtSales->execute([$customerId, $businessId]);
$sales = $stmtSales->fetchAll();

// Fetch items for each sale
$saleIds = array_column($sales, 'id');
$itemsBySale = [];
if (!empty($saleIds)) {
    $inClause = implode(',', array_map('intval', $saleIds));
    $stmtItems = $pdo->query("SELECT 
        si.*,
        p.sku as product_sku
    FROM sale_items si
    LEFT JOIN products p ON si.product_id = p.id
    WHERE si.sale_id IN ($inClause)
    ORDER BY si.id ASC");
    while ($row = $stmtItems->fetch()) {
        $itemsBySale[$row['sale_id']][] = $row;
    }
}

// Aggregates
$totalSpent = 0.0;
$totalDiscount = 0.0;
$totalTax = 0.0;
foreach ($sales as $s) {
    $totalSpent += (float)$s['total_amount'];
    $totalDiscount += (float)$s['discount'];
    $totalTax += (float)$s['tax'];
}

$custFileSafe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $customer['name']);
$exportMode = $_GET['export'] ?? '';

if ($exportMode === 'csv') {
    $metaRows = [
        ['Document', 'Customer Purchase Ledger'],
        ['Store', $currentBusiness['name'] ?: APP_NAME],
        ['Customer', $customer['name']],
        ['Mobile', $customer['phone'] ?: '-'],
        ['Email', $customer['email'] ?: '-'],
        ['Address', $customer['address'] ?: '-'],
        ['Total Invoices', count($sales)],
        ['Lifetime Spend', number_format($totalSpent, 2, '.', '')],
    ];
    $rows = [];
    foreach ($sales as $s) {
        $sItems = $itemsBySale[$s['id']] ?? [];
        $itemStr = empty($sItems) ? '-' : implode('; ', array_map(fn($it) => $it['product_name'] . ' (' . formatQty($it['quantity'], $it['unit']) . ')', $sItems));
        $rows[] = [
            $s['invoice_no'],
            formatDate($s['sale_date']),
            $itemStr,
            $s['payment_method'],
            number_format((float)$s['subtotal'], 2, '.', ''),
            number_format((float)$s['discount'], 2, '.', ''),
            number_format((float)$s['tax'], 2, '.', ''),
            number_format((float)$s['total_amount'], 2, '.', '')
        ];
    }
    $tRow = ['TOTAL (' . count($sales) . ')', '', '', '', '', number_format($totalDiscount, 2, '.', ''), number_format($totalTax, 2, '.', ''), number_format($totalSpent, 2, '.', '')];
    exportStructuredCsv(
        'StockSense_CustomerStatement_' . $custFileSafe . '.csv',
        ['Invoice No', 'Sale Date', 'Items Purchased', 'Payment Mode', 'Subtotal', 'Discount', 'GST Tax', 'Grand Total'],
        $rows,
        $metaRows,
        [$tRow]
    );
}

if ($exportMode === 'pdf') {
    $opts = parsePdfExportOptions(['paper' => 'a4_l', 'density' => 'normal', 'show_summary' => '1']);
    $pdf = createPdfFromOptions($opts);
    $pdf->setFooterMeta($currentBusiness['name'] ?? APP_NAME, 'Customer Statement: ' . $customer['name']);
    $pdf->addPage();

    $pdf->drawDocumentHeader($currentBusiness, 'CUSTOMER PURCHASE LEDGER', 'Order & Billing History', [
        'Customer: ' . $customer['name'],
        'Invoices: ' . count($sales),
        'Generated: ' . date('d M Y, h:i A')
    ]);

    $custLines = [$customer['name']];
    if (!empty($customer['phone']))   $custLines[] = 'Mobile: ' . $customer['phone'];
    if (!empty($customer['email']))   $custLines[] = 'Email: ' . $customer['email'];
    if (!empty($customer['address'])) $custLines[] = 'Address: ' . $customer['address'];

    $statLines = [
        'Total Invoices: ' . count($sales),
        'Lifetime Spend: ' . pdfCurrency($totalSpent, $currentBusiness),
        'Discounts Saved: ' . pdfCurrency($totalDiscount, $currentBusiness),
        'GST Paid: ' . pdfCurrency($totalTax, $currentBusiness)
    ];
    $pdf->drawTwoColumnBoxes('Customer Information', $custLines, 'Account Summary', $statLines);

    $cols = [
        ['label' => 'Invoice #', 'weight' => 14, 'align' => 'L'],
        ['label' => 'Date', 'weight' => 11, 'align' => 'L'],
        ['label' => 'Items Purchased', 'weight' => 35, 'align' => 'L'],
        ['label' => 'Mode', 'weight' => 9, 'align' => 'C'],
        ['label' => 'Discount', 'weight' => 10, 'align' => 'R'],
        ['label' => 'GST', 'weight' => 9, 'align' => 'R'],
        ['label' => 'Grand Total', 'weight' => 13, 'align' => 'R'],
    ];
    $pdfRows = [];
    foreach ($sales as $s) {
        $sItems = $itemsBySale[$s['id']] ?? [];
        $itemStr = empty($sItems) ? '-' : implode(', ', array_map(fn($it) => $it['product_name'] . ' (' . formatQty($it['quantity'], $it['unit']) . ')', $sItems));
        $pdfRows[] = [
            $s['invoice_no'],
            formatDate($s['sale_date']),
            $itemStr,
            $s['payment_method'],
            pdfCurrency($s['discount'], $currentBusiness),
            pdfCurrency($s['tax'], $currentBusiness),
            pdfCurrency($s['total_amount'], $currentBusiness)
        ];
    }
    $tRow = ['TOTAL (' . count($sales) . ')', '', '', '', pdfCurrency($totalDiscount, $currentBusiness), pdfCurrency($totalTax, $currentBusiness), pdfCurrency($totalSpent, $currentBusiness)];
    $pdf->drawTable($cols, $pdfRows, ['totalsRow' => $tRow]);
    $pdf->output('StockSense_CustomerStatement_' . $custFileSafe . '.pdf');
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
      <div style="font-size: 13pt; font-weight: 800;">CUSTOMER PURCHASE STATEMENT</div>
      <div style="font-size: 9pt; font-weight: 600;"><?= htmlspecialchars($customer['name']) ?></div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.25rem; font-weight: 700;">Purchase Ledger: <?= htmlspecialchars($customer['name']) ?></h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">
      Mobile: <strong><?= htmlspecialchars($customer['phone']) ?></strong>
      <?php if ($customer['email']): ?> &bull; Email: <?= htmlspecialchars($customer['email']) ?><?php endif; ?>
      <?php if ($customer['address']): ?> &bull; Address: <?= htmlspecialchars($customer['address']) ?><?php endif; ?>
    </p>
  </div>
  <div class="no-print" style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <a href="<?= baseUrl('customers.php') ?>" class="btn btn-secondary btn-sm">
      &larr; Back to Customers
    </a>
    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
      <span>Print Statement</span>
    </button>
    <a href="<?= baseUrl('customer_history.php?id=' . $customer['id'] . '&export=pdf') ?>" class="btn btn-secondary btn-sm">
      <span>Download PDF</span>
    </a>
    <a href="<?= baseUrl('customer_history.php?id=' . $customer['id'] . '&export=csv') ?>" class="btn btn-primary btn-sm">
      <span>Export CSV</span>
    </a>
  </div>
</div>

<!-- Customer Metrics -->
<div class="metrics-grid" style="margin-bottom: 1.25rem;">
  <div class="metric-card">
    <div class="metric-label">Total Invoices</div>
    <div class="metric-value"><?= count($sales) ?></div>
  </div>
  <div class="metric-card">
    <div class="metric-label">Lifetime Spend</div>
    <div class="metric-value" style="color: var(--primary);"><?= formatCurrency($totalSpent) ?></div>
  </div>
  <div class="metric-card">
    <div class="metric-label">Discounts Saved</div>
    <div class="metric-value" style="color: var(--danger);"><?= formatCurrency($totalDiscount) ?></div>
  </div>
  <div class="metric-card">
    <div class="metric-label">GST Tax Paid</div>
    <div class="metric-value"><?= formatCurrency($totalTax) ?></div>
  </div>
</div>

<!-- Detailed Purchase History -->
<?php if (empty($sales)): ?>
  <div class="card">
    <div class="card-body" style="padding: 3rem; text-align: center; color: var(--text-muted);">
      No purchases recorded yet for this customer.
    </div>
  </div>
<?php else: ?>
  <?php foreach ($sales as $sale): 
    $saleItems = $itemsBySale[$sale['id']] ?? [];
  ?>
    <div class="card" style="margin-bottom: 1.25rem;">
      <div class="card-header" style="background: #f8fafc;">
        <div style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
          <a href="<?= baseUrl('invoice.php?id=' . $sale['id']) ?>" style="font-weight: 700; font-family: monospace; color: var(--primary); font-size: 1.05rem; text-decoration: none;">
            <?= htmlspecialchars($sale['invoice_no']) ?>
          </a>
          <span style="color: var(--text-muted); font-size: 0.8125rem;">
            <?= formatDate($sale['sale_date'], true) ?>
          </span>
          <span class="badge badge-secondary">Paid via <?= htmlspecialchars($sale['payment_method']) ?></span>
        </div>
        
        <div style="display: flex; align-items: center; gap: 1rem;">
          <div style="text-align: right;">
            <span style="font-size: 0.75rem; color: var(--text-muted);">Invoice Total:</span>
            <span style="font-weight: 700; font-size: 1.1rem; color: var(--text-main); margin-left: 0.25rem;">
              <?= formatCurrency($sale['total_amount']) ?>
            </span>
          </div>
          <a href="<?= baseUrl('invoice.php?id=' . $sale['id']) ?>" class="btn btn-secondary btn-sm">
            View / Print
          </a>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th>Product Name & SKU</th>
              <th class="text-center">Quantity</th>
              <th class="text-right">Unit Price</th>
              <th class="text-right">Line Total</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($saleItems as $item): ?>
              <tr>
                <td>
                  <div style="font-weight: 600;"><?= htmlspecialchars($item['product_name']) ?></div>
                  <?php if ($item['product_sku']): ?>
                    <div style="font-size: 0.75rem; color: var(--text-muted); font-family: monospace;">SKU: <?= htmlspecialchars($item['product_sku']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-center">
                  <?= formatQty($item['quantity'], $item['unit']) ?>
                </td>
                <td class="text-right">
                  <?= formatCurrency($item['unit_price']) ?>
                </td>
                <td class="text-right" style="font-weight: 600;">
                  <?= formatCurrency($item['subtotal']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr style="background: #f8fafc; font-size: 0.8125rem;">
              <td colspan="2" style="color: var(--text-muted);">
                <?php if ($sale['notes']): ?>
                  Remarks: <?= htmlspecialchars($sale['notes']) ?>
                <?php endif; ?>
              </td>
              <td class="text-right" style="color: var(--text-muted);">
                Subtotal: <?= formatCurrency($sale['subtotal']) ?><br>
                <?php if ((float)$sale['discount'] > 0): ?>
                  Discount (<?= (float)$sale['discount_percent'] ?>%): -<?= formatCurrency($sale['discount']) ?><br>
                <?php endif; ?>
                <?php if ((float)$sale['tax'] > 0): ?>
                  GST (<?= (float)$sale['tax_percent'] ?>%): +<?= formatCurrency($sale['tax']) ?><br>
                <?php endif; ?>
              </td>
              <td class="text-right" style="font-size: 0.9375rem; font-weight: 700; color: var(--primary);">
                Grand Total: <?= formatCurrency($sale['total_amount']) ?>
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

