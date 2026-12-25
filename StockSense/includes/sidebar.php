<?php
// includes/sidebar.php - Navigation Sidebar for StockSense

$currentPage = basename($_SERVER['PHP_SELF'] ?? '');

// Count low stock items for badge
$lowStockCount = 0;
try {
    if (isset($pdo) && isset($businessId)) {
        $stmtBadge = $pdo->prepare("SELECT COUNT(*) FROM products WHERE business_id = ? AND stock_quantity <= min_stock AND status = 'active'");
        $stmtBadge->execute([$businessId]);
        $lowStockCount = (int)$stmtBadge->fetchColumn();
    }
} catch (Exception $e) {}

// Count pending supplier dues for badge
$dueSupplierCount = 0;
try {
    if (isset($pdo) && isset($businessId)) {
        $stmtDueBadge = $pdo->prepare("SELECT COUNT(*) FROM purchases WHERE business_id = ? AND due_amount > 0 AND due_date <= CURDATE()");
        $stmtDueBadge->execute([$businessId]);
        $dueSupplierCount = (int)$stmtDueBadge->fetchColumn();
    }
} catch (Exception $e) {}
?>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<aside class="app-sidebar" id="appSidebar">
  <a href="<?= baseUrl('dashboard.php') ?>" class="sidebar-brand">
    <div class="brand-icon">S</div>
    <div>
      <div class="brand-title"><?= APP_NAME ?></div>
      <div class="brand-subtitle"><?= APP_TAGLINE ?></div>
    </div>
  </a>

  <nav class="sidebar-nav">
    <div class="nav-section-title">Core</div>
    
    <a href="<?= baseUrl('dashboard.php') ?>" class="nav-item <?= in_array($currentPage, ['dashboard.php', 'index.php']) ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
      <span>Dashboard</span>
    </a>

    <div class="nav-section-title">Inventory & Stock</div>

    <a href="<?= baseUrl('products.php') ?>" class="nav-item <?= in_array($currentPage, ['products.php', 'product_add.php', 'product_edit.php']) ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
      <span>Products</span>
      <?php if ($lowStockCount > 0): ?>
        <span class="nav-badge danger" title="<?= $lowStockCount ?> items in low/out of stock"><?= $lowStockCount ?></span>
      <?php endif; ?>
    </a>

    <a href="<?= baseUrl('stock.php') ?>" class="nav-item <?= ($currentPage === 'stock.php') ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
      <span>Stock Movements</span>
    </a>

    <div class="nav-section-title">Sales & Billing</div>

    <a href="<?= baseUrl('sale_new.php') ?>" class="nav-item <?= ($currentPage === 'sale_new.php') ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
      <span>New Sale (POS)</span>
    </a>

    <a href="<?= baseUrl('sales.php') ?>" class="nav-item <?= in_array($currentPage, ['sales.php', 'invoice.php']) ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Sales & Invoices</span>
    </a>

    <a href="<?= baseUrl('customers.php') ?>" class="nav-item <?= in_array($currentPage, ['customers.php', 'customer_history.php']) ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
      <span>Customers</span>
    </a>

    <div class="nav-section-title">Suppliers & Sourcing</div>

    <a href="<?= baseUrl('suppliers.php') ?>" class="nav-item <?= in_array($currentPage, ['suppliers.php', 'supplier_add.php', 'supplier_edit.php']) ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
      <span>Suppliers</span>
    </a>

    <a href="<?= baseUrl('purchases.php') ?>" class="nav-item <?= in_array($currentPage, ['purchases.php', 'purchase_new.php', 'supplier_payment.php']) ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
      <span>Purchases & Dues</span>
      <?php if ($dueSupplierCount > 0): ?>
        <span class="nav-badge warning" title="<?= $dueSupplierCount ?> payment dues pending today or overdue"><?= $dueSupplierCount ?></span>
      <?php endif; ?>
    </a>

    <div class="nav-section-title">Finance & Reports</div>

    <a href="<?= baseUrl('expenses.php') ?>" class="nav-item <?= ($currentPage === 'expenses.php') ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
      <span>Expenses</span>
    </a>

    <a href="<?= baseUrl('daily_closing.php') ?>" class="nav-item <?= ($currentPage === 'daily_closing.php') ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
      <span>Daily Closing</span>
    </a>

    <a href="<?= baseUrl('reports.php') ?>" class="nav-item <?= ($currentPage === 'reports.php') ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
      <span>Reports Center</span>
    </a>

    <div class="nav-section-title">Settings & System</div>

    <a href="<?= baseUrl('settings.php') ?>" class="nav-item <?= ($currentPage === 'settings.php') ? 'active' : '' ?>">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
      <span>Settings</span>
    </a>

    <a href="<?= baseUrl('logout.php') ?>" class="nav-item" onclick="return confirm('Are you sure you want to log out?');">
      <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
      <span>Logout</span>
    </a>
  </nav>

  <div class="sidebar-footer">
    <div class="user-profile-badge">
      <div class="user-avatar">
        <?= strtoupper(substr($currentUser['name'] ?? 'U', 0, 1)) ?>
      </div>
      <div class="user-info">
        <div class="user-name"><?= htmlspecialchars($currentUser['name'] ?? 'User') ?></div>
        <div class="user-store"><?= htmlspecialchars($currentBusiness['name'] ?? 'StockSense Store') ?></div>
      </div>
    </div>
  </div>
</aside>

