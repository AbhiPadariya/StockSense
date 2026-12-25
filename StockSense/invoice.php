<?php
// invoice.php - Recreated Adjustable Tax Invoice View, Print, PDF & CSV Export

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Tax Invoice';

$id = (int)($_GET['id'] ?? 0);

// Fetch sale belonging strictly to current business
$stmt = $pdo->prepare("SELECT 
    s.*,
    c.name as customer_name,
    c.phone as customer_phone,
    c.email as customer_email,
    c.address as customer_address
FROM sales s
LEFT JOIN customers c ON s.customer_id = c.id
WHERE s.id = ? AND s.business_id = ?");
$stmt->execute([$id, $businessId]);
$sale = $stmt->fetch();

if (!$sale) {
    setFlash('danger', 'Invoice not found or access denied.');
    redirect('sales.php');
}

// Fetch sale items with SKU & Category
$stmtItems = $pdo->prepare("SELECT 
    si.*,
    p.sku as product_sku,
    cat.name as category_name
FROM sale_items si
LEFT JOIN products p ON si.product_id = p.id
LEFT JOIN categories cat ON p.category_id = cat.id
WHERE si.sale_id = ?
ORDER BY si.id ASC");
$stmtItems->execute([$id]);
$items = $stmtItems->fetchAll();

$opts = parsePdfExportOptions([
    'paper' => 'a4_p',
    'density' => 'normal',
    'show_sku' => '1',
    'show_category' => '0',
    'show_customer_extra' => '1',
    'show_notes' => '1',
    'show_signatures' => '1',
]);

// Handle PDF Download
if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    exportSaleInvoicePdf($currentBusiness, $sale, $items, $opts);
}

// Handle Itemized CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $metaRows = [
        ['Document Type', 'Customer Tax Invoice'],
        ['Store Name', $currentBusiness['name'] ?: APP_NAME],
        ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
        ['Invoice No', $sale['invoice_no']],
        ['Invoice Date', formatDate($sale['sale_date'])],
        ['Payment Mode', $sale['payment_method'] ?: 'Cash'],
        ['Customer Name', $sale['customer_name'] ?: 'Walk-in Customer'],
        ['Customer Mobile', $sale['customer_phone'] ?: '-'],
        ['Customer Email', $sale['customer_email'] ?: '-'],
        ['Customer Address', $sale['customer_address'] ?: '-'],
    ];

    $csvHeaders = ['#', 'Item Description'];
    if ($opts['show_sku'])      $csvHeaders[] = 'SKU';
    if ($opts['show_category']) $csvHeaders[] = 'Category';
    $csvHeaders[] = 'Quantity';
    $csvHeaders[] = 'Unit';
    $csvHeaders[] = 'Unit Price';
    $csvHeaders[] = 'Line Total';

    $csvRows = [];
    foreach ($items as $idx => $it) {
        $row = [$idx + 1, $it['product_name']];
        if ($opts['show_sku'])      $row[] = $it['product_sku'] ?: '-';
        if ($opts['show_category']) $row[] = $it['category_name'] ?: '-';
        $row[] = number_format((float)$it['quantity'], 2, '.', '');
        $row[] = $it['unit'];
        $row[] = number_format((float)$it['unit_price'], 2, '.', '');
        $row[] = number_format((float)$it['subtotal'], 2, '.', '');
        $csvRows[] = $row;
    }

    $summaryRows = [
        ['SUMMARY', 'Subtotal', number_format((float)$sale['subtotal'], 2, '.', '')],
        ['SUMMARY', 'Discount (' . (float)$sale['discount_percent'] . '%)', '-' . number_format((float)$sale['discount'], 2, '.', '')],
        ['SUMMARY', 'GST Tax (' . (float)$sale['tax_percent'] . '%)', number_format((float)$sale['tax'], 2, '.', '')],
        ['SUMMARY', 'Grand Total', number_format((float)$sale['total_amount'], 2, '.', '')],
    ];

    exportStructuredCsv(
        'StockSense_Invoice_' . $sale['invoice_no'] . '.csv',
        $csvHeaders,
        $csvRows,
        $metaRows,
        $summaryRows
    );
}

