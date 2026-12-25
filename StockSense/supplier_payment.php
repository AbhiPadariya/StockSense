<?php
// supplier_payment.php - Record & Allocate Supplier Payments

require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'Record Supplier Payment';
$errors = [];

$prePurchaseId = (int)($_GET['purchase_id'] ?? 0);
$preSupplierId = (int)($_GET['supplier_id'] ?? 0);

if ($prePurchaseId > 0 && $preSupplierId === 0) {
    $stmtP = $pdo->prepare("SELECT supplier_id, due_amount FROM purchases WHERE id = ? AND business_id = ?");
    $stmtP->execute([$prePurchaseId, $businessId]);
    $pData = $stmtP->fetch();
    if ($pData) {
        $preSupplierId = (int)$pData['supplier_id'];
    }
}

// Fetch suppliers with outstanding dues
$stmtSups = $pdo->prepare("SELECT 
    s.id, s.name, s.company,
    COALESCE(SUM(p.due_amount), 0) as total_due
FROM suppliers s
LEFT JOIN purchases p ON s.id = p.supplier_id
WHERE s.business_id = ?
GROUP BY s.id
ORDER BY total_due DESC, s.name ASC");
$stmtSups->execute([$businessId]);
$suppliers = $stmtSups->fetchAll();

// Fetch pending purchases for selected supplier if any
$pendingPurchases = [];
if ($preSupplierId > 0) {
    $stmtPending = $pdo->prepare("SELECT id, invoice_no, purchase_date, total_amount, paid_amount, due_amount, due_date 
        FROM purchases 
        WHERE business_id = ? AND supplier_id = ? AND due_amount > 0 
        ORDER BY due_date ASC, id ASC");
    $stmtPending->execute([$businessId, $preSupplierId]);
    $pendingPurchases = $stmtPending->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $purchaseId = !empty($_POST['purchase_id']) ? (int)$_POST['purchase_id'] : null;
    $amount = (float)($_POST['amount'] ?? 0);
    $paymentDate = trim($_POST['payment_date'] ?? date('Y-m-d'));
    $paymentMethod = trim($_POST['payment_method'] ?? 'Bank Transfer');
    $referenceNo = trim($_POST['reference_no'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if ($supplierId <= 0) {
        $errors[] = 'Please select a supplier.';
    }
    if ($amount <= 0) {
        $errors[] = 'Payment amount must be greater than zero.';
    }
    if (empty($paymentDate)) {
        $errors[] = 'Payment date is required.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            if ($purchaseId && $purchaseId > 0) {
                // Paying a specific purchase bill
                $stmtCheck = $pdo->prepare("SELECT id, invoice_no, total_amount, paid_amount, due_amount FROM purchases WHERE id = ? AND supplier_id = ? AND business_id = ? FOR UPDATE");
                $stmtCheck->execute([$purchaseId, $supplierId, $businessId]);
                $purch = $stmtCheck->fetch();

                if (!$purch) {
                    throw new Exception("Selected purchase invoice not found for this supplier.");
                }

                $due = (float)$purch['due_amount'];
                if ($amount > $due) {
                    // Cap payment to due amount
                    $amount = $due;
                }

                $newPaid = (float)$purch['paid_amount'] + $amount;
                $newDue = max(0, $due - $amount);
                $newStatus = ($newDue <= 0) ? 'paid' : 'partial';

                // Update purchase
                $stmtUp = $pdo->prepare("UPDATE purchases SET paid_amount = ?, due_amount = ?, payment_status = ? WHERE id = ?");
                $stmtUp->execute([$newPaid, $newDue, $newStatus, $purchaseId]);

                // Record payment
                $stmtPay = $pdo->prepare("INSERT INTO supplier_payments (
                    business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtPay->execute([
                    $businessId,
                    $supplierId,
                    $purchaseId,
                    $amount,
                    $paymentDate,
                    $paymentMethod,
                    $referenceNo,
                    $notes ?: ("Settlement for PO #" . $purch['invoice_no'])
                ]);

            } else {
                // Auto-allocate across oldest outstanding purchases for this supplier (FIFO)
                $stmtFIFO = $pdo->prepare("SELECT id, invoice_no, total_amount, paid_amount, due_amount FROM purchases WHERE business_id = ? AND supplier_id = ? AND due_amount > 0 ORDER BY purchase_date ASC, id ASC FOR UPDATE");
                $stmtFIFO->execute([$businessId, $supplierId]);
                $unpaidList = $stmtFIFO->fetchAll();

                if (empty($unpaidList)) {
                    throw new Exception("This supplier has no outstanding purchase dues to allocate payments to.");
                }

                $remainingToAllocate = $amount;

                foreach ($unpaidList as $up) {
                    if ($remainingToAllocate <= 0) break;

                    $pDue = (float)$up['due_amount'];
                    $alloc = min($remainingToAllocate, $pDue);

                    $newPaid = (float)$up['paid_amount'] + $alloc;
                    $newDue = max(0, $pDue - $alloc);
                    $newStatus = ($newDue <= 0) ? 'paid' : 'partial';

                    $stmtUp = $pdo->prepare("UPDATE purchases SET paid_amount = ?, due_amount = ?, payment_status = ? WHERE id = ?");
                    $stmtUp->execute([$newPaid, $newDue, $newStatus, $up['id']]);

                    // Record payment portion
                    $stmtPay = $pdo->prepare("INSERT INTO supplier_payments (
                        business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmtPay->execute([
                        $businessId,
                        $supplierId,
                        $up['id'],
                        $alloc,
                        $paymentDate,
                        $paymentMethod,
                        $referenceNo,
                        $notes ?: ("Auto-allocated settlement to PO #" . $up['invoice_no'])
                    ]);

                    $remainingToAllocate -= $alloc;
                }
            }

            $pdo->commit();

            setFlash('success', 'Supplier payment of ' . formatCurrency($amount) . ' has been recorded and allocated successfully!');
            if ($purchaseId && $purchaseId > 0) {
                redirect('purchase_view.php?id=' . $purchaseId);
            } else {
                redirect('supplier_view.php?id=' . $supplierId);
            }

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $e->getMessage();
        }
    }
}

// Fetch recent payment history
$stmtRecentPayments = $pdo->prepare("SELECT 
    sp.*,
    s.name as supplier_name,
    s.company as supplier_company,
    p.invoice_no as purchase_invoice_no
FROM supplier_payments sp
LEFT JOIN suppliers s ON sp.supplier_id = s.id
LEFT JOIN purchases p ON sp.purchase_id = p.id
WHERE sp.business_id = ?
ORDER BY sp.payment_date DESC, sp.id DESC
LIMIT 15");
$stmtRecentPayments->execute([$businessId]);
$recentPayments = $stmtRecentPayments->fetchAll();

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 900px; margin: 0 auto;">
  <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
    <div>
      <h2 style="font-size: 1.25rem; font-weight: 700;">Record Supplier Payment</h2>
      <p style="font-size: 0.8125rem; color: var(--text-muted);">Settle supplier credit invoices individually or auto-allocate payments across oldest bills.</p>
    </div>
    <a href="<?= baseUrl('purchases.php') ?>" class="btn btn-secondary btn-sm">
      &larr; Back to Purchases
    </a>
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

  <div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header">
      <div class="card-title">Payment Voucher</div>
    </div>
    <div class="card-body">
      <form method="POST" action="<?= baseUrl('supplier_payment.php') ?>">
        <?= csrfField() ?>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="supplier_id">Select Supplier <span class="required">*</span></label>
            <select id="supplier_id" name="supplier_id" class="form-control" required onchange="window.location.href='<?= baseUrl('supplier_payment.php?supplier_id=') ?>' + this.value">
              <option value="">-- Choose Supplier --</option>
              <?php foreach ($suppliers as $sup): ?>
                <option value="<?= $sup['id'] ?>" <?= ($preSupplierId === (int)$sup['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($sup['company'] ?: $sup['name']) ?> (Outstanding: <?= formatCurrency($sup['total_due']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="purchase_id">Allocation Target</label>
            <select id="purchase_id" name="purchase_id" class="form-control" onchange="autoFillDueAmount(this)">
              <option value="" data-due="0">Auto-Allocate to Oldest Bills (Recommended)</option>
              <?php foreach ($pendingPurchases as $pp): ?>
                <option value="<?= $pp['id'] ?>" data-due="<?= $pp['due_amount'] ?>" <?= ($prePurchaseId === (int)$pp['id']) ? 'selected' : '' ?>>
                  Bill #<?= htmlspecialchars($pp['invoice_no']) ?> &bull; Due: <?= formatCurrency($pp['due_amount']) ?> (Due Date: <?= formatDate($pp['due_date']) ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">Choose specific bill or auto-distribute across outstanding credit</div>
          </div>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="amount">Payment Amount <span class="required">*</span></label>
            <div class="input-group">
              <input type="number" step="0.01" min="0.01" id="amount" name="amount" class="form-control" placeholder="0.00" required>
              <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="payment_date">Payment Date <span class="required">*</span></label>
            <input type="date" id="payment_date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="payment_method">Payment Mode <span class="required">*</span></label>
            <select id="payment_method" name="payment_method" class="form-control" required>
              <option value="Bank Transfer">Bank Transfer / NEFT / IMPS</option>
              <option value="UPI">UPI / GPay / PhonePe</option>
              <option value="Cash">Cash</option>
              <option value="Card">Card</option>
              <option value="Other">Cheque / Demand Draft</option>
            </select>
          </div>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="reference_no">Transaction Ref / Cheque #</label>
            <input type="text" id="reference_no" name="reference_no" class="form-control" placeholder="e.g. UTR-984210, CHQ-10492">
          </div>

          <div class="form-group" style="grid-column: span 2;">
            <label class="form-label" for="notes">Notes / Remarks</label>
            <input type="text" id="notes" name="notes" class="form-control" placeholder="Optional payment remarks">
          </div>
        </div>

        <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--border-color);">
          <a href="<?= baseUrl('purchases.php') ?>" class="btn btn-secondary">Cancel</a>
          <button type="submit" class="btn btn-success btn-lg" style="padding: 0.65rem 2rem;">
            Confirm & Settle Payment &rarr;
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Recent Supplier Payments History Table -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <span>Recent Supplier Payment Disbursals</span>
      </div>
    </div>
    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Supplier</th>
            <th>Applied To Bill</th>
            <th>Mode</th>
            <th>Reference #</th>
            <th class="text-right">Amount Paid</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($recentPayments)): ?>
            <tr>
              <td colspan="6" class="text-center" style="padding: 2.5rem; color: var(--text-muted);">
                No supplier payments recorded yet.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($recentPayments as $pay): ?>
              <tr>
                <td><?= formatDate($pay['payment_date']) ?></td>
                <td>
                  <div style="font-weight: 600;"><?= htmlspecialchars($pay['supplier_company'] ?: $pay['supplier_name'] ?: 'Unknown') ?></div>
                </td>
                <td>
                  <?php if ($pay['purchase_invoice_no']): ?>
                    <span style="font-family: monospace; font-weight: 600; color: var(--primary);">
                      <?= htmlspecialchars($pay['purchase_invoice_no']) ?>
                    </span>
                  <?php else: ?>
                    <span class="badge badge-secondary">Lump Sum</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge badge-secondary"><?= htmlspecialchars($pay['payment_method']) ?></span>
                </td>
                <td style="font-size: 0.8125rem; font-family: monospace; color: var(--text-muted);">
                  <?= htmlspecialchars($pay['reference_no'] ?: '-') ?>
                </td>
                <td class="text-right" style="font-weight: 700; color: var(--success);">
                  <?= formatCurrency($pay['amount']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function autoFillDueAmount(select) {
  const opt = select.options[select.selectedIndex];
  const due = parseFloat(opt.getAttribute('data-due')) || 0;
  if (due > 0) {
    document.getElementById('amount').value = due.toFixed(2);
  }
}

// Auto-fill on load if specific purchase pre-selected
document.addEventListener('DOMContentLoaded', function() {
  const sel = document.getElementById('purchase_id');
  if (sel && sel.selectedIndex > 0) {
    autoFillDueAmount(sel);
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

