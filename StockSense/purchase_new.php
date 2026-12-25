<?php
// purchase_new.php - Record New Supplier Purchase Order / Inward Goods

require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'Record Purchase Bill';
$errors = [];

// Fetch suppliers & products for dropdowns
$stmtSups = $pdo->prepare("SELECT id, name, company FROM suppliers WHERE business_id = ? ORDER BY company ASC, name ASC");
$stmtSups->execute([$businessId]);
$suppliers = $stmtSups->fetchAll();

$stmtProds = $pdo->prepare("SELECT id, name, sku, unit, purchase_price, stock_quantity FROM products WHERE business_id = ? AND status = 'active' ORDER BY name ASC");
$stmtProds->execute([$businessId]);
$productsList = $stmtProds->fetchAll();

$preSupplierId = (int)($_GET['supplier_id'] ?? 0);
$defaultPoNo = 'PO-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $invoiceNo = trim($_POST['invoice_no'] ?? '');
    $purchaseDate = trim($_POST['purchase_date'] ?? date('Y-m-d'));
    $paidAmount = max(0, (float)($_POST['paid_amount'] ?? 0));
    $paymentMethod = trim($_POST['payment_method'] ?? 'Cash');
    $dueDate = !empty($_POST['due_date']) ? trim($_POST['due_date']) : null;
    $notes = trim($_POST['notes'] ?? '');

    $itemProductIds = $_POST['items']['product_id'] ?? [];
    $itemQtys = $_POST['items']['quantity'] ?? [];
    $itemCosts = $_POST['items']['cost'] ?? [];

    if ($supplierId <= 0) {
        $errors[] = 'Please select a supplier.';
    }
    if (empty($invoiceNo)) {
        $errors[] = 'Supplier invoice / PO number is required.';
    }
    if (empty($purchaseDate)) {
        $errors[] = 'Purchase date is required.';
    }
    if (empty($itemProductIds)) {
        $errors[] = 'Please add at least one product item to the purchase bill.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // 1. Calculate items & bill total
            $totalBill = 0.0;
            $itemsToProcess = [];

            for ($i = 0; $i < count($itemProductIds); $i++) {
                $pid = (int)($itemProductIds[$i] ?? 0);
                $qty = (float)($itemQtys[$i] ?? 0);
                $cost = (float)($itemCosts[$i] ?? 0);

                if ($pid <= 0 || $qty <= 0) continue;

                $stmtP = $pdo->prepare("SELECT id, name, sku, unit, stock_quantity FROM products WHERE id = ? AND business_id = ? FOR UPDATE");
                $stmtP->execute([$pid, $businessId]);
                $prod = $stmtP->fetch();

                if (!$prod) throw new Exception("Product ID $pid not found.");

                $sub = round($qty * $cost, 2);
                $totalBill += $sub;

                $itemsToProcess[] = [
                    'product_id' => $pid,
                    'product_name' => $prod['name'],
                    'unit' => $prod['unit'],
                    'quantity' => $qty,
                    'cost' => $cost,
                    'subtotal' => $sub,
                    'current_stock' => (float)$prod['stock_quantity']
                ];
            }

            if (empty($itemsToProcess)) {
                throw new Exception("Please specify at least one product with positive quantity and cost.");
            }

            // Cap paid amount to total bill
            if ($paidAmount > $totalBill) {
                $paidAmount = $totalBill;
            }

            $dueAmount = round($totalBill - $paidAmount, 2);

            // Determine payment status
            if ($dueAmount <= 0) {
                $paymentStatus = 'paid';
            } elseif ($paidAmount > 0) {
                $paymentStatus = 'partial';
            } else {
                $paymentStatus = 'unpaid';
            }

            // If due > 0 and no due date given, default due date to 15 days ahead
            if ($dueAmount > 0 && empty($dueDate)) {
                $dueDate = date('Y-m-d', strtotime('+15 days'));
            }

            // 2. Insert into purchases
            $stmtPurch = $pdo->prepare("INSERT INTO purchases (
                business_id, supplier_id, invoice_no, purchase_date, 
                total_amount, paid_amount, due_amount, due_date, 
                payment_status, payment_method, notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stmtPurch->execute([
                $businessId,
                $supplierId,
                $invoiceNo,
                $purchaseDate,
                $totalBill,
                $paidAmount,
                $dueAmount,
                $dueDate,
                $paymentStatus,
                $paymentMethod,
                $notes
            ]);
            $purchaseId = (int)$pdo->lastInsertId();

            // 3. Insert purchase items, add stock, record movements
            $stmtItem = $pdo->prepare("INSERT INTO purchase_items (
                purchase_id, product_id, product_name, unit, quantity, unit_price, subtotal
            ) VALUES (?, ?, ?, ?, ?, ?, ?)");

            $stmtStockAdd = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ?, purchase_price = ? WHERE id = ? AND business_id = ?");

            $stmtMove = $pdo->prepare("INSERT INTO stock_movements (
                business_id, product_id, type, quantity, previous_stock, new_stock, reference_id, reference_type, notes, created_by
            ) VALUES (?, ?, 'PURCHASE', ?, ?, ?, ?, 'PURCHASE_BILL', ?, ?)");

            foreach ($itemsToProcess as $item) {
                $stmtItem->execute([
                    $purchaseId,
                    $item['product_id'],
                    $item['product_name'],
                    $item['unit'],
                    $item['quantity'],
                    $item['cost'],
                    $item['subtotal']
                ]);

                // Increment stock and update purchase cost
                $stmtStockAdd->execute([
                    $item['quantity'],
                    $item['cost'],
                    $item['product_id'],
                    $businessId
                ]);

                // Audit log in stock_movements
                $prev = $item['current_stock'];
                $new = $prev + $item['quantity'];
                $stmtMove->execute([
                    $businessId,
                    $item['product_id'],
                    $item['quantity'],
                    $prev,
                    $new,
                    $purchaseId,
                    "Inward stock via Supplier PO #$invoiceNo",
                    $currentUser['name']
                ]);
            }

            // 4. Record supplier payment if paidAmount > 0
            if ($paidAmount > 0) {
                $stmtPay = $pdo->prepare("INSERT INTO supplier_payments (
                    business_id, supplier_id, purchase_id, amount, payment_date, payment_method, reference_no, notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtPay->execute([
                    $businessId,
                    $supplierId,
                    $purchaseId,
                    $paidAmount,
                    $purchaseDate,
                    $paymentMethod,
                    "PO-$invoiceNo-INIT",
                    "Payment recorded at purchase entry"
                ]);
            }

            $pdo->commit();

            setFlash('success', "Purchase Bill #$invoiceNo recorded successfully! Stock quantities have been updated.");
            redirect('purchase_view.php?id=' . $purchaseId);

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $e->getMessage();
        }
    }
}