$totalQty = 0.0;
foreach ($items as $it) {
    $totalQty += (float)$it['quantity'];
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

<!-- Action Toolbar (Hidden when printing) -->
<div class="no-print" style="max-width: 900px; margin: 0 auto 0.85rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <a href="<?= baseUrl('sales.php') ?>" class="btn btn-secondary btn-sm">
      &larr; Back to Invoices
    </a>
    <a href="<?= baseUrl('sale_new.php') ?>" class="btn btn-secondary btn-sm">
      + New Sale
    </a>
  </div>

  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print Invoice</span>
    </button>
    <a id="btnDownloadPdf" href="<?= baseUrl('invoice.php?id=' . $sale['id'] . '&export=pdf') ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>
    <a id="btnExportCsv" href="<?= baseUrl('invoice.php?id=' . $sale['id'] . '&export=csv') ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export CSV</span>
    </a>
  </div>
</div>

<!-- Adjustable Layout & Details Bar (Hidden during Print) -->
<div class="export-adjust-bar no-print" style="max-width: 900px;">
  <div class="export-adjust-grid">
    <div style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--text-muted);">
      Adjust Invoice Layout &amp; Details:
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
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_customer_extra" data-target=".blk-customer-extra" <?= $opts['show_customer_extra'] ? 'checked' : '' ?>> Customer Info</label>
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_notes" data-target=".blk-notes" <?= $opts['show_notes'] ? 'checked' : '' ?>> Notes &amp; Terms</label>
      <label class="export-toggle-pill"><input type="checkbox" class="adj-toggle" data-key="show_signatures" data-target=".blk-signatures" <?= $opts['show_signatures'] ? 'checked' : '' ?>> Signatures</label>
    </div>
  </div>
</div>

