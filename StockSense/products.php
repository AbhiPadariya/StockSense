<?php
// products.php - Product Catalog & Inventory Listing

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Products & Inventory';

// Filters & Search
$search = trim($_GET['search'] ?? '');
$filterCategory = trim($_GET['category'] ?? '');
$filterStock = trim($_GET['stock'] ?? '');
$filterUnit = trim($_GET['unit'] ?? '');

// Fetch Categories for Filter Dropdown
$stmtCat = $pdo->prepare("SELECT id, name FROM categories WHERE business_id = ? ORDER BY name ASC");
$stmtCat->execute([$businessId]);
$categories = $stmtCat->fetchAll();

// Build Query
$query = "SELECT 
    p.*,
    c.name as category_name,
    s.name as supplier_name,
    s.company as supplier_company
FROM products p
LEFT JOIN categories c ON p.category_id = c.id
LEFT JOIN suppliers s ON p.supplier_id = s.id
WHERE p.business_id = ? AND p.status = 'active'";

$params = [$businessId];

if ($search !== '') {
    $query .= " AND (p.name LIKE ? OR p.sku LIKE ? OR c.name LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($filterCategory !== '') {
    $query .= " AND p.category_id = ?";
    $params[] = (int)$filterCategory;
}

if ($filterUnit !== '') {
    $query .= " AND p.unit = ?";
    $params[] = $filterUnit;
}

if ($filterStock === 'low') {
    $query .= " AND p.stock_quantity <= p.min_stock AND p.stock_quantity > 0";
} elseif ($filterStock === 'out') {
    $query .= " AND p.stock_quantity <= 0";
} elseif ($filterStock === 'in') {
    $query .= " AND p.stock_quantity > p.min_stock";
}

$query .= " ORDER BY p.id DESC";

$stmtProducts = $pdo->prepare($query);
$stmtProducts->execute($params);
$products = $stmtProducts->fetchAll();

$sumStockQty = 0.0;
$sumCostValuation = 0.0;
$sumRetailValuation = 0.0;
foreach ($products as $p) {
    $q = (float)$p['stock_quantity'];
    $sumStockQty += $q;
    $sumCostValuation += ($q * (float)$p['purchase_price']);
    $sumRetailValuation += ($q * (float)$p['selling_price']);
}

$exportMode = $_GET['export'] ?? '';
$metaRows = [
    ['Report', 'Inventory & Products Catalog'],
    ['Store', $currentBusiness['name'] ?: APP_NAME],
    ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
    ['Generated On', date('d M Y, h:i A')],
    ['Total Products', count($products)]
];

// Handle CSV Export
if ($exportMode === 'csv') {
    $rows = [];
    foreach ($products as $p) {
        $q = (float)$p['stock_quantity'];
        $costVal = $q * (float)$p['purchase_price'];
        $retailVal = $q * (float)$p['selling_price'];
        $status = ($q <= 0) ? 'Out of Stock' : (($q <= (float)$p['min_stock']) ? 'Low Stock' : 'In Stock');
        $rows[] = [
            $p['id'],
            $p['name'],
            $p['sku'],
            $p['category_name'] ?: 'Uncategorized',
            $p['supplier_company'] ?: $p['supplier_name'] ?: '-',
            $p['unit'] ?: 'Piece',
            number_format((float)$p['purchase_price'], 2, '.', ''),
            number_format((float)$p['selling_price'], 2, '.', ''),
            number_format($q, 2, '.', ''),
            number_format((float)$p['min_stock'], 2, '.', ''),
            number_format($costVal, 2, '.', ''),
            number_format($retailVal, 2, '.', ''),
            $status
        ];
    }
    $tRow = [
        'TOTAL (' . count($products) . ')', '', '', '', '', '', '', '',
        number_format($sumStockQty, 2, '.', ''), '',
        number_format($sumCostValuation, 2, '.', ''),
        number_format($sumRetailValuation, 2, '.', ''),
        ''
    ];
    exportStructuredCsv(
        'StockSense_Products_' . date('Ymd_His') . '.csv',
        ['ID', 'Name', 'SKU', 'Category', 'Supplier', 'Unit', 'Purchase Cost', 'Selling Price', 'Current Stock', 'Min Stock', 'Cost Valuation', 'Retail Valuation', 'Status'],
        $rows,
        $metaRows,
        [$tRow]
    );
}

