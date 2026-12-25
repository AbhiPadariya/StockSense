<?php
// daily_closing.php - End-of-Day Register Reconciliation & Closing

require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'Daily Closing';
$errors = [];

$closingDate = trim($_GET['date'] ?? date('Y-m-d'));

// 1. Calculate Real Sales by Payment Method for Selected Date
$stmtSalesByMethod = $pdo->prepare("SELECT 
    payment_method,
    COUNT(*) as invoice_count,
    COALESCE(SUM(total_amount), 0) as total_amount,
    COALESCE(SUM(profit_amount), 0) as profit_amount
FROM sales 
WHERE business_id = ? AND sale_date = ?
GROUP BY payment_method");
$stmtSalesByMethod->execute([$businessId, $closingDate]);
$salesMethodRows = $stmtSalesByMethod->fetchAll();

$cashSales = 0.0;
$upiSales = 0.0;
$cardSales = 0.0;
$otherSales = 0.0;
$dayGrossProfit = 0.0;
$totalInvoicesCount = 0;

foreach ($salesMethodRows as $sm) {
    $m = $sm['payment_method'];
    $amt = (float)$sm['total_amount'];
    $dayGrossProfit += (float)$sm['profit_amount'];
    $totalInvoicesCount += (int)$sm['invoice_count'];

    if ($m === 'Cash') $cashSales += $amt;
    elseif ($m === 'UPI') $upiSales += $amt;
    elseif ($m === 'Card') $cardSales += $amt;
    else $otherSales += $amt;
}

$totalDailySales = $cashSales + $upiSales + $cardSales + $otherSales;

// 2. Calculate Operating Expenses for Selected Date
$stmtDayExpenses = $pdo->prepare("SELECT 
    COALESCE(SUM(amount), 0) as total_expenses,
    COALESCE(SUM(CASE WHEN payment_method = 'Cash' THEN amount ELSE 0 END), 0) as cash_expenses
FROM expenses 
WHERE business_id = ? AND expense_date = ?");
$stmtDayExpenses->execute([$businessId, $closingDate]);
$expenseData = $stmtDayExpenses->fetch();
$totalDayExpenses = (float)$expenseData['total_expenses'];
$cashExpenses = (float)$expenseData['cash_expenses'];

// 3. Calculate Supplier Payments for Selected Date (Cash outflow)
$stmtDaySupPay = $pdo->prepare("SELECT 
    COALESCE(SUM(amount), 0) as total_supplier_pay,
    COALESCE(SUM(CASE WHEN payment_method = 'Cash' THEN amount ELSE 0 END), 0) as cash_supplier_pay
FROM supplier_payments 
WHERE business_id = ? AND payment_date = ?");
$stmtDaySupPay->execute([$businessId, $closingDate]);
$supPayData = $stmtDaySupPay->fetch();
$totalDaySupplierPayments = (float)$supPayData['total_supplier_pay'];
$cashSupplierPayments = (float)$supPayData['cash_supplier_pay'];

// 4. Financial Calculations:
// Total Collection: All sales revenue collected on this date
$totalCollection = $totalDailySales;

// Cash In-Drawer Closing Balance = Cash Inflow minus Cash Outflow
$closingCashBalance = $cashSales - $cashExpenses - $cashSupplierPayments;

// Daily Net Profit = Gross Profit minus Operating Expenses
// Supplier payments are inventory capital expenditures, NOT operating expenses (no double-counting)
$dayNetProfit = $dayGrossProfit - $totalDayExpenses;

// 5. Handle Save Daily Closing POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_closing') {
    validateCsrf();

    $notes = trim($_POST['notes'] ?? '');
    $actualCash = (float)($_POST['actual_cash'] ?? $closingCashBalance);

    try {
        $stmtSave = $pdo->prepare("INSERT INTO daily_closings (
            business_id, closing_date, cash_sales, upi_sales, card_sales, other_sales, 
            total_sales, total_expenses, supplier_payments, total_collection, closing_balance, 
            notes, closed_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
            cash_sales = VALUES(cash_sales),
            upi_sales = VALUES(upi_sales),
            card_sales = VALUES(card_sales),
            other_sales = VALUES(other_sales),
            total_sales = VALUES(total_sales),
            total_expenses = VALUES(total_expenses),
            supplier_payments = VALUES(supplier_payments),
            total_collection = VALUES(total_collection),
            closing_balance = VALUES(closing_balance),
            notes = VALUES(notes),
            closed_by = VALUES(closed_by),
            updated_at = CURRENT_TIMESTAMP");

        $stmtSave->execute([
            $businessId,
            $closingDate,
            $cashSales,
            $upiSales,
            $cardSales,
            $otherSales,
            $totalDailySales,
            $totalDayExpenses,
            $totalDaySupplierPayments,
            $totalCollection,
            $actualCash,
            $notes,
            $currentUser['name']
        ]);

        setFlash('success', 'Daily Closing for ' . formatDate($closingDate) . ' saved successfully!');
        redirect('daily_closing.php?date=' . $closingDate);

    } catch (Exception $e) {
        $errors[] = 'Failed to record daily closing: ' . $e->getMessage();
    }
}

// Check if this date has already been closed
$stmtExisting = $pdo->prepare("SELECT * FROM daily_closings WHERE business_id = ? AND closing_date = ?");
$stmtExisting->execute([$businessId, $closingDate]);
$existingClosing = $stmtExisting->fetch();

// 6. Fetch Past Closings History Log
$stmtPast = $pdo->prepare("SELECT * FROM daily_closings WHERE business_id = ? ORDER BY closing_date DESC LIMIT 15");
$stmtPast->execute([$businessId]);
$pastClosings = $stmtPast->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.2rem; font-weight: 700;">Daily Closing & Cash Reconciliation</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">Reconcile sales by payment method, operating expenses, supplier payments, and cash drawer balance.</p>
  </div>
  
  <!-- Date Selector -->
  <form method="GET" action="<?= baseUrl('daily_closing.php') ?>" style="display: flex; align-items: center; gap: 0.5rem;">
    <label for="closingDateInput" class="form-label" style="margin-bottom: 0; font-size: 0.8125rem;">Closing Date:</label>
    <input type="date" id="closingDateInput" name="date" class="form-control" value="<?= htmlspecialchars($closingDate) ?>" onchange="this.form.submit()" style="width: auto;">
  </form>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-danger" style="margin-bottom: 1.25rem;">
    <ul style="padding-left: 1.2rem; margin: 0;">
      <?php foreach ($errors as $err): ?>
        <li><?= htmlspecialchars($err) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<?php if ($existingClosing): ?>
  <div class="alert alert-success" style="margin-bottom: 1.25rem;">
    <div>
      <strong>Day Closed:</strong> This date was officially reconciled and closed on <?= formatDate($existingClosing['created_at'], true) ?> by <strong><?= htmlspecialchars($existingClosing['closed_by']) ?></strong>.
      <?php if ($existingClosing['notes']): ?>
        <div style="font-size: 0.8125rem; margin-top: 0.25rem;">Notes: <?= htmlspecialchars($existingClosing['notes']) ?></div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<!-- Daily Reconciliation Grid -->
<div class="metrics-grid" style="margin-bottom: 1.5rem;">
  <div class="metric-card">
    <div class="metric-label">Total Daily Sales</div>
    <div class="metric-value" style="color: var(--primary);"><?= formatCurrency($totalDailySales) ?></div>
    <div class="metric-sub"><?= $totalInvoicesCount ?> invoice(s) completed</div>
  </div>

  <div class="metric-card">
    <div class="metric-label">Daily Gross Profit</div>
    <div class="metric-value" style="color: var(--success);"><?= formatCurrency($dayGrossProfit) ?></div>
    <div class="metric-sub">Revenue minus COGS</div>
  </div>

  <div class="metric-card">
    <div class="metric-label">Operating Expenses</div>
    <div class="metric-value" style="color: var(--danger);"><?= formatCurrency($totalDayExpenses) ?></div>
    <div class="metric-sub">Rent, utilities, staff, etc.</div>
  </div>

  <div class="metric-card">
    <div class="metric-label">Net Daily Profit</div>
    <div class="metric-value" style="color: <?= ($dayNetProfit >= 0) ? 'var(--success)' : 'var(--danger)' ?>;">
      <?= formatCurrency($dayNetProfit) ?>
    </div>
    <div class="metric-sub">Gross Profit minus Expenses</div>
  </div>
</div>

<!-- Detailed Daily Breakdown -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem;">
  
  <!-- Sales by Payment Method -->
  <div class="card" style="margin-bottom: 0;">
    <div class="card-header">
      <div class="card-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
        <span>Sales Collection by Method</span>
      </div>
    </div>
    <div class="card-body">
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);">
        <span>Cash Counter Sales</span>
        <strong style="color: var(--success);"><?= formatCurrency($cashSales) ?></strong>
      </div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);">
        <span>UPI / Digital Payments</span>
        <strong><?= formatCurrency($upiSales) ?></strong>
      </div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);">
        <span>Card Payments</span>
        <strong><?= formatCurrency($cardSales) ?></strong>
      </div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);">
        <span>Other / Cheque Sales</span>
        <strong><?= formatCurrency($otherSales) ?></strong>
      </div>
      <div class="summary-row total" style="margin-top: 0.5rem;">
        <span>Total Sales Inflow</span>
        <strong style="color: var(--primary);"><?= formatCurrency($totalDailySales) ?></strong>
      </div>
    </div>
  </div>

  <!-- Cash Drawer & Outflows -->
  <div class="card" style="margin-bottom: 0;">
    <div class="card-header">
      <div class="card-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
        <span>Cash Drawer Closing Balance</span>
      </div>
    </div>
    <div class="card-body">
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);">
        <span>Cash Inflow (Sales)</span>
        <strong style="color: var(--success);">+ <?= formatCurrency($cashSales) ?></strong>
      </div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);">
        <span>Cash Expenses Paid</span>
        <strong style="color: var(--danger);">- <?= formatCurrency($cashExpenses) ?></strong>
      </div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);">
        <span>Supplier Cash Payments</span>
        <strong style="color: var(--warning-text);">- <?= formatCurrency($cashSupplierPayments) ?></strong>
      </div>
      <div class="summary-row total" style="margin-top: 0.5rem;">
        <span>Closing Cash Balance</span>
        <strong style="color: <?= ($closingCashBalance >= 0) ? 'var(--primary)' : 'var(--danger)' ?>;">
          <?= formatCurrency($closingCashBalance) ?>
        </strong>
      </div>
      <div style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.5rem;">
        Net physical cash expected in drawer at day end after deducting direct cash expenses and vendor payouts.
      </div>
    </div>
  </div>