$productsJson = json_encode($productsList);

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 950px; margin: 0 auto;">
  <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
    <div>
      <h2 style="font-size: 1.25rem; font-weight: 700;">Record Supplier Purchase Bill</h2>
      <p style="font-size: 0.8125rem; color: var(--text-muted);">Inward fresh stock from vendor, set purchase costs, record payments, and track credit dues.</p>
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

  <form method="POST" action="<?= baseUrl('purchase_new.php') ?>" id="purchaseForm">
    <?= csrfField() ?>

    <!-- Supplier & Bill Header Details -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">Vendor & Bill Details</div>
      </div>
      <div class="card-body">
        <div class="grid-form">
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="supplier_id">Select Supplier <span class="required">*</span></label>
            <select id="supplier_id" name="supplier_id" class="form-control" required>
              <option value="">-- Choose Supplier --</option>
              <?php foreach ($suppliers as $sup): ?>
                <option value="<?= $sup['id'] ?>" <?= ($preSupplierId === (int)$sup['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($sup['company'] ? $sup['company'] . ' (' . $sup['name'] . ')' : $sup['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">
              Vendor not listed? <a href="<?= baseUrl('supplier_add.php') ?>" target="_blank" style="color: var(--primary);">+ Add Supplier</a>
            </div>
          </div>

          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="invoice_no">Supplier Bill / PO # <span class="required">*</span></label>
            <input type="text" id="invoice_no" name="invoice_no" class="form-control" value="<?= htmlspecialchars($defaultPoNo) ?>" required>
          </div>

          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="purchase_date">Purchase Date <span class="required">*</span></label>
            <input type="date" id="purchase_date" name="purchase_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
        </div>
      </div>
    </div>

    <!-- Items Section -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">Inward Items & Quantities</div>
        <button type="button" class="btn btn-secondary btn-sm" id="addPurchaseItemBtn">
          + Add Product Line
        </button>
      </div>

      <div class="table-responsive">
        <table class="table">
          <thead>
            <tr>
              <th style="width: 45%;">Product</th>
              <th style="width: 20%;">Purchase Cost (<?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?>)</th>
              <th style="width: 15%;">Quantity</th>
              <th class="text-right" style="width: 15%;">Subtotal (<?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?>)</th>
              <th class="text-center" style="width: 5%;"></th>
            </tr>
          </thead>
          <tbody id="purchaseItemsBody">
            <!-- Dynamically generated rows -->
          </tbody>
        </table>
      </div>
    </div>

    <!-- Payment & Terms -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">Payment Settlement & Dues</div>
      </div>
      <div class="card-body">
        <div class="grid-form">
          <div class="form-group">
            <label class="form-label">Total Purchase Bill</label>
            <div style="font-size: 1.5rem; font-weight: 700; color: var(--primary);">
              <?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?><span id="totalBillDisplay">0.00</span>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="paid_amount">Amount Paid Now</label>
            <div class="input-group">
              <input type="number" step="0.01" min="0" id="paid_amount" name="paid_amount" class="form-control" value="0.00">
              <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
            </div>
            <div class="form-text">0 for full credit, or partial amount</div>
          </div>

          <div class="form-group">
            <label class="form-label">Outstanding Due Amount</label>
            <div style="font-size: 1.5rem; font-weight: 700; color: var(--danger);">
              <?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?><span id="dueAmountDisplay">0.00</span>
            </div>
          </div>
        </div>

        <div class="grid-form" style="margin-top: 0.5rem;">
          <div class="form-group">
            <label class="form-label" for="payment_method">Payment Method</label>
            <select id="payment_method" name="payment_method" class="form-control">
              <option value="Cash">Cash</option>
              <option value="Bank Transfer">Bank Transfer / NEFT</option>
              <option value="UPI">UPI</option>
              <option value="Card">Card</option>
              <option value="Other">Cheque / Other</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="due_date">Payment Due Date (If Pending)</label>
            <input type="date" id="due_date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+15 days')) ?>">
            <div class="form-text">Sets reminder on dashboard for overdue tracking</div>
          </div>

          <div class="form-group">
            <label class="form-label" for="notes">Notes / Consignment Ref</label>
            <input type="text" id="notes" name="notes" class="form-control" placeholder="e.g. Batch #102, Transporter receipt">
          </div>
        </div>

        <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--border-color);">
          <a href="<?= baseUrl('purchases.php') ?>" class="btn btn-secondary">Cancel</a>
          <button type="submit" class="btn btn-primary btn-lg" style="padding: 0.65rem 2rem;">
            Save Purchase & Inward Stock &rarr;
          </button>
        </div>
      </div>
    </div>
  </form>
</div>

<script>
const products = <?= $productsJson ?>;
const itemsBody = document.getElementById('purchaseItemsBody');
const addItemBtn = document.getElementById('addPurchaseItemBtn');
const paidInput = document.getElementById('paid_amount');
const totalBillDisplay = document.getElementById('totalBillDisplay');
const dueAmountDisplay = document.getElementById('dueAmountDisplay');

function calculatePurchaseTotals() {
  let total = 0;
  itemsBody.querySelectorAll('tr').forEach(row => {
    const qty = parseFloat(row.querySelector('.purch-qty').value) || 0;
    const cost = parseFloat(row.querySelector('.purch-cost').value) || 0;
    const lineSub = qty * cost;
    row.querySelector('.purch-line-total').textContent = lineSub.toFixed(2);
    total += lineSub;
  });

  totalBillDisplay.textContent = total.toFixed(2);
  const paid = parseFloat(paidInput.value) || 0;
  const due = Math.max(0, total - paid);
  dueAmountDisplay.textContent = due.toFixed(2);
}

function addPurchaseRow() {
  const row = document.createElement('tr');
  let opts = '<option value="">-- Choose Product --</option>';
  products.forEach(p => {
    opts += `<option value="${p.id}" data-cost="${p.purchase_price}" data-unit="${p.unit}">${p.name} (${p.unit})</option>`;
  });

  row.innerHTML = `
    <td>
      <select name="items[product_id][]" class="form-control purch-prod-select" required>
        ${opts}
      </select>
    </td>
    <td>
      <input type="number" step="0.01" min="0" name="items[cost][]" class="form-control purch-cost" placeholder="0.00" required>
    </td>
    <td>
      <div style="display: flex; align-items: center; gap: 4px;">
        <input type="number" step="0.01" min="0.01" name="items[quantity][]" class="form-control purch-qty" value="1" required style="width: 80px;">
        <span class="purch-unit" style="font-size: 0.75rem; color: #64748b;">pcs</span>
      </div>
    </td>
    <td class="text-right" style="font-weight: 600;">
      <span class="purch-line-total">0.00</span>
    </td>
    <td class="text-center">
      <button type="button" class="btn btn-secondary btn-sm remove-purch-btn" style="color: var(--danger); padding: 2px 6px;">&times;</button>
    </td>
  `;

  const prodSel = row.querySelector('.purch-prod-select');
  const costInp = row.querySelector('.purch-cost');
  const qtyInp = row.querySelector('.purch-qty');
  const unitSpan = row.querySelector('.purch-unit');
  const removeBtn = row.querySelector('.remove-purch-btn');

  prodSel.addEventListener('change', function () {
    const opt = this.options[this.selectedIndex];
    if (opt && opt.value) {
      costInp.value = parseFloat(opt.getAttribute('data-cost') || 0).toFixed(2);
      unitSpan.textContent = opt.getAttribute('data-unit') || 'Piece';
    } else {
      costInp.value = '';
      unitSpan.textContent = '';
    }
    calculatePurchaseTotals();
  });

  costInp.addEventListener('input', calculatePurchaseTotals);
  qtyInp.addEventListener('input', calculatePurchaseTotals);

  removeBtn.addEventListener('click', function () {
    if (itemsBody.querySelectorAll('tr').length > 1) {
      row.remove();
      calculatePurchaseTotals();
    } else {
      alert('Purchase bill must contain at least one item.');
    }
  });

  itemsBody.appendChild(row);
}

addItemBtn.addEventListener('click', addPurchaseRow);
paidInput.addEventListener('input', calculatePurchaseTotals);

// Initial row
addPurchaseRow();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

