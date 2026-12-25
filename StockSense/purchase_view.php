<?php
// purchase_view.php - Recreated Adjustable Purchase Order Bill, Print, PDF & CSV Export

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Purchase Order Bill';

$id = (int)($_GET['id'] ?? 0);

// Fetch purchase belonging strictly to current business (including Supplier GSTIN)
$stmt = $pdo->prepare("SELECT 
    p.*,
    s.name as supplier_name,
    s.company as supplier_company,
    s.gstin as supplier_gstin,
    s.phone as supplier_phone,
    s.email as supplier_email,
    s.address as supplier_address,
    s.notes as supplier_notes,
    DATEDIFF(p.due_date, CURDATE()) as days_until_due
FROM purchases p
LEFT JOIN suppliers s ON p.supplier_id = s.id
WHERE p.id = ? AND p.business_id = ?");
$stmt->execute([$id, $businessId]);
$purchase = $stmt->fetch();

if (!$purchase) {
    setFlash('danger', 'Purchase order bill not found or access denied.');
    redirect('purchases.php');
}

// Fetch itemized goods in this purchase with category & SKU
$stmtItems = $pdo->prepare("SELECT 
    pi.*,
    COALESCE(pi.product_name, pr.name) as item_name,
    COALESCE(pi.unit, pr.unit, 'Piece') as item_unit,
    pr.sku as product_sku,
    c.name as category_name
FROM purchase_items pi
LEFT JOIN products pr ON pi.product_id = pr.id
LEFT JOIN categories c ON pr.category_id = c.id
WHERE pi.purchase_id = ?
ORDER BY pi.id ASC");
$stmtItems->execute([$id]);
$items = $stmtItems->fetchAll();

// Fetch payments specifically applied to this purchase bill
$stmtPayments = $pdo->prepare("SELECT * 
FROM supplier_payments 
WHERE purchase_id = ? AND business_id = ? 
ORDER BY payment_date ASC, id ASC");
$stmtPayments->execute([$id, $businessId]);
$payments = $stmtPayments->fetchAll();

$opts = parsePdfExportOptions([
    'paper' => 'a4_p',
    'density' => 'normal',
    'show_sku' => '1',
    'show_category' => '0',
    'show_landed' => '1',
    'show_retail' => '0',
    'show_supplier_extra' => '1',
    'show_payments' => '1',
    'show_notes' => '1',
    'show_signatures' => '1',
]);

// Handle PDF Download
if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    exportPurchaseBillPdf($currentBusiness, $purchase, $items, $payments, $opts);
}

// Handle Itemized CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $statusLabel = strtoupper((string)$purchase['payment_status']);
    $metaRows = [
        ['Document Type', 'Purchase Order Bill (Inward Consignment)'],
        ['Store / Consignee', $currentBusiness['name'] ?: APP_NAME],
        ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
        ['PO / Invoice No', $purchase['invoice_no']],
        ['Purchase Date', formatDate($purchase['purchase_date'])],
        ['Payment Status', $statusLabel],
        ['Supplier', $purchase['supplier_company'] ?: $purchase['supplier_name'] ?: 'Vendor'],
        ['Supplier Contact', $purchase['supplier_name'] ?: '-'],
        ['Supplier Phone', $purchase['supplier_phone'] ?: '-'],
        ['Supplier GSTIN', $purchase['supplier_gstin'] ?: '-'],
    ];

    $csvHeaders = ['#', 'Product Description'];
    if ($opts['show_sku'])      $csvHeaders[] = 'SKU';
    if ($opts['show_category']) $csvHeaders[] = 'Category';
    $csvHeaders[] = 'Quantity';
    $csvHeaders[] = 'Unit';
    $csvHeaders[] = 'Unit Wholesale Price';
    if ($opts['show_landed']) {
        $csvHeaders[] = 'Allocated Extra Cost';
        $csvHeaders[] = 'Actual Landed Cost / Unit';
    }
    if ($opts['show_retail'])   $csvHeaders[] = 'Retail Selling Price';
    $csvHeaders[] = 'Line Subtotal';

    $csvRows = [];
    foreach ($items as $idx => $it) {
        $row = [$idx + 1, $it['item_name']];
        if ($opts['show_sku'])      $row[] = $it['product_sku'] ?: '-';
        if ($opts['show_category']) $row[] = $it['category_name'] ?: '-';
        $row[] = number_format((float)$it['quantity'], 2, '.', '');
        $row[] = $it['item_unit'];
        $row[] = number_format((float)$it['unit_price'], 2, '.', '');
        if ($opts['show_landed']) {
            $landed = (!empty($it['landed_cost']) && (float)$it['landed_cost'] > 0) ? (float)$it['landed_cost'] : (float)$it['unit_price'];
            $row[] = number_format((float)($it['allocated_cost'] ?? 0), 2, '.', '');
            $row[] = number_format($landed, 2, '.', '');
        }
        if ($opts['show_retail']) {
            $row[] = ((float)($it['selling_price'] ?? 0) > 0) ? number_format((float)$it['selling_price'], 2, '.', '') : '';
        }
        $row[] = number_format((float)$it['subtotal'], 2, '.', '');
        $csvRows[] = $row;
    }

    $summaryRows = [
        ['SUMMARY', 'Wholesale Subtotal', number_format((float)$purchase['subtotal'], 2, '.', '')],
        ['SUMMARY', 'Extra Freight / Handling', number_format((float)$purchase['additional_cost'], 2, '.', '')],
        ['SUMMARY', 'Additional Tax / Surcharge', number_format((float)$purchase['tax_amount'], 2, '.', '')],
        ['SUMMARY', 'Total Purchase Amount', number_format((float)$purchase['total_amount'], 2, '.', '')],
        ['SUMMARY', 'Paid to Date', number_format((float)$purchase['paid_amount'], 2, '.', '')],
        ['SUMMARY', 'Outstanding Due', number_format((float)$purchase['due_amount'], 2, '.', '')],
    ];

    if ($opts['show_payments'] && !empty($payments)) {
        $summaryRows[] = [];
        $summaryRows[] = ['PAYMENTS', 'Payment Date', 'Mode', 'Reference #', 'Notes', 'Amount'];
        foreach ($payments as $pay) {
            $summaryRows[] = [
                'PAYMENT',
                formatDate($pay['payment_date']),
                $pay['payment_method'],
                $pay['reference_no'] ?: '-',
                $pay['notes'] ?: '-',
                number_format((float)$pay['amount'], 2, '.', '')
            ];
        }
    }

    exportStructuredCsv(
        'StockSense_PO_' . $purchase['invoice_no'] . '.csv',
        $csvHeaders,
        $csvRows,
        $metaRows,
        $summaryRows
    );
}

$due = (float)$purchase['due_amount'];
$days = (int)($purchase['days_until_due'] ?? 0);

// Compute item totals for footer
$totalUnitsQty = 0.0;
$itemsSubtotalSum = 0.0;
$totalAllocatedSum = 0.0;
foreach ($items as $it) {
    $totalUnitsQty += (float)$it['quantity'];
    $itemsSubtotalSum += (float)$it['subtotal'];
    $totalAllocatedSum += (float)($it['allocated_cost'] ?? 0);
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Dynamic Print Page Setup -->
<style id="dynamicPrintPageStyle">
@media print {
  @page {
    size: <?= ($opts['paper'] === 'a4_l') ? 'A4 landscape' : (($opts['paper'] === 'thermal') ? '80mm auto' : 'A4 portrait') ?>;
    margin: <?= ($opts['paper'] === 'thermal') ? '3mm' : '10mm' ?>;
  }
}
</style>

<!-- Action Navigation & Print Bar (Hidden during Print) -->
<div class="no-print" style="max-width: 960px; margin: 0 auto 0.85rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <a href="<?= baseUrl('purchases.php') ?>" class="btn btn-secondary btn-sm">
      &larr; Purchases Ledger
    </a>
    <?php if ($purchase['supplier_id']): ?>
      <a href="<?= baseUrl('supplier_view.php?id=' . $purchase['supplier_id']) ?>" class="btn btn-secondary btn-sm">
        Supplier Profile &amp; Ledger
      </a>
    <?php endif; ?>
  </div>

  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <?php if ($due > 0): ?>
      <a href="<?= baseUrl('supplier_payment.php?purchase_id=' . $purchase['id'] . '&supplier_id=' . $purchase['supplier_id']) ?>" class="btn btn-success btn-sm">
        <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
        <span>Pay Due (<?= formatCurrency($due) ?>)</span>
      </a>
    <?php endif; ?>
    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print PO Bill</span>
    </button>
    <a id="btnDownloadPdf" href="<?= baseUrl('purchase_view.php?id=' . $purchase['id'] . '&export=pdf') ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>
    <a id="btnExportCsv" href="<?= baseUrl('purchase_view.php?id=' . $purchase['id'] . '&export=csv') ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export CSV</span>
    </a>
  </div>
</div>

<!-- Adjustable Layout, Columns & Details Bar (Hidden during Print) -->
<div class="export-adjust-bar no-print" style="max-width: 960px;">
  <div class="export-adjust-grid">
    <div style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-muted);">
      Adjust Bill Layout &amp; Details:
    </div>

    <div style="display: flex; gap: 0.5rem; align-items: center;">
      <label for="optPaper" style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted);">Paper:</label>
      <select id="optPaper" class="form-control form-control-sm" style="width: auto; font-size: 0.8rem; padding: 0.25rem 0.5rem;">
        <option value="a4_p" <?= ($opts['paper'] === 'a4_p') ? 'selected' : '' ?>>A4 Portrait</option>
        <option value="a4_l" <?= ($opts['paper'] === 'a4_l') ? 'selected' : '' ?>>A4 Landscape</option>
        <option value="thermal" <?= ($opts['paper'] === 'thermal') ? 'selected' : '' ?>>Thermal 80mm</option>
      </select>
    </div>

    <div style="display: flex; gap: 0.5rem; align-items: center;">
      <label for="optDensity" style="font-size: 0.78rem; font-weight: 600; color: var(--text-muted);">Spacing:</label>
      <select id="optDensity" class="form-control form-control-sm" style="width: auto; font-size: 0.8rem; padding: 0.25rem 0.5rem;">
        <option value="normal" <?= ($opts['density'] === 'normal') ? 'selected' : '' ?>>Standard</option>
        <option value="compact" <?= ($opts['density'] === 'compact') ? 'selected' : '' ?>>Compact</option>
      </select>
    </div>

    <div class="export-toggle-group">
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_sku" data-target=".col-sku" <?= $opts['show_sku'] ? 'checked' : '' ?>> SKU</label>
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_category" data-target=".col-category" <?= $opts['show_category'] ? 'checked' : '' ?>> Category</label>
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_landed" data-target=".col-landed" <?= $opts['show_landed'] ? 'checked' : '' ?>> Landed Cost</label>
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_retail" data-target=".col-retail" <?= $opts['show_retail'] ? 'checked' : '' ?>> Retail Price</label>
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_supplier_extra" data-target=".blk-supplier-extra" <?= $opts['show_supplier_extra'] ? 'checked' : '' ?>> Supplier Info</label>
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_payments" data-target=".blk-payments" <?= $opts['show_payments'] ? 'checked' : '' ?>> Payments</label>
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_notes" data-target=".blk-notes" <?= $opts['show_notes'] ? 'checked' : '' ?>> Notes</label>
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_signatures" data-target=".blk-signatures" <?= $opts['show_signatures'] ? 'checked' : '' ?>> Signatures</label>
    </div>
  </div>
