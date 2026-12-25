<?php
// supplier_view.php - Comprehensive Supplier Profile, Purchase Ledger & Payment History

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Supplier Profile & History';

$supplierId = (int)($_GET['id'] ?? 0);

// Fetch supplier belonging strictly to current business
$stmtSup = $pdo->prepare("SELECT 
    s.*,
    COUNT(p.id) as total_orders,
    COALESCE(SUM(p.total_amount), 0) as total_purchased,
    COALESCE(SUM(p.paid_amount), 0) as total_paid,
    COALESCE(SUM(p.due_amount), 0) as combined_outstanding,
    SUM(CASE WHEN p.due_amount > 0 AND p.due_date <= CURDATE() THEN 1 ELSE 0 END) as overdue_count
FROM suppliers s
LEFT JOIN purchases p ON s.id = p.supplier_id
WHERE s.id = ? AND s.business_id = ?
GROUP BY s.id");
$stmtSup->execute([$supplierId, $businessId]);
$supplier = $stmtSup->fetch();

if (!$supplier) {
    setFlash('danger', 'Supplier not found or access denied.');
    redirect('suppliers.php');
}

// Fetch all purchases for this supplier with item counts
$stmtPurchases = $pdo->prepare("SELECT 
    p.*,
    DATEDIFF(p.due_date, CURDATE()) as days_until_due
FROM purchases p
WHERE p.supplier_id = ? AND p.business_id = ?
ORDER BY p.purchase_date DESC, p.id DESC");
$stmtPurchases->execute([$supplierId, $businessId]);
$purchases = $stmtPurchases->fetchAll();

// Fetch all purchase items for these purchases with product details
$purchaseIds = array_column($purchases, 'id');
$itemsByPurchase = [];

if (!empty($purchaseIds)) {
    $inClause = implode(',', array_map('intval', $purchaseIds));
    $stmtItems = $pdo->query("SELECT 
        pi.*,
        COALESCE(pi.product_name, p.name) as item_name,
        COALESCE(pi.unit, p.unit, 'Piece') as item_unit,
        p.sku as product_sku
    FROM purchase_items pi
    LEFT JOIN products p ON pi.product_id = p.id
    WHERE pi.purchase_id IN ($inClause)
    ORDER BY pi.id ASC");
    while ($row = $stmtItems->fetch()) {
        $itemsByPurchase[$row['purchase_id']][] = $row;
    }
}

// Fetch complete payment records made to this supplier
$stmtPayments = $pdo->prepare("SELECT 
    sp.*,
    p.invoice_no as purchase_invoice_no
FROM supplier_payments sp
LEFT JOIN purchases p ON sp.purchase_id = p.id
WHERE sp.supplier_id = ? AND sp.business_id = ?
ORDER BY sp.payment_date DESC, sp.id DESC");
$stmtPayments->execute([$supplierId, $businessId]);
$payments = $stmtPayments->fetchAll();

$totalOutstanding = (float)$supplier['combined_outstanding'];
$supDisplayName = $supplier['company'] ?: $supplier['name'];
$exportMode = $_GET['export'] ?? '';

if ($exportMode === 'csv') {
    $metaRows = [
        ['Document', 'Supplier Account Statement & Ledger'],
        ['Store', $currentBusiness['name'] ?: APP_NAME],
        ['Supplier', $supDisplayName],
        ['Contact', $supplier['name']],
        ['Phone', $supplier['phone'] ?: '-'],
        ['GSTIN', $supplier['gstin'] ?: '-'],
        ['Total Purchased', number_format((float)$supplier['total_purchased'], 2, '.', '')],
        ['Total Paid', number_format((float)$supplier['total_paid'], 2, '.', '')],
        ['Outstanding Due', number_format($totalOutstanding, 2, '.', '')],
    ];
    $rows = [];
    foreach ($purchases as $po) {
        $poItems = $itemsByPurchase[$po['id']] ?? [];
        $itemDesc = empty($poItems) ? 'Lump-sum Purchase' : implode('; ', array_map(fn($it) => $it['item_name'] . ' (' . formatQty($it['quantity'], $it['item_unit']) . ')', $poItems));
        $rows[] = [
            $po['invoice_no'],
            formatDate($po['purchase_date']),
            $itemDesc,
            number_format((float)$po['total_amount'], 2, '.', ''),
            number_format((float)$po['paid_amount'], 2, '.', ''),
            number_format((float)$po['due_amount'], 2, '.', ''),
            $po['due_date'] ? formatDate($po['due_date']) : '-',
            strtoupper((string)$po['payment_status'])
        ];
    }
    $summaryFooter = [
        ['TOTAL (' . count($purchases) . ' POs)', '', '', number_format((float)$supplier['total_purchased'], 2, '.', ''), number_format((float)$supplier['total_paid'], 2, '.', ''), number_format($totalOutstanding, 2, '.', ''), '', '']
    ];
    if (!empty($payments)) {
        $summaryFooter[] = [];
        $summaryFooter[] = ['PAYMENT HISTORY', 'Date', 'PO Invoice #', 'Mode', 'Reference #', 'Amount', 'Notes'];
        foreach ($payments as $pay) {
            $summaryFooter[] = [
                'PAYMENT',
                formatDate($pay['payment_date']),
                $pay['purchase_invoice_no'] ?: 'General',
                $pay['payment_method'],
                $pay['reference_no'] ?: '-',
                number_format((float)$pay['amount'], 2, '.', ''),
                $pay['notes'] ?: '-'
            ];
        }
    }
    exportStructuredCsv(
        'StockSense_SupplierStatement_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $supDisplayName) . '.csv',
        ['PO / Bill #', 'Purchase Date', 'Purchased Items Summary', 'Total Bill', 'Paid', 'Due Amount', 'Due Date', 'Status'],
        $rows,
        $metaRows,
        $summaryFooter
    );
}

if ($exportMode === 'pdf') {
    $opts = parsePdfExportOptions(['paper' => 'a4_l', 'density' => 'normal', 'show_summary' => '1']);
    $pdf = createPdfFromOptions($opts);
    $pdf->setFooterMeta($currentBusiness['name'] ?? APP_NAME, 'Supplier Statement: ' . $supDisplayName);
    $pdf->addPage();

    $pdf->drawDocumentHeader($currentBusiness, 'SUPPLIER STATEMENT', 'Purchase Ledger & Payment History', [
        'Supplier: ' . $supDisplayName,
        'Orders: ' . (int)$supplier['total_orders'],
        'Generated: ' . date('d M Y, h:i A')
    ]);

    $supLines = [$supDisplayName, 'Contact: ' . ($supplier['name'] ?: '-')];
    if (!empty($supplier['phone']))   $supLines[] = 'Mobile: ' . $supplier['phone'];
    if (!empty($supplier['email']))   $supLines[] = 'Email: ' . $supplier['email'];
    if (!empty($supplier['gstin']))   $supLines[] = 'GSTIN: ' . $supplier['gstin'];
    if (!empty($supplier['address'])) $supLines[] = 'Address: ' . $supplier['address'];

    $balLines = [
        'Total Orders: ' . (int)$supplier['total_orders'],
        'Total Purchased: ' . pdfCurrency($supplier['total_purchased'], $currentBusiness),
        'Total Paid: ' . pdfCurrency($supplier['total_paid'], $currentBusiness),
        'Outstanding Due: ' . pdfCurrency($totalOutstanding, $currentBusiness)
    ];
    $pdf->drawTwoColumnBoxes('Vendor / Supplier Details', $supLines, 'Account Balance Summary', $balLines);

    $cols = [
        ['label' => 'PO / Bill #', 'weight' => 13, 'align' => 'L'],
        ['label' => 'Date', 'weight' => 11, 'align' => 'L'],
        ['label' => 'Items Included', 'weight' => 33, 'align' => 'L'],
        ['label' => 'Total Bill', 'weight' => 12, 'align' => 'R'],
        ['label' => 'Paid', 'weight' => 11, 'align' => 'R'],
        ['label' => 'Due', 'weight' => 11, 'align' => 'R'],
        ['label' => 'Status', 'weight' => 9, 'align' => 'C'],
    ];
    $pdfRows = [];
    foreach ($purchases as $po) {
        $poItems = $itemsByPurchase[$po['id']] ?? [];
        $itemDesc = empty($poItems) ? 'Lump-sum Purchase' : implode(', ', array_map(fn($it) => $it['item_name'] . ' (' . formatQty($it['quantity'], $it['item_unit']) . ')', $poItems));
        $pdfRows[] = [
            $po['invoice_no'],
            formatDate($po['purchase_date']),
            $itemDesc,
            pdfCurrency($po['total_amount'], $currentBusiness),
            pdfCurrency($po['paid_amount'], $currentBusiness),
            pdfCurrency($po['due_amount'], $currentBusiness),
            strtoupper((string)$po['payment_status'])
        ];
    }
    $tRow = ['TOTAL (' . count($purchases) . ')', '', '', pdfCurrency($supplier['total_purchased'], $currentBusiness), pdfCurrency($supplier['total_paid'], $currentBusiness), pdfCurrency($totalOutstanding, $currentBusiness), ''];
    $pdf->drawTable($cols, $pdfRows, ['totalsRow' => $tRow]);

    if (!empty($payments)) {
        $pdf->drawSectionHeading('Payment Disbursement History');
        $payCols = [
            ['label' => 'Date', 'weight' => 15, 'align' => 'L'],
            ['label' => 'PO Invoice', 'weight' => 18, 'align' => 'L'],
            ['label' => 'Mode', 'weight' => 15, 'align' => 'C'],
            ['label' => 'Reference #', 'weight' => 20, 'align' => 'L'],
            ['label' => 'Remarks', 'weight' => 18, 'align' => 'L'],
            ['label' => 'Amount', 'weight' => 14, 'align' => 'R'],
        ];
        $payRows = [];
        foreach ($payments as $pay) {
            $payRows[] = [
                formatDate($pay['payment_date']),
                $pay['purchase_invoice_no'] ?: 'Account Settlement',
                $pay['payment_method'],
                $pay['reference_no'] ?: '-',
                $pay['notes'] ?: '-',
                pdfCurrency($pay['amount'], $currentBusiness)
            ];
        }
        $pdf->drawTable($payCols, $payRows, ['totalsRow' => ['', '', '', '', 'Total Paid:', pdfCurrency($supplier['total_paid'], $currentBusiness)]]);
    }
    $pdf->output('StockSense_SupplierStatement_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $supDisplayName) . '.pdf');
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
      <div style="font-size: 13pt; font-weight: 800;">SUPPLIER ACCOUNT STATEMENT</div>
      <div style="font-size: 9pt; font-weight: 600;"><?= htmlspecialchars($supDisplayName) ?></div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.25rem; font-weight: 700;">
      <?= htmlspecialchars($supplier['company'] ?: $supplier['name']) ?>
    </h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">
      Contact Representative: <strong><?= htmlspecialchars($supplier['name']) ?></strong>
      <?php if (!empty($supplier['gstin'])): ?> &bull; GSTIN: <strong><?= htmlspecialchars($supplier['gstin']) ?></strong><?php endif; ?>
      <?php if ($supplier['phone']): ?> &bull; Phone: <?= htmlspecialchars($supplier['phone']) ?><?php endif; ?>
      <?php if ($supplier['email']): ?> &bull; Email: <?= htmlspecialchars($supplier['email']) ?><?php endif; ?>
    </p>
  </div>
  
  <div class="no-print" style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <a href="<?= baseUrl('suppliers.php') ?>" class="btn btn-secondary btn-sm">
      &larr; Back to Suppliers
    </a>
    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
      <span>Print Statement</span>
    </button>
    <a href="<?= baseUrl('supplier_view.php?id=' . $supplier['id'] . '&export=pdf') ?>" class="btn btn-secondary btn-sm">
      <span>Download PDF</span>
    </a>
    <a href="<?= baseUrl('supplier_view.php?id=' . $supplier['id'] . '&export=csv') ?>" class="btn btn-secondary btn-sm">
      <span>Export CSV</span>
    </a>
    <a href="<?= baseUrl('purchase_new.php?supplier_id=' . $supplier['id']) ?>" class="btn btn-primary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
      <span>New Purchase</span>
    </a>
    <?php if ($totalOutstanding > 0): ?>
      <a href="<?= baseUrl('supplier_payment.php?supplier_id=' . $supplier['id']) ?>" class="btn btn-success btn-sm">
        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
        <span>Record Payment</span>
      </a>
    <?php endif; ?>
    <a href="<?= baseUrl('supplier_edit.php?id=' . $supplier['id']) ?>" class="btn btn-secondary btn-sm">
      Edit Details
    </a>
  </div>
</div>

<!-- Supplier Financial Metrics -->
<div class="metrics-grid" style="margin-bottom: 1.25rem;">
  <div class="metric-card">
    <div class="metric-label">Total Purchases Count</div>
    <div class="metric-value"><?= (int)$supplier['total_orders'] ?></div>
    <div class="metric-sub">Orders placed</div>
  </div>

  <div class="metric-card">
    <div class="metric-label">Total Purchased (Cost)</div>
    <div class="metric-value"><?= formatCurrency($supplier['total_purchased']) ?></div>
    <div class="metric-sub">Cumulative order value</div>
  </div>

  <div class="metric-card">
    <div class="metric-label">Total Amount Paid</div>
    <div class="metric-value" style="color: var(--success);"><?= formatCurrency($supplier['total_paid']) ?></div>
    <div class="metric-sub">Settled payments</div>
  </div>

  <div class="metric-card" style="<?= ($totalOutstanding > 0) ? 'border-color: #fecaca; background: #fff5f5;' : '' ?>">
    <div class="metric-label" style="<?= ($totalOutstanding > 0) ? 'color: var(--danger-text);' : '' ?>">Outstanding Balance</div>
    <div class="metric-value" style="color: var(--danger);"><?= formatCurrency($totalOutstanding) ?></div>
    <div class="metric-sub">
      <?php if ($totalOutstanding > 0): ?>
        <?= ($supplier['overdue_count'] > 0) ? '<span style="color: var(--danger); font-weight: 700;">Overdue bills pending</span>' : 'Credit balance' ?>
      <?php else: ?>
        <span style="color: var(--success);">All bills settled</span>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Supplier Details Info Card (Address & Notes) -->
<?php if (!empty($supplier['address']) || !empty($supplier['notes'])): ?>
  <div class="card" style="margin-bottom: 1.25rem;">
    <div class="card-body" style="padding: 1rem 1.25rem; font-size: 0.875rem;">
      <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1rem;">
        <?php if (!empty($supplier['address'])): ?>
          <div>
            <span style="font-weight: 600; color: var(--text-muted); font-size: 0.75rem; text-transform: uppercase;">Warehouse / Office Address:</span>
            <div style="margin-top: 0.25rem;"><?= nl2br(htmlspecialchars($supplier['address'])) ?></div>
          </div>
        <?php endif; ?>
        <?php if (!empty($supplier['notes'])): ?>
          <div>
            <span style="font-weight: 600; color: var(--text-muted); font-size: 0.75rem; text-transform: uppercase;">Payment Terms / Notes:</span>
            <div style="margin-top: 0.25rem;"><?= nl2br(htmlspecialchars($supplier['notes'])) ?></div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- 1. Complete Purchase History Section -->
<div class="card" style="margin-bottom: 1.5rem;">
  <div class="card-header">
    <div class="card-title">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
      <span>Complete Purchase History (<?= count($purchases) ?> Bills)</span>
    </div>
    <a href="<?= baseUrl('purchase_new.php?supplier_id=' . $supplier['id']) ?>" class="btn btn-primary btn-sm">
      + New Purchase Bill
    </a>
  </div>

  <?php if (empty($purchases)): ?>
    <div class="card-body" style="text-align: center; padding: 3rem; color: var(--text-muted);">
      No purchase orders recorded yet for this supplier.
      <br><br>
      <a href="<?= baseUrl('purchase_new.php?supplier_id=' . $supplier['id']) ?>" class="btn btn-primary btn-sm">+ Inward First Purchase</a>
    </div>
  <?php else: ?>
    <?php foreach ($purchases as $p): 
      $items = $itemsByPurchase[$p['id']] ?? [];
      $due = (float)$p['due_amount'];
      $days = (int)($p['days_until_due'] ?? 0);
    ?>
      <div style="border-bottom: 1px solid var(--border-color); padding: 1.25rem;">
        
        <!-- Purchase Header Line -->
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 0.75rem;">
          <div>
            <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
              <a href="<?= baseUrl('purchase_view.php?id=' . $p['id']) ?>" style="font-weight: 700; font-family: monospace; font-size: 1.05rem; color: var(--primary); text-decoration: none;">
                <?= htmlspecialchars($p['invoice_no']) ?>
              </a>
              <span style="font-size: 0.8125rem; color: var(--text-muted);">
                &bull; Purchased on <?= formatDate($p['purchase_date']) ?>
              </span>
              
              <!-- Payment Status Badge -->
              <?php if ($p['payment_status'] === 'paid'): ?>
                <span class="badge badge-success">Paid in Full</span>
              <?php elseif ($p['payment_status'] === 'partial'): ?>
                <span class="badge badge-warning">Partially Paid</span>
              <?php else: ?>
                <span class="badge badge-danger">Unpaid</span>
              <?php endif; ?>

              <!-- Due Reminder Badge -->
              <?php if ($due > 0 && $p['due_date']): ?>
                <?php if ($days < 0): ?>
                  <span class="badge badge-danger">Overdue by <?= abs($days) ?>d</span>
                <?php elseif ($days === 0): ?>
                  <span class="badge badge-warning">Due Today!</span>
                <?php else: ?>
                  <span class="badge badge-info">Due in <?= $days ?>d (<?= formatDate($p['due_date']) ?>)</span>
                <?php endif; ?>
              <?php endif; ?>
            </div>
            
            <?php if (!empty($p['notes'])): ?>
              <div style="font-size: 0.8125rem; color: var(--text-muted); margin-top: 0.25rem;">
                Note: <?= htmlspecialchars($p['notes']) ?>
              </div>
            <?php endif; ?>
          </div>

          <div style="text-align: right; display: flex; align-items: center; gap: 1rem;">
            <div>
              <div style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase;">Total Bill</div>
              <div style="font-weight: 700; font-size: 1.1rem; color: var(--text-main);"><?= formatCurrency($p['total_amount']) ?></div>
            </div>
            <div>
              <div style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase;">Paid Amount</div>
              <div style="font-weight: 600; color: var(--success);"><?= formatCurrency($p['paid_amount']) ?></div>
            </div>
            <div>
              <div style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase;">Outstanding</div>
              <div style="font-weight: 700; color: <?= ($due > 0) ? 'var(--danger)' : 'inherit' ?>;"><?= ($due > 0) ? formatCurrency($due) : '₹0.00' ?></div>
            </div>

            <div style="display: flex; gap: 0.35rem;">
              <?php if ($due > 0): ?>
                <a href="<?= baseUrl('supplier_payment.php?purchase_id=' . $p['id']) ?>" class="btn btn-success btn-sm">
                  Pay Now
                </a>
              <?php endif; ?>
              <a href="<?= baseUrl('purchase_view.php?id=' . $p['id']) ?>" class="btn btn-secondary btn-sm" title="View Full Bill & Print">
                View Bill
              </a>
            </div>
          </div>
        </div>

        <!-- Itemized Products Subtable -->
        <?php if (!empty($items)): ?>
          <div class="table-responsive" style="background: #f8fafc; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
            <table class="table" style="font-size: 0.8125rem;">
              <thead>
                <tr style="background: #f1f5f9;">
                  <th>Product Name</th>
                  <th>SKU</th>
                  <th class="text-center">Quantity</th>
                  <th class="text-right">Purchase Price (Unit Cost)</th>
                  <th class="text-right">Line Total</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $item): ?>
                  <tr>
                    <td style="font-weight: 600;">
                      <?= htmlspecialchars($item['item_name']) ?>
                    </td>
                    <td style="font-family: monospace; color: var(--text-muted);">
                      <?= htmlspecialchars($item['product_sku'] ?: '-') ?>
                    </td>
                    <td class="text-center font-weight-bold">
                      <?= formatQty($item['quantity'], $item['item_unit']) ?>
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
            </table>
          </div>
        <?php else: ?>
          <div style="font-size: 0.8125rem; color: var(--text-muted); font-style: italic;">
            Direct lump-sum consignment record.
          </div>
        <?php endif; ?>

      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<!-- 2. Payment Records History Section -->
<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
      <span>Payment Records & History (<?= count($payments) ?> Disbursements)</span>
    </div>
    <?php if ($totalOutstanding > 0): ?>
      <a href="<?= baseUrl('supplier_payment.php?supplier_id=' . $supplier['id']) ?>" class="btn btn-success btn-sm">
        + Record Payment
      </a>
    <?php endif; ?>
  </div>

  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Payment Date</th>
          <th>Applied To PO #</th>
          <th>Payment Method</th>
          <th>Reference #</th>
          <th>Notes / Remarks</th>
          <th class="text-right">Amount Paid</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($payments)): ?>
          <tr>
            <td colspan="6" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">
              No payments recorded yet for this supplier.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($payments as $pay): ?>
            <tr>
              <td><?= formatDate($pay['payment_date']) ?></td>
              <td>
                <?php if ($pay['purchase_invoice_no']): ?>
                  <a href="<?= baseUrl('purchase_view.php?id=' . $pay['purchase_id']) ?>" style="font-family: monospace; font-weight: 600; color: var(--primary); text-decoration: none;">
                    <?= htmlspecialchars($pay['purchase_invoice_no']) ?>
                  </a>
                <?php else: ?>
                  <span class="badge badge-secondary">Lump Sum Settlement</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge badge-secondary"><?= htmlspecialchars($pay['payment_method']) ?></span>
              </td>
              <td style="font-family: monospace; font-size: 0.8125rem;">
                <?= htmlspecialchars($pay['reference_no'] ?: '-') ?>
              </td>
              <td style="font-size: 0.8125rem; color: var(--text-muted);">
                <?= htmlspecialchars($pay['notes'] ?: '-') ?>
              </td>
              <td class="text-right" style="font-weight: 700; color: var(--success);">
                <?= formatCurrency($pay['amount']) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($payments)): ?>
        <tfoot>
          <tr style="background: #f8fafc; font-weight: 700;">
            <td colspan="5" class="text-right">Total Payments Disbursed:</td>
            <td class="text-right" style="color: var(--success); font-size: 1.05rem;">
              <?= formatCurrency($supplier['total_paid']) ?>
            </td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

