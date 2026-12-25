<?php
// expenses.php - Operating Expenses Management

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/includes/ExportHelper.php';

$pageTitle = 'Operating Expenses';
$errors = [];

// Handle Add Expense POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_expense') {
    validateCsrf();

    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? 'Other');
    $amount = (float)($_POST['amount'] ?? 0);
    $paymentMethod = trim($_POST['payment_method'] ?? 'Cash');
    $expenseDate = trim($_POST['expense_date'] ?? date('Y-m-d'));
    $notes = trim($_POST['notes'] ?? '');

    if (empty($title)) {
        $errors[] = 'Expense title / description is required.';
    }
    if ($amount <= 0) {
        $errors[] = 'Expense amount must be greater than zero.';
    }
    if (empty($expenseDate)) {
        $errors[] = 'Expense date is required.';
    }
    if (!in_array($category, getExpenseCategories())) {
        $category = 'Other';
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO expenses (business_id, title, category, amount, payment_method, expense_date, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$businessId, $title, $category, $amount, $paymentMethod, $expenseDate, $notes]);
            setFlash('success', 'Expense "' . htmlspecialchars($title) . '" of ' . formatCurrency($amount) . ' recorded successfully.');
            redirect('expenses.php');
        } catch (Exception $e) {
            $errors[] = 'Failed to record expense: ' . $e->getMessage();
        }
    }
}

// Handle Delete Expense
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    $delToken = $_GET['csrf_token'] ?? '';
    if (hash_equals(csrfToken(), $delToken)) {
        $stmtDel = $pdo->prepare("DELETE FROM expenses WHERE id = ? AND business_id = ?");
        $stmtDel->execute([$delId, $businessId]);
        setFlash('success', 'Expense entry deleted successfully.');
        redirect('expenses.php');
    }
}

// Filters
$filterCategory = trim($_GET['category'] ?? '');
$filterMethod = trim($_GET['method'] ?? '');
$fromDate = trim($_GET['from_date'] ?? '');
$toDate = trim($_GET['to_date'] ?? '');
$search = trim($_GET['search'] ?? '');

$query = "SELECT * FROM expenses WHERE business_id = ?";
$params = [$businessId];

if ($filterCategory !== '') {
    $query .= " AND category = ?";
    $params[] = $filterCategory;
}

if ($filterMethod !== '') {
    $query .= " AND payment_method = ?";
    $params[] = $filterMethod;
}

if ($fromDate !== '') {
    $query .= " AND expense_date >= ?";
    $params[] = $fromDate;
}

if ($toDate !== '') {
    $query .= " AND expense_date <= ?";
    $params[] = $toDate;
}

if ($search !== '') {
    $query .= " AND (title LIKE ? OR notes LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
}

$query .= " ORDER BY expense_date DESC, id DESC";

$stmtExpenses = $pdo->prepare($query);
$stmtExpenses->execute($params);
$expenses = $stmtExpenses->fetchAll();

// Metrics calculations
$totalFilteredExpenses = 0.0;
foreach ($expenses as $ex) {
    $totalFilteredExpenses += (float)$ex['amount'];
}

