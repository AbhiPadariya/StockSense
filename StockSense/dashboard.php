<?php
// dashboard.php - StockSense Main Executive Dashboard

require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'Dashboard';

// 1. Fetch Key Metrics from Database
// Total Sales & Total Gross Profit & Average Sale
$stmtSales = $pdo->prepare("SELECT 
    COUNT(*) as total_orders,
    COALESCE(SUM(total_amount), 0) as total_sales,
    COALESCE(SUM(profit_amount), 0) as total_profit,
    COALESCE(AVG(total_amount), 0) as avg_sale
FROM sales WHERE business_id = ?");
$stmtSales->execute([$businessId]);
$salesMetrics = $stmtSales->fetch();

$totalSales = (float)$salesMetrics['total_sales'];
$totalGrossProfit = (float)$salesMetrics['total_profit'];
$avgSale = (float)$salesMetrics['avg_sale'];
$totalOrders = (int)$salesMetrics['total_orders'];

// Supplier Payments
$stmtSupPay = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM supplier_payments WHERE business_id = ?");
$stmtSupPay->execute([$businessId]);
$totalSupplierPayments = (float)$stmtSupPay->fetchColumn();

// Operating Expenses
$stmtExpenses = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ?");
$stmtExpenses->execute([$businessId]);
$totalExpenses = (float)$stmtExpenses->fetchColumn();

// Net Profit = Gross Profit from sales - Operating Expenses
$netProfit = $totalGrossProfit - $totalExpenses;

// Product & Stock Metrics
$stmtProd = $pdo->prepare("SELECT 
    COUNT(*) as total_products,
    COALESCE(SUM(stock_quantity), 0) as total_stock,
    SUM(CASE WHEN stock_quantity <= min_stock AND stock_quantity > 0 THEN 1 ELSE 0 END) as low_stock_count,
    SUM(CASE WHEN stock_quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock_count
FROM products WHERE business_id = ? AND status = 'active'");
$stmtProd->execute([$businessId]);
$prodMetrics = $stmtProd->fetch();

$totalProducts = (int)$prodMetrics['total_products'];
$totalStock = (float)$prodMetrics['total_stock'];
$lowStockCount = (int)$prodMetrics['low_stock_count'];
$outOfStockCount = (int)$prodMetrics['out_of_stock_count'];

// 2. Fetch Low Stock / Out of Stock Products List
$stmtLowStockList = $pdo->prepare("SELECT 
    id, name, sku, unit, purchase_price, selling_price, stock_quantity, min_stock 
FROM products 
WHERE business_id = ? AND stock_quantity <= min_stock AND status = 'active'
ORDER BY (stock_quantity / NULLIF(min_stock, 0)) ASC, stock_quantity ASC
LIMIT 10");
$stmtLowStockList->execute([$businessId]);
$lowStockProducts = $stmtLowStockList->fetchAll();

// 3. Fetch Supplier Payment Dues (Outstanding Balances & Due Dates)
$stmtDues = $pdo->prepare("SELECT 
    p.id as purchase_id,
    p.invoice_no,
    p.total_amount,
    p.paid_amount,
    p.due_amount,
    p.due_date,
    p.purchase_date,
    p.payment_status,
    s.name as supplier_name,
    s.company as supplier_company,
    s.phone as supplier_phone,
    DATEDIFF(p.due_date, CURDATE()) as days_until_due
FROM purchases p
LEFT JOIN suppliers s ON p.supplier_id = s.id
WHERE p.business_id = ? AND p.due_amount > 0
ORDER BY p.due_date ASC, p.due_amount DESC
LIMIT 10");
$stmtDues->execute([$businessId]);
$supplierDues = $stmtDues->fetchAll();

// 4. Fetch Recent Sales
$stmtRecentSales = $pdo->prepare("SELECT 
    s.id, s.invoice_no, s.sale_date, s.total_amount, s.payment_method, s.payment_status,
    c.name as customer_name, c.phone as customer_phone
FROM sales s
LEFT JOIN customers c ON s.customer_id = c.id
WHERE s.business_id = ?
ORDER BY s.id DESC
LIMIT 6");
$stmtRecentSales->execute([$businessId]);
$recentSales = $stmtRecentSales->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<!-- Quick Action Shortcuts Bar -->
<div style="display: flex; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1.5rem;">
  <a href="<?= baseUrl('sale_new.php') ?>" class="btn btn-primary">
    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
    <span>New Sale</span>
  </a>
  <a href="<?= baseUrl('product_add.php') ?>" class="btn btn-secondary">
    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
    <span>Add Product</span>
  </a>
  <a href="<?= baseUrl('stock.php') ?>" class="btn btn-secondary">
    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
    <span>Stock In / Out</span>
  </a>
  <a href="<?= baseUrl('purchase_new.php') ?>" class="btn btn-secondary">
    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
    <span>Record Purchase</span>
  </a>
  <a href="<?= baseUrl('expenses.php') ?>" class="btn btn-secondary">
    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
    <span>Add Expense</span>
  </a>
  <a href="<?= baseUrl('daily_closing.php') ?>" class="btn btn-secondary">
    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
    <span>Daily Closing</span>
  </a>
</div>

<!-- 10 Primary System KPI Cards -->
<div class="metrics-grid">
  <!-- 1. Total Sales -->
  <div class="metric-card">
    <div class="metric-header">
      <span class="metric-label">Total Sales</span>
      <div class="metric-icon-box primary">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      </div>
    </div>
    <div class="metric-value"><?= formatCurrency($totalSales) ?></div>
    <div class="metric-sub"><?= $totalOrders ?> completed invoice(s)</div>
  </div>

  <!-- 2. Total Profit (Gross) -->
  <div class="metric-card">
    <div class="metric-header">
      <span class="metric-label">Total Profit</span>
      <div class="metric-icon-box success">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
      </div>
    </div>
    <div class="metric-value" style="color: var(--success);"><?= formatCurrency($totalGrossProfit) ?></div>
    <div class="metric-sub">Sales revenue minus COGS</div>
  </div>

  <!-- 3. Average Sale -->
  <div class="metric-card">
    <div class="metric-header">
      <span class="metric-label">Average Sale</span>
      <div class="metric-icon-box info">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
      </div>
    </div>
    <div class="metric-value"><?= formatCurrency($avgSale) ?></div>
    <div class="metric-sub">Per completed transaction</div>
  </div>

  <!-- 4. Supplier Payments -->
  <div class="metric-card">
    <div class="metric-header">
      <span class="metric-label">Supplier Payments</span>
      <div class="metric-icon-box warning">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
      </div>
    </div>
    <div class="metric-value"><?= formatCurrency($totalSupplierPayments) ?></div>
    <div class="metric-sub">Total payments cleared to suppliers</div>
  </div>

  <!-- 5. Expenses -->
  <div class="metric-card">
    <div class="metric-header">
      <span class="metric-label">Expenses</span>
      <div class="metric-icon-box danger">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      </div>
    </div>
    <div class="metric-value" style="color: var(--danger);"><?= formatCurrency($totalExpenses) ?></div>
    <div class="metric-sub">Operating expenses (rent, bills, etc.)</div>
  </div>

  <!-- 6. Net Profit -->
  <div class="metric-card">
    <div class="metric-header">
      <span class="metric-label">Net Profit</span>
      <div class="metric-icon-box <?= ($netProfit >= 0) ? 'success' : 'danger' ?>">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      </div>
    </div>
    <div class="metric-value" style="color: <?= ($netProfit >= 0) ? 'var(--success)' : 'var(--danger)' ?>;">
      <?= formatCurrency($netProfit) ?>
    </div>
    <div class="metric-sub">Gross Profit minus Operating Expenses</div>
  </div>

  <!-- 7. Total Products -->
  <div class="metric-card">
    <div class="metric-header">
      <span class="metric-label">Total Products</span>
      <div class="metric-icon-box info">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
      </div>
    </div>
    <div class="metric-value"><?= number_format($totalProducts) ?></div>
    <div class="metric-sub">Catalog product SKUs</div>
  </div>

  <!-- 8. Total Stock Quantity -->
  <div class="metric-card">
    <div class="metric-header">
      <span class="metric-label">Total Stock</span>
      <div class="metric-icon-box primary">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
      </div>
    </div>
    <div class="metric-value"><?= number_format($totalStock) ?></div>
    <div class="metric-sub">Physical units across inventory</div>
  </div>

  <!-- 9. Low Stock Alert -->
  <div class="metric-card" style="<?= ($lowStockCount > 0) ? 'border-color: #fde68a; background-color: #fffdf5;' : '' ?>">
    <div class="metric-header">
      <span class="metric-label" style="<?= ($lowStockCount > 0) ? 'color: var(--warning-text);' : '' ?>">Low Stock</span>
      <div class="metric-icon-box warning">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
      </div>
    </div>
    <div class="metric-value" style="color: var(--warning-text);"><?= $lowStockCount ?></div>
    <div class="metric-sub">At or below reorder threshold</div>
  </div>

  <!-- 10. Out of Stock Alert -->
  <div class="metric-card" style="<?= ($outOfStockCount > 0) ? 'border-color: #fecaca; background-color: #fff5f5;' : '' ?>">
    <div class="metric-header">
      <span class="metric-label" style="<?= ($outOfStockCount > 0) ? 'color: var(--danger-text);' : '' ?>">Out of Stock</span>
      <div class="metric-icon-box danger">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
      </div>
    </div>
    <div class="metric-value" style="color: var(--danger);"><?= $outOfStockCount ?></div>
    <div class="metric-sub">Critical inventory depletion</div>
  </div>
</div>

<!-- Two-Column Section: Low Stock Products & Supplier Payment Dues -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem;">
  
  <!-- Low Stock Products List -->
  <div class="card" style="margin-bottom: 0;">
    <div class="card-header">
      <div class="card-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--warning);"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span>Low & Out of Stock Alerts</span>
      </div>
      <a href="<?= baseUrl('products.php?filter=low') ?>" class="btn btn-secondary btn-sm">View All</a>
    </div>
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Product / SKU</th>
            <th class="text-center">Current</th>
            <th class="text-center">Min Stock</th>
            <th>Status</th>
            <th class="text-right">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($lowStockProducts)): ?>
            <tr>
              <td colspan="5" class="text-center" style="padding: 2rem; color: var(--text-muted);">
                <svg width="32" height="32" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--success); margin: 0 auto 0.5rem; display: block;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                Healthy Stock! No products are currently below threshold.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($lowStockProducts as $lp): ?>
              <tr>
                <td>
                  <div style="font-weight: 600;"><?= htmlspecialchars($lp['name']) ?></div>
                  <div style="font-size: 0.75rem; color: var(--text-muted); font-family: monospace;"><?= htmlspecialchars($lp['sku']) ?></div>
                </td>
                <td class="text-center">
                  <span style="font-weight: 700; color: <?= ($lp['stock_quantity'] <= 0) ? 'var(--danger)' : 'var(--warning-text)' ?>;">
                    <?= formatQty($lp['stock_quantity'], $lp['unit']) ?>
                  </span>
                </td>
                <td class="text-center" style="color: var(--text-muted);">
                  <?= formatQty($lp['min_stock'], $lp['unit']) ?>
                </td>
                <td>
                  <?php if ($lp['stock_quantity'] <= 0): ?>
                    <span class="badge badge-danger">Out of Stock</span>
                  <?php else: ?>
                    <span class="badge badge-warning">Low Stock</span>
                  <?php endif; ?>
                </td>
                <td class="text-right">
                  <a href="<?= baseUrl('stock.php?product_id=' . $lp['id'] . '&action=in') ?>" class="btn btn-primary btn-sm" title="Quick Restock">
                    + Restock
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Supplier Payment Dues -->
  <div class="card" style="margin-bottom: 0;">
    <div class="card-header">
      <div class="card-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--danger);"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <span>Supplier Payment Dues</span>
      </div>
      <a href="<?= baseUrl('purchases.php?filter=due') ?>" class="btn btn-secondary btn-sm">Manage Dues</a>
    </div>
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Supplier / PO#</th>
            <th class="text-right">Outstanding</th>
            <th>Due Date</th>
            <th>Reminder</th>
            <th class="text-right">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($supplierDues)): ?>
            <tr>
              <td colspan="5" class="text-center" style="padding: 2rem; color: var(--text-muted);">
                <svg width="32" height="32" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--success); margin: 0 auto 0.5rem; display: block;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                All Clear! No pending supplier dues at this time.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($supplierDues as $due): 
              $days = (int)($due['days_until_due'] ?? 0);
            ?>
              <tr>
                <td>
                  <div style="font-weight: 600;"><?= htmlspecialchars($due['supplier_company'] ?: $due['supplier_name'] ?: 'Unknown Supplier') ?></div>
                  <div style="font-size: 0.75rem; color: var(--text-muted); font-family: monospace;"><?= htmlspecialchars($due['invoice_no']) ?></div>
                </td>
                <td class="text-right" style="font-weight: 700; color: var(--danger);">
                  <?= formatCurrency($due['due_amount']) ?>
                </td>
                <td>
                  <div style="font-size: 0.8125rem;"><?= formatDate($due['due_date']) ?></div>
                </td>
                <td>
                  <?php if ($days < 0): ?>
                    <span class="badge badge-danger">Overdue by <?= abs($days) ?>d</span>
                  <?php elseif ($days === 0): ?>
                    <span class="badge badge-warning">Due Today!</span>
                  <?php else: ?>
                    <span class="badge badge-info">Due in <?= $days ?>d</span>
                  <?php endif; ?>
                </td>
                <td class="text-right">
                  <a href="<?= baseUrl('supplier_payment.php?purchase_id=' . $due['purchase_id']) ?>" class="btn btn-success btn-sm">
                    Pay Now
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Recent Invoices & Sales -->
<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Recent Completed Invoices</span>
    </div>
    <a href="<?= baseUrl('sales.php') ?>" class="btn btn-secondary btn-sm">View All Invoices</a>
  </div>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Invoice #</th>
          <th>Date</th>
          <th>Customer</th>
          <th>Payment Method</th>
          <th class="text-right">Total Payable</th>
          <th class="text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($recentSales)): ?>
          <tr>
            <td colspan="6" class="text-center" style="padding: 2rem; color: var(--text-muted);">
              No sales recorded yet. Click <strong>+ New Sale</strong> to create your first invoice!
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($recentSales as $sale): ?>
            <tr>
              <td style="font-weight: 600; font-family: monospace;">
                <a href="<?= baseUrl('invoice.php?id=' . $sale['id']) ?>" style="color: var(--primary); text-decoration: none;">
                  <?= htmlspecialchars($sale['invoice_no']) ?>
                </a>
              </td>
              <td><?= formatDate($sale['sale_date']) ?></td>
              <td>
                <div style="font-weight: 500;"><?= htmlspecialchars($sale['customer_name'] ?: 'Walk-in Customer') ?></div>
                <?php if ($sale['customer_phone']): ?>
                  <div style="font-size: 0.75rem; color: var(--text-muted);"><?= htmlspecialchars($sale['customer_phone']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge badge-secondary"><?= htmlspecialchars($sale['payment_method']) ?></span>
              </td>
              <td class="text-right" style="font-weight: 700;">
                <?= formatCurrency($sale['total_amount']) ?>
              </td>
              <td class="text-right">
                <a href="<?= baseUrl('invoice.php?id=' . $sale['id']) ?>" class="btn btn-secondary btn-sm" title="View & Print Invoice">
                  View Invoice
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