</div>

<!-- Confirm & Save Closing Form -->
<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      <span>Submit Daily Register Reconciliation (<?= formatDate($closingDate) ?>)</span>
    </div>
  </div>
  <div class="card-body">
    <form method="POST" action="<?= baseUrl('daily_closing.php?date=' . $closingDate) ?>">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="save_closing">

      <div class="grid-form">
        <div class="form-group">
          <label class="form-label" for="actual_cash">Physical Cash Drawer Count (<?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?>)</label>
          <input type="number" step="0.01" id="actual_cash" name="actual_cash" class="form-control" value="<?= htmlspecialchars($existingClosing['closing_balance'] ?? $closingCashBalance) ?>" required>
          <div class="form-text">System calculated: <?= formatCurrency($closingCashBalance) ?></div>
        </div>

        <div class="form-group" style="grid-column: span 2;">
          <label class="form-label" for="notes">Closing Remarks / Denominations / Discrepancies</label>
          <input type="text" id="notes" name="notes" class="form-control" placeholder="e.g. All currency notes verified against register tape..." value="<?= htmlspecialchars($existingClosing['notes'] ?? '') ?>">
        </div>
      </div>

      <div style="display: flex; justify-content: flex-end; margin-top: 1rem;">
        <button type="submit" class="btn btn-primary btn-lg" style="padding: 0.65rem 2rem;">
          <?= $existingClosing ? 'Update Daily Closing' : 'Confirm & Close Day' ?>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Past Daily Closings History Table -->