// Month-to-date and category metrics
$stmtMonth = $pdo->prepare("SELECT 
    COALESCE(SUM(amount), 0) as mtd_total,
    COALESCE(SUM(CASE WHEN category = 'Rent' THEN amount ELSE 0 END), 0) as rent_total,
    COALESCE(SUM(CASE WHEN category = 'Electricity' THEN amount ELSE 0 END), 0) as electricity_total,
    COALESCE(SUM(CASE WHEN category = 'Salaries' THEN amount ELSE 0 END), 0) as salaries_total
FROM expenses 
WHERE business_id = ? AND MONTH(expense_date) = MONTH(CURDATE()) AND YEAR(expense_date) = YEAR(CURDATE())");
$stmtMonth->execute([$businessId]);
$monthMetrics = $stmtMonth->fetch();

$exportMode = $_GET['export'] ?? '';
$metaRows = [
    ['Report', 'Operating Expenses Register'],
    ['Store', $currentBusiness['name'] ?: APP_NAME],
    ['Store GSTIN', $currentBusiness['gstin'] ?: '-'],
    ['Generated On', date('d M Y, h:i A')],
    ['Entries', count($expenses)]
];

// CSV Export
if ($exportMode === 'csv') {
    $rows = [];
    foreach ($expenses as $ex) {
        $rows[] = [
            $ex['id'],
            formatDate($ex['expense_date']),
            $ex['category'],
            $ex['title'],
            number_format((float)$ex['amount'], 2, '.', ''),
            $ex['payment_method'],
            $ex['notes']
        ];
    }
    $tRow = ['TOTAL (' . count($expenses) . ')', '', '', '', number_format($totalFilteredExpenses, 2, '.', ''), '', ''];
    exportStructuredCsv(
        'StockSense_Expenses_' . date('Ymd_His') . '.csv',
        ['ID', 'Date', 'Category', 'Title', 'Amount', 'Payment Method', 'Notes'],
        $rows,
        $metaRows,
        [$tRow]
    );
}

// PDF Export
if ($exportMode === 'pdf') {
    $opts = parsePdfExportOptions(['paper' => 'a4_p', 'density' => 'normal', 'show_summary' => '1']);
    $cols = [
        ['label' => 'Date', 'weight' => 14, 'align' => 'L'],
        ['label' => 'Category', 'weight' => 15, 'align' => 'L'],
        ['label' => 'Description', 'weight' => 28, 'align' => 'L'],
        ['label' => 'Mode', 'weight' => 13, 'align' => 'C'],
        ['label' => 'Notes', 'weight' => 16, 'align' => 'L'],
        ['label' => 'Amount', 'weight' => 14, 'align' => 'R'],
    ];
    $pdfRows = [];
    foreach ($expenses as $ex) {
        $pdfRows[] = [
            formatDate($ex['expense_date']),
            $ex['category'],
            $ex['title'],
            $ex['payment_method'],
            $ex['notes'] ?: '-',
            pdfCurrency($ex['amount'], $currentBusiness)
        ];
    }
    $tRow = ['TOTAL (' . count($expenses) . ')', '', '', '', '', pdfCurrency($totalFilteredExpenses, $currentBusiness)];
    exportReportPdf($currentBusiness, 'Operating Expenses Register', 'Store Overhead & Utility Costs', [
        ['label' => 'MTD Expenses', 'value' => pdfCurrency($monthMetrics['mtd_total'], $currentBusiness)],
        ['label' => 'Rent & Utilities', 'value' => pdfCurrency($monthMetrics['rent_total'] + $monthMetrics['electricity_total'], $currentBusiness)],
        ['label' => 'Salaries', 'value' => pdfCurrency($monthMetrics['salaries_total'], $currentBusiness)],
        ['label' => 'Filtered Total', 'value' => pdfCurrency($totalFilteredExpenses, $currentBusiness)],
    ], $cols, $pdfRows, $opts, $tRow, 'StockSense_Expenses_' . date('Ymd_His') . '.pdf');
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="print-only-header">
  <div style="display: flex; justify-content: space-between; align-items: flex-start;">
    <div>
      <div style="font-size: 16pt; font-weight: 800; color: #2563eb;"><?= htmlspecialchars($currentBusiness['name'] ?: APP_NAME) ?></div>
      <div style="font-size: 8.5pt; color: #475569;"><?= htmlspecialchars($currentBusiness['address'] ?? '') ?> <?= !empty($currentBusiness['gstin']) ? ' | GSTIN: ' . htmlspecialchars($currentBusiness['gstin']) : '' ?></div>
    </div>
    <div style="text-align: right;">
      <div style="font-size: 13pt; font-weight: 800;">OPERATING EXPENSES REGISTER</div>
      <div style="font-size: 8pt; color: #64748b;">Printed: <?= date('d M Y, h:i A') ?></div>
    </div>
  </div>
</div>

<div class="no-print" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.2rem; font-weight: 700;">Operating Expenses</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">Record rent, electricity bills, employee salaries, logistics transport, and shop maintenance.</p>
  </div>
  <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
    <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
      <span>Print</span>
    </button>
    <a href="<?= baseUrl('expenses.php?' . http_build_query(array_merge($_GET, ['export' => 'pdf']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
      <span>Download PDF</span>
    </a>
    <a href="<?= baseUrl('expenses.php?' . http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="btn btn-secondary btn-sm">
      <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      <span>Export CSV</span>
    </a>
  </div>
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

<!-- Summary Cards -->
<div class="metrics-grid" style="margin-bottom: 1.25rem;">
  <div class="metric-card">
    <div class="metric-label">This Month's Expenses</div>
    <div class="metric-value" style="color: var(--danger);"><?= formatCurrency($monthMetrics['mtd_total']) ?></div>
    <div class="metric-sub"><?= date('F Y') ?></div>
  </div>

  <div class="metric-card">
    <div class="metric-label">Rent & Utilities</div>
    <div class="metric-value"><?= formatCurrency($monthMetrics['rent_total'] + $monthMetrics['electricity_total']) ?></div>
    <div class="metric-sub">Shop lease + Power bills</div>
  </div>

  <div class="metric-card">
    <div class="metric-label">Salaries Payroll</div>
    <div class="metric-value"><?= formatCurrency($monthMetrics['salaries_total']) ?></div>
    <div class="metric-sub">Staff compensation</div>
  </div>

  <div class="metric-card">
    <div class="metric-label">Filtered Total</div>
    <div class="metric-value"><?= formatCurrency($totalFilteredExpenses) ?></div>
    <div class="metric-sub"><?= count($expenses) ?> entry(ies)</div>
  </div>
</div>

<!-- Add Expense Form Card -->
<div class="card no-print" style="margin-bottom: 1.25rem;">
  <div class="card-header">
    <div class="card-title">
      <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
      <span>Record New Operating Expense</span>
    </div>
  </div>
  <div class="card-body">
    <form method="POST" action="<?= baseUrl('expenses.php') ?>">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="add_expense">

      <div class="grid-form">
        <div class="form-group" style="grid-column: span 2;">
          <label class="form-label" for="title">Expense Description <span class="required">*</span></label>
          <input type="text" id="title" name="title" class="form-control" placeholder="e.g. October Shop Rent, Electricity Bill, Staff Salary" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="category">Category <span class="required">*</span></label>
          <select id="category" name="category" class="form-control" required>
            <?php foreach (getExpenseCategories() as $c): ?>
              <option value="<?= $c ?>"><?= $c ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Rent, Electricity, Salaries, Transport, Maintenance, Other</div>
        </div>

        <div class="form-group">
          <label class="form-label" for="amount">Amount <span class="required">*</span></label>
          <div class="input-group">
            <input type="number" step="0.01" min="0.01" id="amount" name="amount" class="form-control" placeholder="0.00" required>
            <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
          </div>
        </div>
      </div>

      <div class="grid-form">
        <div class="form-group">
          <label class="form-label" for="expense_date">Date Incurred <span class="required">*</span></label>
          <input type="date" id="expense_date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="payment_method">Paid Via <span class="required">*</span></label>
          <select id="payment_method" name="payment_method" class="form-control" required>
            <option value="Cash">Cash</option>
            <option value="UPI">UPI / GPay / PhonePe</option>
            <option value="Bank Transfer">Bank Transfer / NEFT</option>
            <option value="Card">Card</option>
            <option value="Other">Cheque / Other</option>
          </select>
        </div>

        <div class="form-group" style="grid-column: span 2;">
          <label class="form-label" for="notes">Notes / Voucher Reference</label>
          <input type="text" id="notes" name="notes" class="form-control" placeholder="Optional notes, receipt #, or remarks">
        </div>
      </div>

      <div style="display: flex; justify-content: flex-end; margin-top: 1rem;">
        <button type="submit" class="btn btn-primary" style="padding: 0.6rem 1.75rem;">
          Save Expense
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Filters Bar -->
<div class="card no-print" style="margin-bottom: 1.25rem;">
  <div class="card-body" style="padding: 1rem;">
    <form method="GET" action="<?= baseUrl('expenses.php') ?>" style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: flex-end;">
      
      <div style="flex: 2; min-width: 200px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Search Title</label>
        <div class="search-input-wrapper">
          <svg class="search-icon" width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
          <input type="text" name="search" class="form-control" placeholder="Search expense..." value="<?= htmlspecialchars($search) ?>">
        </div>
      </div>

      <div style="flex: 1; min-width: 140px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">Category</label>
        <select name="category" class="form-control">
          <option value="">All Categories</option>
          <?php foreach (getExpenseCategories() as $c): ?>
            <option value="<?= $c ?>" <?= ($filterCategory === $c) ? 'selected' : '' ?>><?= $c ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="flex: 1; min-width: 130px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">From Date</label>
        <input type="date" name="from_date" class="form-control" value="<?= htmlspecialchars($fromDate) ?>">
      </div>

      <div style="flex: 1; min-width: 130px;">
        <label class="form-label" style="margin-bottom: 0.25rem;">To Date</label>
        <input type="date" name="to_date" class="form-control" value="<?= htmlspecialchars($toDate) ?>">
      </div>

      <div style="display: flex; gap: 0.5rem;">
        <button type="submit" class="btn btn-primary">Filter</button>
        <?php if ($search || $filterCategory || $filterMethod || $fromDate || $toDate): ?>
          <a href="<?= baseUrl('expenses.php') ?>" class="btn btn-secondary">Clear</a>
        <?php endif; ?>
      </div>
    </form>
  </div>
</div>

<!-- Expenses Table -->
<div class="card">
  <div class="table-responsive">
    <table class="table">
      <thead>
        <tr>
          <th>Date</th>
          <th>Description</th>
          <th>Category</th>
          <th>Payment Method</th>
          <th>Notes / Voucher</th>
          <th class="text-right">Amount</th>
          <th class="text-right no-print">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($expenses)): ?>
          <tr>
            <td colspan="7" class="text-center" style="padding: 3rem; color: var(--text-muted);">
              No expense records found.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($expenses as $ex): ?>
            <tr>
              <td><?= formatDate($ex['expense_date']) ?></td>
              <td style="font-weight: 600; color: var(--text-main);">
                <?= htmlspecialchars($ex['title']) ?>
              </td>
              <td>
                <span class="badge badge-secondary"><?= htmlspecialchars($ex['category']) ?></span>
              </td>
              <td>
                <span class="badge badge-secondary"><?= htmlspecialchars($ex['payment_method']) ?></span>
              </td>
              <td style="font-size: 0.8125rem; color: var(--text-muted);">
                <?= htmlspecialchars($ex['notes'] ?: '-') ?>
              </td>
              <td class="text-right" style="font-weight: 700; color: var(--danger);">
                <?= formatCurrency($ex['amount']) ?>
              </td>
              <td class="text-right no-print">
                <a href="<?= baseUrl('expenses.php?delete=' . $ex['id'] . '&csrf_token=' . csrfToken()) ?>" class="btn btn-secondary btn-sm" style="color: var(--danger);" onclick="return confirm('Delete this expense record?');" title="Delete Expense">
                  &times;
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if (!empty($expenses)): ?>
        <tfoot>
          <tr style="background: #f8fafc; font-weight: 700;">
            <td colspan="5">TOTAL (<?= count($expenses) ?> expense(s))</td>
            <td class="text-right" style="color: var(--danger);"><?= formatCurrency($totalFilteredExpenses) ?></td>
            <td class="no-print"></td>
          </tr>
        </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