<!-- Invoice Card Container -->
<div id="billDocumentContainer" class="invoice-container <?= ($opts['paper'] === 'a4_l') ? 'paper-landscape' : (($opts['paper'] === 'thermal') ? 'paper-thermal' : '') ?> <?= ($opts['density'] === 'compact') ? 'density-compact' : '' ?>" style="max-width: 900px;">

  <!-- Invoice Header -->
  <div class="invoice-header">
    <div class="invoice-brand">
      <h2><?= htmlspecialchars($currentBusiness['name'] ?: APP_NAME) ?></h2>
      <div style="font-size: 0.85rem; color: var(--text-muted); line-height: 1.45;">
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
      <h1>TAX INVOICE</h1>
      <div style="margin-top: 0.45rem; font-size: 0.9rem; line-height: 1.5;">
        <div><strong>Invoice No:</strong> <span style="font-family: monospace; color: var(--primary); font-weight: 700;"><?= htmlspecialchars($sale['invoice_no']) ?></span></div>
        <div><strong>Date:</strong> <?= formatDate($sale['sale_date']) ?></div>
        <div><strong>Payment:</strong> <?= htmlspecialchars($sale['payment_method']) ?> (Paid)</div>
      </div>
    </div>
  </div>

  <!-- Parties (Billed To) -->
  <div class="invoice-parties">
    <div>
      <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted); font-weight: 700; margin-bottom: 0.3rem;">
        Billed To Customer:
      </div>
      <div style="font-size: 1.05rem; font-weight: 700; color: var(--text-main);">
        <?= htmlspecialchars($sale['customer_name'] ?: 'Walk-in Customer') ?>
      </div>
      <div class="blk-customer-extra <?= $opts['show_customer_extra'] ? '' : 'is-hidden-col' ?>" style="font-size: 0.85rem; color: var(--text-muted); line-height: 1.45; margin-top: 0.2rem;">
        <?php if (!empty($sale['customer_phone'])): ?>
          <div>Mobile: <?= htmlspecialchars($sale['customer_phone']) ?></div>
        <?php endif; ?>
        <?php if (!empty($sale['customer_email'])): ?>
          <div>Email: <?= htmlspecialchars($sale['customer_email']) ?></div>
        <?php endif; ?>
        <?php if (!empty($sale['customer_address'])): ?>
          <div>Address: <?= htmlspecialchars($sale['customer_address']) ?></div>
        <?php endif; ?>
      </div>
    </div>

    <div style="text-align: right;">
      <div style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-muted); font-weight: 700; margin-bottom: 0.35rem;">
        Payment Status:
      </div>
      <span class="badge badge-success" style="font-size: 0.85rem; padding: 0.3rem 0.75rem;">
        PAID IN FULL
      </span>
      <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.45rem;">
        Mode: <?= htmlspecialchars($sale['payment_method']) ?>
      </div>
    </div>
  </div>

  <!-- Itemized Table -->
  <div class="table-responsive" style="margin-bottom: 1.5rem;">
    <table class="table">
      <thead>
        <tr style="background: #f8fafc;">
          <th style="width: 5%;">#</th>
          <th>Item Description</th>
          <th class="col-sku <?= $opts['show_sku'] ? '' : 'is-hidden-col' ?>">SKU</th>
          <th class="col-category <?= $opts['show_category'] ? '' : 'is-hidden-col' ?>">Category</th>
          <th class="text-center">Quantity</th>
          <th class="text-right">Unit Price</th>
          <th class="text-right">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($items as $idx => $item): ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td>
              <div style="font-weight: 600;"><?= htmlspecialchars($item['product_name']) ?></div>
            </td>
            <td class="col-sku <?= $opts['show_sku'] ? '' : 'is-hidden-col' ?>" style="font-size: 0.78rem; color: var(--text-muted); font-family: monospace;">
              <?= htmlspecialchars($item['product_sku'] ?: '-') ?>
            </td>
            <td class="col-category <?= $opts['show_category'] ? '' : 'is-hidden-col' ?>" style="font-size: 0.8rem;">
              <?= htmlspecialchars($item['category_name'] ?: '-') ?>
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
      <?php if (!empty($items)): ?>
        <tfoot>
          <tr style="background: #f8fafc; font-weight: 700;">
            <td></td>
            <td>Items: <?= count($items) ?></td>
            <td class="col-sku <?= $opts['show_sku'] ? '' : 'is-hidden-col' ?>"></td>
            <td class="col-category <?= $opts['show_category'] ? '' : 'is-hidden-col' ?>"></td>
            <td class="text-center"><?= formatQty($totalQty) ?> units</td>
            <td class="text-right"></td>
            <td class="text-right" style="font-size: 0.95rem;"><?= formatCurrency($sale['subtotal']) ?></td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>

  <!-- Calculation Summary Table -->
  <div style="display: flex; justify-content: flex-end;">
    <div style="width: 320px; max-width: 100%; background: #f8fafc; padding: 1.1rem; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
      <div class="summary-row" style="padding: 0.3rem 0; display: flex; justify-content: space-between;">
        <span style="color: var(--text-muted);">Subtotal</span>
        <span style="font-weight: 600;"><?= formatCurrency($sale['subtotal']) ?></span>
      </div>

      <?php if ((float)$sale['discount'] > 0): ?>
        <div class="summary-row" style="padding: 0.3rem 0; color: var(--danger); display: flex; justify-content: space-between;">
          <span>Discount (<?= (float)$sale['discount_percent'] ?>%)</span>
          <span>- <?= formatCurrency($sale['discount']) ?></span>
        </div>
      <?php endif; ?>

      <?php if ((float)$sale['tax'] > 0): ?>
        <div class="summary-row" style="padding: 0.3rem 0; color: var(--primary); display: flex; justify-content: space-between;">
          <span>GST Tax (<?= (float)$sale['tax_percent'] ?>%)</span>
          <span>+ <?= formatCurrency($sale['tax']) ?></span>
        </div>
      <?php endif; ?>

      <div class="summary-row total" style="padding-top: 0.65rem; margin-top: 0.4rem; border-top: 2px solid var(--border-color); display: flex; justify-content: space-between; font-weight: 800; font-size: 1.1rem;">
        <span>Grand Total</span>
        <span><?= formatCurrency($sale['total_amount']) ?></span>
      </div>
    </div>
  </div>

  <!-- Notes & Footer Note -->
  <div class="blk-notes <?= $opts['show_notes'] ? '' : 'is-hidden-col' ?>">
    <?php if (!empty($sale['notes'])): ?>
      <div style="margin-top: 1.25rem; padding: 0.7rem 0.95rem; background: #f8fafc; border-left: 3px solid var(--primary); font-size: 0.8125rem;">
        <strong>Note:</strong> <?= htmlspecialchars($sale['notes']) ?>
      </div>
    <?php endif; ?>

    <div class="invoice-footer-note">
      <p><?= htmlspecialchars($currentBusiness['invoice_note'] ?: 'Thank you for shopping with us! Please retain this invoice for your records.') ?></p>
      <div style="font-size: 0.75rem; color: var(--text-subtle); margin-top: 0.35rem;">
        Generated electronically by StockSense on <?= date('d M Y, h:i A') ?>
      </div>
    </div>
  </div>

  <!-- Formal Signatures -->
  <div class="signatures-row blk-signatures <?= $opts['show_signatures'] ? '' : 'is-hidden-col' ?>">
    <div class="signature-slot">Customer Signature</div>
    <div class="signature-slot">Authorized Store Signatory</div>
  </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const saleId = <?= (int)$sale['id'] ?>;
  const basePath = <?= json_encode(baseUrl('invoice.php')) ?>;
  const container = document.getElementById('billDocumentContainer');
  const paperSel = document.getElementById('optPaper');
  const densitySel = document.getElementById('optDensity');
  const toggles = document.querySelectorAll('.adj-toggle');
  const btnPdf = document.getElementById('btnDownloadPdf');
  const btnCsv = document.getElementById('btnExportCsv');
  const pageStyleEl = document.getElementById('dynamicPrintPageStyle');

  function syncAdjustments() {
    const params = new URLSearchParams();
    params.set('id', String(saleId));
    params.set('paper', paperSel.value);
    params.set('density', densitySel.value);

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

    toggles.forEach(cb => {
      const key = cb.dataset.key;
      const sel = cb.dataset.target;
      const checked = cb.checked;
      params.set(key, checked ? '1' : '0');
      document.querySelectorAll(sel).forEach(el => {
        el.classList.toggle('is-hidden-col', !checked);
      });
    });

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