</div>

<!-- Purchase Bill Document Container -->
<div id="billDocumentContainer" class="invoice-container <?= ($opts['paper'] === 'a4_l') ? 'paper-landscape' : (($opts['paper'] === 'thermal') ? 'paper-thermal' : '') ?> <?= ($opts['density'] === 'compact') ? 'density-compact' : '' ?>" style="max-width: 900px;">

  <!-- Bill Header -->
  <div class="invoice-header">
    <div class="invoice-brand">
      <h2><?= htmlspecialchars($currentBusiness['name'] ?: APP_NAME) ?></h2>
      <div style="font-size: 0.85rem; color: var(--text-muted); line-height: 1.45;">
        <div><strong>Consignee / Store:</strong> <?= htmlspecialchars($currentBusiness['name'] ?: 'StockSense Store') ?></div>
        <?php if (!empty($currentBusiness['owner_name'])): ?>
          <div>Proprietor: <?= htmlspecialchars($currentBusiness['owner_name']) ?></div>
        <?php endif; ?>
        <?php if (!empty($currentBusiness['address'])): ?>
          <div><?= nl2br(htmlspecialchars($currentBusiness['address'])) ?></div>
        <?php endif; ?>
        <?php if (!empty($currentBusiness['phone'])): ?>
          <div>Phone: <?= htmlspecialchars($currentBusiness['phone']) ?></div>
        <?php endif; ?>
        <?php if (!empty($currentBusiness['gstin'])): ?>
          <div style="font-weight: 600; color: var(--text-main);">GSTIN: <?= htmlspecialchars($currentBusiness['gstin']) ?></div>
        <?php endif; ?>
      </div>
    </div>

    <div class="invoice-title">
      <h1 style="color: var(--primary);">PURCHASE ORDER BILL</h1>
      <div style="font-size: 0.8rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; margin-bottom: 0.45rem;">Inward Stock &amp; Supplier Order</div>

      <div style="font-size: 0.9rem; line-height: 1.5;">
        <div><strong>PO / Bill #:</strong> <span style="font-family: monospace; color: var(--primary); font-weight: 700;"><?= htmlspecialchars($purchase['invoice_no']) ?></span></div>
        <div><strong>Purchase Date:</strong> <?= formatDate($purchase['purchase_date']) ?></div>
        <div><strong>Payment Mode:</strong> <?= htmlspecialchars($purchase['payment_method']) ?></div>
      </div>
    </div>
  </div>

  <!-- Parties: Supplier (Vendor) & Settlement Status -->
  <div class="invoice-parties">
    <div>
      <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted); font-weight: 700; margin-bottom: 0.3rem;">
        Supplier / Vendor Details:
      </div>
      <div style="font-size: 1.05rem; font-weight: 700; color: var(--text-main);">
        <?= htmlspecialchars($purchase['supplier_company'] ?: $purchase['supplier_name'] ?: 'Unknown Vendor') ?>
      </div>
      <div style="font-size: 0.85rem; color: var(--text-muted); line-height: 1.45; margin-top: 0.2rem;">
        <?php if (!empty($purchase['supplier_name'])): ?>
          <div>Contact: <?= htmlspecialchars($purchase['supplier_name']) ?></div>
        <?php endif; ?>
        <div class="blk-supplier-extra <?= $opts['show_supplier_extra'] ? '' : 'is-hidden-col' ?>">
          <?php if (!empty($purchase['supplier_phone'])): ?>
            <div>Mobile: <?= htmlspecialchars($purchase['supplier_phone']) ?></div>
          <?php endif; ?>
          <?php if (!empty($purchase['supplier_email'])): ?>
            <div>Email: <?= htmlspecialchars($purchase['supplier_email']) ?></div>
          <?php endif; ?>
          <?php if (!empty($purchase['supplier_gstin'])): ?>
            <div style="font-weight: 600; color: var(--text-main);">GSTIN: <?= htmlspecialchars($purchase['supplier_gstin']) ?></div>
          <?php endif; ?>
          <?php if (!empty($purchase['supplier_address'])): ?>
            <div style="margin-top: 0.15rem;"><?= nl2br(htmlspecialchars($purchase['supplier_address'])) ?></div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div style="text-align: right;">
      <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted); font-weight: 700; margin-bottom: 0.35rem;">
        Bill Settlement Status:
      </div>

      <?php if ($purchase['payment_status'] === 'paid'): ?>
        <span class="badge badge-success" style="font-size: 0.85rem; padding: 0.3rem 0.75rem;">
          SETTLED / FULLY PAID
        </span>
      <?php elseif ($purchase['payment_status'] === 'partial'): ?>
        <span class="badge badge-warning" style="font-size: 0.85rem; padding: 0.3rem 0.75rem;">
          PARTIALLY PAID
        </span>
      <?php else: ?>
        <span class="badge badge-danger" style="font-size: 0.85rem; padding: 0.3rem 0.75rem;">
          UNPAID CREDIT
        </span>
      <?php endif; ?>

      <?php if ($due > 0 && $purchase['due_date']): ?>
        <div style="margin-top: 0.5rem;">
          <div style="font-size: 0.8rem; font-weight: 600; color: var(--text-muted);">
            Payment Due Date: <?= formatDate($purchase['due_date']) ?>
          </div>
          <?php if ($days < 0): ?>
            <div style="margin-top: 0.25rem;"><span class="badge badge-danger">Overdue by <?= abs($days) ?> days</span></div>
          <?php elseif ($days === 0): ?>
            <div style="margin-top: 0.25rem;"><span class="badge badge-warning">Due Today!</span></div>
          <?php else: ?>
            <div style="margin-top: 0.25rem;"><span class="badge badge-info">Due in <?= $days ?> days</span></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Itemized Products Table (Auto-Adjustable Columns) -->
  <div class="table-responsive" style="margin-bottom: 1.5rem;">
    <table class="table">
      <thead>
        <tr style="background: #f8fafc;">
          <th style="width: 4%;">#</th>
          <th>Inward Product Description</th>
          <th class="col-sku <?= $opts['show_sku'] ? '' : 'is-hidden-col' ?>">SKU</th>
          <th class="col-category <?= $opts['show_category'] ? '' : 'is-hidden-col' ?>">Category</th>
          <th class="text-center">Qty Inward</th>
          <th class="text-right">Unit Cost</th>
          <th class="text-right col-landed <?= $opts['show_landed'] ? '' : 'is-hidden-col' ?>">Landed / Unit</th>
          <th class="text-right col-retail <?= $opts['show_retail'] ? '' : 'is-hidden-col' ?>">Retail Price</th>
          <th class="text-right">Line Total</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($items)): ?>
          <tr>
            <td colspan="9" class="text-center" style="padding: 2rem; color: var(--text-muted);">
              Lump-sum consignment record with no itemized rows.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($items as $idx => $item):
            $landedCost = (!empty($item['landed_cost']) && (float)$item['landed_cost'] > 0) ? (float)$item['landed_cost'] : (float)$item['unit_price'];
            $allocExtra = (float)($item['allocated_cost'] ?? 0);
            $retailPrice = (float)($item['selling_price'] ?? 0);
          ?>
            <tr>
              <td><?= $idx + 1 ?></td>
              <td>
                <div style="font-weight: 600; color: var(--text-main);"><?= htmlspecialchars($item['item_name']) ?></div>
              </td>
              <td class="col-sku <?= $opts['show_sku'] ? '' : 'is-hidden-col' ?>" style="font-size: 0.78rem; font-family: monospace; color: var(--text-muted);">
                <?= htmlspecialchars($item['product_sku'] ?: '-') ?>
              </td>
              <td class="col-category <?= $opts['show_category'] ? '' : 'is-hidden-col' ?>" style="font-size: 0.8rem;">
                <?= htmlspecialchars($item['category_name'] ?: '-') ?>
              </td>
              <td class="text-center" style="font-weight: 700;">
                <?= formatQty($item['quantity'], $item['item_unit']) ?>
              </td>
              <td class="text-right">
                <?= formatCurrency($item['unit_price']) ?>
              </td>
              <td class="text-right col-landed <?= $opts['show_landed'] ? '' : 'is-hidden-col' ?>">
                <div><?= formatCurrency($landedCost) ?></div>
                <?php if ($allocExtra > 0): ?>
                  <div style="font-size: 0.7rem; color: var(--text-muted);">+<?= formatCurrency($allocExtra) ?> extra</div>
                <?php endif; ?>
              </td>
              <td class="text-right col-retail <?= $opts['show_retail'] ? '' : 'is-hidden-col' ?>" style="color: var(--success); font-weight: 600;">
                <?= ($retailPrice > 0) ? formatCurrency($retailPrice) : '-' ?>
              </td>
              <td class="text-right" style="font-weight: 600;">
                <?= formatCurrency($item['subtotal']) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($items)): ?>
        <tfoot>
          <tr style="background: #f8fafc; font-weight: 700;">
            <td></td>
            <td>Total Items: <?= count($items) ?></td>
            <td class="col-sku <?= $opts['show_sku'] ? '' : 'is-hidden-col' ?>"></td>
            <td class="col-category <?= $opts['show_category'] ? '' : 'is-hidden-col' ?>"></td>
            <td class="text-center"><?= formatQty($totalUnitsQty) ?> units</td>
            <td class="text-right"></td>
            <td class="text-right col-landed <?= $opts['show_landed'] ? '' : 'is-hidden-col' ?>">
              <?= ($totalAllocatedSum > 0) ? '+' . formatCurrency($totalAllocatedSum) : '' ?>
            </td>
            <td class="text-right col-retail <?= $opts['show_retail'] ? '' : 'is-hidden-col' ?>"></td>
            <td class="text-right" style="font-size: 0.95rem;"><?= formatCurrency($itemsSubtotalSum) ?></td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>

  <!-- Calculation & Dues Summary -->
  <div style="display: flex; justify-content: flex-end; margin-bottom: 1.5rem;">
    <div style="width: 340px; max-width: 100%; background: #f8fafc; padding: 1.15rem; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
      <?php if (!empty($purchase['subtotal']) && (float)$purchase['subtotal'] > 0): ?>
        <div class="summary-row" style="padding: 0.25rem 0; display: flex; justify-content: space-between;">
          <span style="color: var(--text-muted); font-size: 0.8125rem;">Wholesale Subtotal</span>
          <span style="font-weight: 600;"><?= formatCurrency($purchase['subtotal']) ?></span>
        </div>
      <?php endif; ?>

      <?php if (!empty($purchase['additional_cost']) && (float)$purchase['additional_cost'] > 0): ?>
        <div class="summary-row" style="padding: 0.25rem 0; display: flex; justify-content: space-between;">
          <span style="color: var(--text-muted); font-size: 0.8125rem;">Freight / Transport / Handling</span>
          <span style="font-weight: 600;">+ <?= formatCurrency($purchase['additional_cost']) ?></span>
        </div>
      <?php endif; ?>

      <?php if (!empty($purchase['tax_amount']) && (float)$purchase['tax_amount'] > 0): ?>
        <div class="summary-row" style="padding: 0.25rem 0; display: flex; justify-content: space-between;">
          <span style="color: var(--text-muted); font-size: 0.8125rem;">Additional Tax / Surcharge</span>
          <span style="font-weight: 600;">+ <?= formatCurrency($purchase['tax_amount']) ?></span>
        </div>
      <?php endif; ?>

      <div class="summary-row" style="padding: 0.35rem 0; display: flex; justify-content: space-between; border-top: 1px dashed var(--border-color); margin-top: 0.25rem;">
        <span style="color: var(--text-main); font-weight: 600;">Total Purchase Amount</span>
        <span style="font-weight: 700; font-size: 1.05rem;"><?= formatCurrency($purchase['total_amount']) ?></span>
      </div>

      <div class="summary-row" style="padding: 0.35rem 0; display: flex; justify-content: space-between; color: var(--success);">
        <span style="font-weight: 500;">Paid to Date</span>
        <span style="font-weight: 700;">- <?= formatCurrency($purchase['paid_amount']) ?></span>
      </div>

      <div class="summary-row total" style="padding-top: 0.65rem; margin-top: 0.45rem; border-top: 2px solid var(--border-color); display: flex; justify-content: space-between;">
        <span style="font-weight: 700; color: <?= ($due > 0) ? 'var(--danger)' : 'var(--text-main)' ?>;">Outstanding Due</span>
        <span style="font-weight: 800; font-size: 1.2rem; color: <?= ($due > 0) ? 'var(--danger)' : 'var(--success)' ?>;">
          <?= formatCurrency($due) ?>
        </span>
      </div>
    </div>
  </div>

  <!-- Notes & Stock Integrity -->
  <div class="blk-notes <?= $opts['show_notes'] ? '' : 'is-hidden-col' ?>">
    <?php if (!empty($purchase['notes'])): ?>
      <div style="margin-bottom: 1rem; padding: 0.7rem 0.95rem; background: #f1f5f9; border-left: 3px solid var(--primary); font-size: 0.8125rem;">
        <strong>Consignment / PO Notes:</strong> <?= htmlspecialchars($purchase['notes']) ?>
      </div>
    <?php endif; ?>

    <div style="padding: 0.7rem 0.95rem; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: var(--radius-sm); font-size: 0.8125rem; color: #065f46; display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1.5rem;">
      <svg width="17" height="17" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      <div>
        <strong>Stock Integration Verified:</strong> Purchased product quantities are added to inventory upon confirmation. Payment settlements do not alter stock.
      </div>
    </div>
  </div>

  <!-- Specific Payment Disbursements For This Purchase Order -->
  <div class="blk-payments <?= $opts['show_payments'] ? '' : 'is-hidden-col' ?>" style="margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px solid var(--border-color);">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
      <h3 style="font-size: 0.95rem; font-weight: 700; color: var(--text-main); margin: 0;">
        Payment Disbursement History for PO #<?= htmlspecialchars($purchase['invoice_no']) ?>
      </h3>
      <?php if ($due > 0): ?>
        <a href="<?= baseUrl('supplier_payment.php?purchase_id=' . $purchase['id'] . '&supplier_id=' . $purchase['supplier_id']) ?>" class="btn btn-success btn-sm no-print">
          + Record Settlement
        </a>
      <?php endif; ?>
    </div>

    <?php if (empty($payments)): ?>
      <div style="padding: 0.85rem 1rem; background: #fff5f5; border: 1px solid #fed7d7; border-radius: var(--radius-sm); font-size: 0.8125rem; color: #9b2c2c;">
        No payment disbursements recorded yet for this purchase bill. Full amount of <?= formatCurrency($due) ?> is outstanding.
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table" style="font-size: 0.8125rem;">
          <thead>
            <tr style="background: #f8fafc;">
              <th>Payment Date</th>
              <th>Mode</th>
              <th>Reference #</th>
              <th>Remarks</th>
              <th class="text-right">Amount Disbursed</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($payments as $pay): ?>
              <tr>
                <td><?= formatDate($pay['payment_date']) ?></td>
                <td><span class="badge badge-secondary"><?= htmlspecialchars($pay['payment_method']) ?></span></td>
                <td style="font-family: monospace;"><?= htmlspecialchars($pay['reference_no'] ?: '-') ?></td>
                <td style="color: var(--text-muted);"><?= htmlspecialchars($pay['notes'] ?: '-') ?></td>
                <td class="text-right" style="font-weight: 700; color: var(--success);">
                  <?= formatCurrency($pay['amount']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr style="background: #f8fafc; font-weight: 700;">
              <td colspan="4" class="text-right">Total Disbursed:</td>
              <td class="text-right" style="color: var(--success); font-size: 0.95rem;">
                <?= formatCurrency($purchase['paid_amount']) ?>
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Formal Signatures -->
  <div class="signatures-row blk-signatures <?= $opts['show_signatures'] ? '' : 'is-hidden-col' ?>">
    <div class="signature-slot">Supplier / Vendor Signature</div>
    <div class="signature-slot">Store Receiver / Authorized Signatory</div>
  </div>

  <div class="invoice-footer-note">
    <p>StockSense Purchase Management &amp; Inventory Control System</p>
    <div style="font-size: 0.75rem; color: var(--text-subtle); margin-top: 0.35rem;">
      Purchase order generated on <?= formatDate($purchase['purchase_date']) ?> &bull; Printed on <?= date('d M Y, h:i A') ?>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const poId = <?= (int)$purchase['id'] ?>;
  const basePath = <?= json_encode(baseUrl('purchase_view.php')) ?>;
  const container = document.getElementById('billDocumentContainer');
  const paperSel = document.getElementById('optPaper');
  const densitySel = document.getElementById('optDensity');
  const toggles = document.querySelectorAll('.adj-toggle');
  const btnPdf = document.getElementById('btnDownloadPdf');
  const btnCsv = document.getElementById('btnExportCsv');
  const pageStyleEl = document.getElementById('dynamicPrintPageStyle');

  function syncAdjustments() {
    const params = new URLSearchParams();
    params.set('id', String(poId));
    params.set('paper', paperSel.value);
    params.set('density', densitySel.value);

    // Apply layout classes
    container.classList.remove('paper-landscape', 'paper-thermal', 'density-compact');
    document.body.classList.remove('print-compact');

    if (paperSel.value === 'a4_l') {
      container.classList.add('paper-landscape');
      pageStyleEl.textContent = '@media print { @page { size: A4 landscape; margin: 9mm; } }';
    } else if (paperSel.value === 'thermal') {
      container.classList.add('paper-thermal');
      pageStyleEl.textContent = '@media print { @page { size: 80mm auto; margin: 3mm; } }';
    } else {
      pageStyleEl.textContent = '@media print { @page { size: A4 portrait; margin: 10mm; } }';
    }

    if (densitySel.value === 'compact') {
      container.classList.add('density-compact');
      document.body.classList.add('print-compact');
    }

    // Apply toggles
    toggles.forEach(cb => {
      const key = cb.dataset.key;
      const sel = cb.dataset.target;
      const checked = cb.checked;
      params.set(key, checked ? '1' : '0');
      document.querySelectorAll(sel).forEach(el => {
        el.classList.toggle('is-hidden-col', !checked);
      });
    });

    // Update PDF & CSV links dynamically
    const pdfParams = new URLSearchParams(params.toString());
    pdfParams.set('export', 'pdf');
    btnPdf.href = basePath + '?' + pdfParams.toString();

    const csvParams = new URLSearchParams(params.toString());
    csvParams.set('export', 'csv');
    btnCsv.href = basePath + '?' + csvParams.toString();
  }

  paperSel.addEventListener('change', syncAdjustments);
  densitySel.addEventListener('change', syncAdjustments);
  toggles.forEach(cb => cb.addEventListener('change', syncAdjustments));
  syncAdjustments();
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