// Handle PDF Export
if ($exportMode === 'pdf') {
    $opts = parsePdfExportOptions(['paper' => 'a4_l', 'density' => 'normal', 'show_summary' => '1']);
    $cols = [
        ['label' => 'Product Name', 'weight' => 24, 'align' => 'L'],
        ['label' => 'SKU', 'weight' => 11, 'align' => 'L'],
        ['label' => 'Category', 'weight' => 14, 'align' => 'L'],
        ['label' => 'Cost Price', 'weight' => 10, 'align' => 'R'],
        ['label' => 'Sell Price', 'weight' => 10, 'align' => 'R'],
        ['label' => 'Stock', 'weight' => 10, 'align' => 'C'],
        ['label' => 'Cost Value', 'weight' => 11, 'align' => 'R'],
        ['label' => 'Status', 'weight' => 10, 'align' => 'C'],
    ];
    $pdfRows = [];
    foreach ($products as $p) {
        $q = (float)$p['stock_quantity'];
        $costVal = $q * (float)$p['purchase_price'];
        $status = ($q <= 0) ? 'Out of Stock' : (($q <= (float)$p['min_stock']) ? 'Low Stock' : 'In Stock');
        $pdfRows[] = [
            $p['name'],
            $p['sku'],
            $p['category_name'] ?: 'Uncategorized',
            pdfCurrency($p['purchase_price'], $currentBusiness),
            pdfCurrency($p['selling_price'], $currentBusiness),
            formatQty($q, $p['unit'] ?: 'Piece'),
            pdfCurrency($costVal, $currentBusiness),
            $status
        ];
    }
    $tRow = ['TOTAL (' . count($products) . ')', '', '', '', '', formatQty($sumStockQty), pdfCurrency($sumCostValuation, $currentBusiness), ''];
    exportReportPdf($currentBusiness, 'Inventory Catalog', 'Products, Pricing & Current Stock Valuation', [
        ['label' => 'Total Products', 'value' => (string)count($products)],
        ['label' => 'Total Stock Units', 'value' => formatQty($sumStockQty)],
        ['label' => 'Cost Valuation', 'value' => pdfCurrency($sumCostValuation, $currentBusiness)],
        ['label' => 'Retail Valuation', 'value' => pdfCurrency($sumRetailValuation, $currentBusiness)],
    ], $cols, $pdfRows, $opts, $tRow, 'StockSense_Products_' . date('Ymd_His') . '.pdf');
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
      <div style="font-size: 13pt; font-weight: 800;">INVENTORY CATALOG &amp; STOCK</div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<div class="no-print" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.2rem; font-weight: 700;">Inventory Catalog</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">Manage products, pricing, stock levels, and threshold limits.</p>
  </div>
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <button type="button" onclick="window.print()" class="btn btn-secondary">
      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print</span>
    </button>
    <a href="<?= baseUrl('products.php?' . http_build_query(array_merge($_GET, ['export' => 'pdf']))) ?>" class="btn btn-secondary">
      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>
    <a href="<?= baseUrl('products.php?' . http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-secondary">
      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export CSV</span>
    </a>
    <a href="<?= baseUrl('stock.php') ?>" class="btn btn-secondary">
      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
      <span>Stock Movements</span>
    </a>
    <a href="<?= baseUrl('product_add.php') ?>" class="btn btn-primary">
      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
      <span>Add Product</span>
    </a>
  </div>
</div>

<!-- Filters Bar -->
<div class="card no-print" style="margin-bottom: 1.25rem;">
  <div class="card-body" style="padding: 1rem;">
    <form method="GET" action="<?= baseUrl('products.php') ?>" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: flex-end;">
      
      <div style="flex: 2; min-width: 220px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Search Product / SKU</label>
        <div class="search-input-wrapper">
          <svg class="search-icon" width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
          <input type="text" name="search" class="form-control" placeholder="Search by name, SKU..." value="<?= htmlspecialchars($search) ?>">
        </div>
      </div>

      <div style="flex: 1; min-width: 150px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Category</label>
        <select name="category" class="form-control">
          <option value="">All Categories</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= $cat['id'] ?>" <?= ($filterCategory == $cat['id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($cat['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="flex: 1; min-width: 130px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Unit</label>
        <select name="unit" class="form-control">
          <option value="">All Units</option>
          <?php foreach (getSupportedUnits() as $u): ?>
            <option value="<?= $u ?>" <?= ($filterUnit === $u) ? 'selected' : '' ?>><?= $u ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="flex: 1; min-width: 140px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Stock Status</label>
        <select name="stock" class="form-control">
          <option value="">All Stock</option>
          <option value="in" <?= ($filterStock === 'in') ? 'selected' : '' ?>>In Stock</option>
          <option value="low" <?= ($filterStock === 'low') ? 'selected' : '' ?>>Low Stock</option>
          <option value="out" <?= ($filterStock === 'out') ? 'selected' : '' ?>>Out of Stock</option>
        </select>
      </div>

      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-primary">Filter</button>
        <?php if ($search || $filterCategory || $filterStock || $filterUnit): ?>
          <a href="<?= baseUrl('products.php') ?>" class="btn btn-secondary" title="Clear Filters">Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Product Table -->
<div class="card">
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Product / SKU</th>
          <th>Category</th>
          <th>Unit</th>
          <th class="text-right">Purchase Price</th>
          <th class="text-right">Selling Price</th>
          <th class="text-center">Current Stock</th>
          <th class="text-center">Min Stock</th>
          <th>Status</th>
          <th class="text-right no-print">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($products)): ?>
          <tr>
            <td colspan="9" class="text-center" style="padding: 3rem; color: var(--text-muted);">
              No products found matching your criteria.
              <br><br>
              <a href="<?= baseUrl('product_add.php') ?>" class="btn btn-primary btn-sm">+ Add Your First Product</a>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($products as $p): 
            $isOutOfStock = ($p['stock_quantity'] <= 0);
            $isLowStock = (!$isOutOfStock && $p['stock_quantity'] <= $p['min_stock']);
          ?>
            <tr>
              <td>
                <div style="font-weight: 600; color: var(--text-main);">
                  <?= htmlspecialchars($p['name']) ?>
                </div>
                <div style="font-size: 0.75rem; color: var(--text-muted); font-family: monospace;">
                  SKU: <?= htmlspecialchars($p['sku']) ?>
                  <?php if ($p['supplier_company'] || $p['supplier_name']): ?>
                    &bull; <?= htmlspecialchars($p['supplier_company'] ?: $p['supplier_name']) ?>
                  <?php endif; ?>
                </div>
              </td>
              <td>
                <?= htmlspecialchars($p['category_name'] ?: 'Uncategorized') ?>
              </td>
              <td>
                <span class="badge badge-secondary"><?= htmlspecialchars($p['unit'] ?: 'Piece') ?></span>
              </td>
              <td class="text-right" style="color: var(--text-muted);">
                <?= formatCurrency($p['purchase_price']) ?>
              </td>
              <td class="text-right" style="font-weight: 600;">
                <?= formatCurrency($p['selling_price']) ?>
              </td>
              <td class="text-center">
                <span style="font-weight: 700; font-size: 0.9375rem; color: <?= $isOutOfStock ? 'var(--danger)' : ($isLowStock ? 'var(--warning-text)' : 'inherit') ?>;">
                  <?= formatQty($p['stock_quantity'], $p['unit']) ?>
                </span>
              </td>
              <td class="text-center" style="color: var(--text-muted);">
                <?= formatQty($p['min_stock'], $p['unit']) ?>
              </td>
              <td>
                <?php if ($isOutOfStock): ?>
                  <span class="badge badge-danger">Out of Stock</span>
                <?php elseif ($isLowStock): ?>
                  <span class="badge badge-warning">Low Stock</span>
                <?php else: ?>
                  <span class="badge badge-success">In Stock</span>
                <?php endif; ?>
              </td>
              <td class="text-right no-print">
                <div style="display: inline-flex; gap: 0.35rem;">
                  <a href="<?= baseUrl('stock.php?product_id=' . $p['id']) ?>" class="btn btn-secondary btn-sm" title="Adjust Stock">
                    Stock
                  </a>
                  <a href="<?= baseUrl('product_edit.php?id=' . $p['id']) ?>" class="btn btn-secondary btn-sm" title="Edit Product">
                    Edit
                  </a>
                  <a href="<?= baseUrl('product_delete.php?id=' . $p['id'] . '&csrf_token=' . csrfToken()) ?>" class="btn btn-secondary btn-sm" style="color: var(--danger);" onclick="return confirm('Are you sure you want to delete this product? Historical sales will be preserved.');" title="Delete Product">
                    &times;
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($products)): ?>
        <tfoot>
          <tr style="background: #f8fafc; font-weight: 700;">
            <td colspan="5">TOTAL (<?= count($products) ?> product(s))</td>
            <td class="text-center"><?= formatQty($sumStockQty) ?> units</td>
            <td colspan="3" class="text-right">Cost Value: <?= formatCurrency($sumCostValuation) ?> | Retail Value: <?= formatCurrency($sumRetailValuation) ?></td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

