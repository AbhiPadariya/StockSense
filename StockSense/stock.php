<?php
// stock.php - Stock Hub: Stock In, Stock Out, Adjustments & Full History Log

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Stock Movements';

$preSelectedProdId = (int)($_GET['product_id'] ?? 0);
$preAction = trim($_GET['action'] ?? '');

$filterProduct = (int)($_GET['filter_product'] ?? 0);
$filterType = trim($_GET['filter_type'] ?? '');
$filterDate = trim($_GET['filter_date'] ?? '');

// Fetch all active products for dropdowns
$stmtAllProds = $pdo->prepare("SELECT id, name, sku, unit, stock_quantity FROM products WHERE business_id = ? AND status = 'active' ORDER BY name ASC");
$stmtAllProds->execute([$businessId]);
$allProducts = $stmtAllProds->fetchAll();

// Handle Stock Adjustment POST
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['stock_action'])) {
    validateCsrf();

    $productId = (int)($_POST['product_id'] ?? 0);
    $type = trim($_POST['movement_type'] ?? '');
    $qty = (float)($_POST['quantity'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');

    // Allowed movement types in manual hub
    $allowedTypes = ['STOCK_IN', 'STOCK_OUT', 'ADJUSTMENT', 'DAMAGED'];

    if (!in_array($type, $allowedTypes)) {
        $errors[] = 'Invalid stock movement type selected.';
    }
    if ($productId <= 0) {
        $errors[] = 'Please select a valid product.';
    }

    // Fetch product current stock
    $stmtP = $pdo->prepare("SELECT id, name, sku, unit, stock_quantity FROM products WHERE id = ? AND business_id = ? FOR UPDATE");

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            $stmtP->execute([$productId, $businessId]);
            $prod = $stmtP->fetch();

            if (!$prod) {
                throw new Exception('Product not found or access denied.');
            }

            $currentStock = (float)$prod['stock_quantity'];
            $newStock = $currentStock;
            $movementQty = $qty;

            if ($type === 'STOCK_IN') {
                if ($qty <= 0) throw new Exception('Quantity to add must be greater than zero.');
                $newStock = $currentStock + $qty;
                $movementQty = $qty;
            } elseif ($type === 'STOCK_OUT' || $type === 'DAMAGED') {
                if ($qty <= 0) throw new Exception('Quantity to deduct must be greater than zero.');
                if ($qty > $currentStock) throw new Exception('Cannot deduct ' . $qty . ' ' . $prod['unit'] . '. Current stock is only ' . $currentStock . '.');
                $newStock = $currentStock - $qty;
                $movementQty = $qty;
            } elseif ($type === 'ADJUSTMENT') {
                if ($qty < 0) throw new Exception('Adjusted stock quantity cannot be negative.');
                $newStock = $qty;
                $movementQty = abs($newStock - $currentStock);
            }

            // Update Product stock quantity
            $stmtUpdate = $pdo->prepare("UPDATE products SET stock_quantity = ? WHERE id = ? AND business_id = ?");
            $stmtUpdate->execute([$newStock, $productId, $businessId]);

            // Record Movement Log
            $stmtLog = $pdo->prepare("INSERT INTO stock_movements (
                business_id, product_id, type, quantity, previous_stock, new_stock, notes, created_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmtLog->execute([
                $businessId,
                $productId,
                $type,
                $movementQty,
                $currentStock,
                $newStock,
                $notes ?: ($type . ' recorded manually'),
                $currentUser['name']
            ]);

            $pdo->commit();

            setFlash('success', 'Stock updated for "' . htmlspecialchars($prod['name']) . '". New balance: ' . formatQty($newStock, $prod['unit']));
            redirect('stock.php?filter_product=' . $productId);

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $e->getMessage();
        }
    }
}

// Fetch Stock Movement History
$historyQuery = "SELECT 
    sm.*,
    p.name as product_name,
    p.sku as product_sku,
    p.unit as product_unit
FROM stock_movements sm
JOIN products p ON sm.product_id = p.id
WHERE sm.business_id = ?";

$hParams = [$businessId];

if ($filterProduct > 0) {
    $historyQuery .= " AND sm.product_id = ?";
    $hParams[] = $filterProduct;
}

if (!empty($filterType)) {
    $historyQuery .= " AND sm.type = ?";
    $hParams[] = $filterType;
}

if (!empty($filterDate)) {
    $historyQuery .= " AND DATE(sm.created_at) = ?";
    $hParams[] = $filterDate;
}

$historyQuery .= " ORDER BY sm.id DESC LIMIT 100";

$stmtHistory = $pdo->prepare($historyQuery);
$stmtHistory->execute($hParams);
$movements = $stmtHistory->fetchAll();

$exportMode = $_GET['export'] ?? '';
$metaRows = [
    ['Report', 'Stock Movements & Adjustments Audit Log'],
    ['Store', $currentBusiness['name'] ?: APP_NAME],
    ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
    ['Generated On', date('d M Y, h:i A')],
    ['Entries', count($movements)]
];

// CSV Export for Stock Movements
if ($exportMode === 'csv') {
    $rows = [];
    foreach ($movements as $m) {
        $rows[] = [
            $m['id'],
            formatDate($m['created_at'], true),
            $m['product_name'],
            $m['product_sku'],
            $m['type'],
            number_format((float)$m['quantity'], 2, '.', ''),
            number_format((float)$m['previous_stock'], 2, '.', ''),
            number_format((float)$m['new_stock'], 2, '.', ''),
            $m['notes'],
            $m['created_by']
        ];
    }
    exportStructuredCsv(
        'StockSense_Movements_' . date('Ymd_His') . '.csv',
        ['ID', 'Date Time', 'Product', 'SKU', 'Movement Type', 'Quantity', 'Previous Stock', 'New Stock', 'Reason/Notes', 'Logged By'],
        $rows,
        $metaRows
    );
}

// PDF Export for Stock Movements
if ($exportMode === 'pdf') {
    $opts = parsePdfExportOptions(['paper' => 'a4_l', 'density' => 'normal', 'show_summary' => '0']);
    $cols = [
        ['label' => 'Date Time', 'weight' => 16, 'align' => 'L'],
        ['label' => 'Product', 'weight' => 24, 'align' => 'L'],
        ['label' => 'SKU', 'weight' => 11, 'align' => 'L'],
        ['label' => 'Type', 'weight' => 11, 'align' => 'C'],
        ['label' => 'Qty Change', 'weight' => 9, 'align' => 'R'],
        ['label' => 'Prev -> New', 'weight' => 13, 'align' => 'C'],
        ['label' => 'Reason / Notes', 'weight' => 16, 'align' => 'L'],
    ];
    $pdfRows = [];
    foreach ($movements as $m) {
        $pdfRows[] = [
            formatDate($m['created_at'], true),
            $m['product_name'],
            $m['product_sku'] ?: '-',
            $m['type'],
            formatQty($m['quantity']),
            formatQty($m['previous_stock']) . ' -> ' . formatQty($m['new_stock']),
            $m['notes'] ?: '-'
        ];
    }
    exportReportPdf($currentBusiness, 'Stock Movements Audit Log', 'Inventory Additions, Sales Deductions & Adjustments', [], $cols, $pdfRows, $opts, [], 'StockSense_Movements_' . date('Ymd_His') . '.pdf');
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
      <div style="font-size: 13pt; font-weight: 800;">STOCK MOVEMENTS &amp; AUDIT LOG</div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<div class="no-print" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.2rem; font-weight: 700;">Stock Movements &amp; Adjustments</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">Perform manual stock adjustments, record damaged items, and audit inventory movements.</p>
  </div>
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print</span>
    </button>
    <a href="<?= baseUrl('stock.php?' . http_build_query(array_merge($_GET, ['export' => 'pdf']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>
    <a href="<?= baseUrl('stock.php?' . http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export History CSV</span>
    </a>
    <a href="<?= baseUrl('products.php') ?>" class="btn btn-secondary btn-sm">
      View Products
    </a>
  </div>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger no-print" style="margin-bottom: 1.25rem;">
    <ul style="padding-left: 1.2rem; margin: 0;">
      <?php foreach ($errors as $err): ?>
        <li><?= htmlspecialchars($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<!-- Quick Stock Action Card -->
<div class="card no-print">
  <div class="card-header">
    <div class="card-title">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
      <span>Record Stock Movement</span>
    </div>
  </div>
  <div class="card-body">
    <form method="POST" action="<?= baseUrl('stock.php') ?>" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; align-items: flex-end;">
      <?= csrfField() ?>
      <input type="hidden" name="stock_action" value="1">

      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label" for="product_id">Select Product <span class="required">*</span></label>
        <select id="product_id" name="product_id" class="form-control" required onchange="updateSelectedProductStock(this)">
          <option value="">-- Choose Product --</option>
          <?php foreach ($allProducts as $p): ?>
            <option value="<?= $p['id'] ?>" data-stock="<?= $p['stock_quantity'] ?>" data-unit="<?= htmlspecialchars($p['unit']) ?>" <?= ($preSelectedProdId === (int)$p['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($p['name']) ?> (Current: <?= formatQty($p['stock_quantity'], $p['unit']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label" for="movement_type">Action Type <span class="required">*</span></label>
        <select id="movement_type" name="movement_type" class="form-control" required onchange="updateQuantityLabel(this)">
          <option value="STOCK_IN" <?= ($preAction === 'in') ? 'selected' : '' ?>>Stock In (Add Quantity)</option>
          <option value="STOCK_OUT" <?= ($preAction === 'out') ? 'selected' : '' ?>>Stock Out (Deduct Quantity)</option>
          <option value="DAMAGED">Damaged / Expired / Lost</option>
          <option value="ADJUSTMENT">Stock Adjustment (Set Exact Count)</option>
        </select>
      </div>

      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label" for="quantity" id="qtyLabel">Quantity <span class="required">*</span></label>
        <input type="number" step="0.01" min="0.01" id="quantity" name="quantity" class="form-control" placeholder="Quantity" required>
      </div>

      <div class="form-group" style="margin-bottom: 0;">
        <label class="form-label" for="notes">Reason / Notes</label>
        <input type="text" id="notes" name="notes" class="form-control" placeholder="e.g. Audit correction, delivery">
      </div>

      <div>
        <button type="submit" class="btn btn-primary btn-block" style="padding: 0.6rem;">
          Apply Movement
        </button>
      </div>
    </form>
  </div>
</div>

<!-- History Log Filter & Table -->
<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      <span>Stock Movement History Log</span>
    </div>
  </div>
  <div class="card-body no-print" style="border-bottom: 1px solid var(--border-color); padding: 0.75rem 1.25rem;">
    <form method="GET" action="<?= baseUrl('stock.php') ?>" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: flex-end;">
      
      <div style="flex: 2; min-width: 200px;">
        <label class="form-label" style="font-size: 0.75rem; margin-bottom: 0.25rem;">Filter by Product</label>
        <select name="filter_product" class="form-control">
          <option value="">All Products</option>
          <?php foreach ($allProducts as $p): ?>
            <option value="<?= $p['id'] ?>" <?= ($filterProduct === (int)$p['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($p['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="flex: 1; min-width: 150px;">
        <label class="form-label" style="font-size: 0.75rem; margin-bottom: 0.25rem;">Movement Type</label>
        <select name="filter_type" class="form-control">
          <option value="">All Movement Types</option>
          <option value="SALE" <?= ($filterType === 'SALE') ? 'selected' : '' ?>>Sales</option>
          <option value="PURCHASE" <?= ($filterType === 'PURCHASE') ? 'selected' : '' ?>>Purchases</option>
          <option value="STOCK_IN" <?= ($filterType === 'STOCK_IN') ? 'selected' : '' ?>>Stock In</option>
          <option value="STOCK_OUT" <?= ($filterType === 'STOCK_OUT') ? 'selected' : '' ?>>Stock Out</option>
          <option value="ADJUSTMENT" <?= ($filterType === 'ADJUSTMENT') ? 'selected' : '' ?>>Adjustments</option>
          <option value="DAMAGED" <?= ($filterType === 'DAMAGED') ? 'selected' : '' ?>>Damaged / Expired</option>
        </select>
      </div>

      <div style="flex: 1; min-width: 140px;">
        <label class="form-label" style="font-size: 0.75rem; margin-bottom: 0.25rem;">Date</label>
        <input type="date" name="filter_date" class="form-control" value="<?= htmlspecialchars($filterDate) ?>">
      </div>

      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-primary btn-sm">Apply</button>
        <?php if ($filterProduct || $filterType || $filterDate): ?>
          <a href="<?= baseUrl('stock.php') ?>" class="btn btn-secondary btn-sm">Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Date & Time</th>
          <th>Product / SKU</th>
          <th>Type</th>
          <th class="text-right">Qty Change</th>
          <th class="text-center">Previous &rarr; New</th>
          <th>Reason / Notes</th>
          <th>Logged By</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($movements)): ?>
          <tr>
            <td colspan="7" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">
              No stock movements recorded matching current filters.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($movements as $m): 
            $typeClass = 'secondary';
            $typeSign = '+';
            if ($m['type'] === 'SALE' || $m['type'] === 'STOCK_OUT') {
                $typeClass = 'warning';
                $typeSign = '-';
            } elseif ($m['type'] === 'PURCHASE' || $m['type'] === 'STOCK_IN') {
                $typeClass = 'success';
                $typeSign = '+';
            } elseif ($m['type'] === 'DAMAGED') {
                $typeClass = 'danger';
                $typeSign = '-';
            } elseif ($m['type'] === 'ADJUSTMENT') {
                $typeClass = 'info';
                $typeSign = '~';
            }
          ?>
            <tr>
              <td style="font-size: 0.8125rem; white-space: nowrap;">
                <?= formatDate($m['created_at'], true) ?>
              </td>
              <td>
                <div style="font-weight: 600;"><?= htmlspecialchars($m['product_name']) ?></div>
                <div style="font-size: 0.75rem; color: var(--text-muted); font-family: monospace;"><?= htmlspecialchars($m['product_sku']) ?></div>
              </td>
              <td>
                <span class="badge badge-<?= $typeClass ?>"><?= htmlspecialchars($m['type']) ?></span>
              </td>
              <td class="text-right" style="font-weight: 700; color: <?= ($typeSign === '+') ? 'var(--success)' : (($typeSign === '-') ? 'var(--danger)' : 'var(--info-text)') ?>;">
                <?= $typeSign . ' ' . formatQty($m['quantity'], $m['product_unit']) ?>
              </td>
              <td class="text-center" style="font-size: 0.8125rem;">
                <span style="color: var(--text-muted);"><?= formatQty($m['previous_stock']) ?></span>
                &rarr;
                <strong style="color: var(--text-main);"><?= formatQty($m['new_stock'], $m['product_unit']) ?></strong>
              </td>
              <td style="font-size: 0.8125rem; color: var(--text-muted);">
                <?= htmlspecialchars($m['notes'] ?: '-') ?>
              </td>
              <td style="font-size: 0.8125rem;">
                <?= htmlspecialchars($m['created_by'] ?: 'System') ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
function updateQuantityLabel(select) {
  const lbl = document.getElementById('qtyLabel');
  if (select.value === 'ADJUSTMENT') {
    lbl.innerHTML = 'New Exact Stock Count <span class="required">*</span>';
  } else if (select.value === 'STOCK_IN') {
    lbl.innerHTML = 'Quantity to Add <span class="required">*</span>';
  } else {
    lbl.innerHTML = 'Quantity to Deduct <span class="required">*</span>';
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