<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      <span>Past Daily Closings Log</span>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Closing Date</th>
          <th class="text-right">Total Sales</th>
          <th class="text-right">Cash Sales</th>
          <th class="text-right">Digital (UPI+Card)</th>
          <th class="text-right">Expenses</th>
          <th class="text-right">Supplier Cash</th>
          <th class="text-right">Closing Balance</th>
          <th>Closed By</th>
          <th>Remarks</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pastClosings)): ?>
          <tr>
            <td colspan="9" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">
              No past daily closings saved yet.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($pastClosings as $c): ?>
            <tr>
              <td>
                <a href="<?= baseUrl('daily_closing.php?date=' . $c['closing_date']) ?>" style="font-weight: 700; color: var(--primary); text-decoration: none;">
                  <?= formatDate($c['closing_date']) ?>
                </a>
              </td>
              <td class="text-right" style="font-weight: 600;">
                <?= formatCurrency($c['total_sales']) ?>
              </td>
              <td class="text-right">
                <?= formatCurrency($c['cash_sales']) ?>
              </td>
              <td class="text-right">
                <?= formatCurrency($c['upi_sales'] + $c['card_sales']) ?>
              </td>
              <td class="text-right" style="color: var(--danger);">
                <?= formatCurrency($c['total_expenses']) ?>
              </td>
              <td class="text-right" style="color: var(--warning-text);">
                <?= formatCurrency($c['supplier_payments']) ?>
              </td>
              <td class="text-right" style="font-weight: 700; color: var(--primary);">
                <?= formatCurrency($c['closing_balance']) ?>
              </td>
              <td style="font-size: 0.8125rem;">
                <?= htmlspecialchars($c['closed_by'] ?: 'Admin') ?>
              </td>
              <td style="font-size: 0.8125rem; color: var(--text-muted);">
                <?= htmlspecialchars($c['notes'] ?: '-') ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

