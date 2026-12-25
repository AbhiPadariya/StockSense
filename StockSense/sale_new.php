<?php
// sale_new.php - New Sale / Point of Sale (POS)

require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'New Sale (POS)';
$errors = [];

// Fetch active products with stock > 0 (or all active)
$stmtProds = $pdo->prepare("SELECT id, name, sku, unit, purchase_price, selling_price, stock_quantity FROM products WHERE business_id = ? AND status = 'active' ORDER BY name ASC");
$stmtProds->execute([$businessId]);
$productsList = $stmtProds->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $customerPhone = trim($_POST['customer_phone'] ?? '');
    $customerName = trim($_POST['customer_name'] ?? '');
    $customerEmail = trim($_POST['customer_email'] ?? '');
    $customerAddress = trim($_POST['customer_address'] ?? '');

    $itemProductIds = $_POST['items']['product_id'] ?? [];
    $itemPrices = $_POST['items']['price'] ?? [];
    $itemQtys = $_POST['items']['quantity'] ?? [];

    $discountPercent = max(0, min(100, (float)($_POST['discount_percent'] ?? 0)));
    $gstPercent = max(0, min(100, (float)($_POST['gst_percent'] ?? 0)));
    $paymentMethod = trim($_POST['payment_method'] ?? 'Cash');
    $notes = trim($_POST['notes'] ?? '');

    // Server-side validation
    if (empty($customerPhone)) {
        $errors[] = 'Customer mobile number is required.';
    }
    if (empty($customerName)) {
        $customerName = 'Customer ' . substr($customerPhone, -4);
    }
    if (empty($itemProductIds)) {
        $errors[] = 'At least one product item is required for the sale.';
    }

    // Validate valid payment method
    if (!in_array($paymentMethod, getSupportedPaymentMethods())) {
        $paymentMethod = 'Cash';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // 1. Resolve or Create Customer
            $stmtCust = $pdo->prepare("SELECT id FROM customers WHERE business_id = ? AND phone = ? LIMIT 1");
            $stmtCust->execute([$businessId, $customerPhone]);
            $existingCust = $stmtCust->fetch();

            if ($existingCust) {
                $customerId = (int)$existingCust['id'];
                // Update customer name/address if previously blank
                $stmtCustUp = $pdo->prepare("UPDATE customers SET 
                    name = COALESCE(NULLIF(?, ''), name),
                    email = COALESCE(NULLIF(?, ''), email),
                    address = COALESCE(NULLIF(?, ''), address)
                WHERE id = ? AND business_id = ?");
                $stmtCustUp->execute([$customerName, $customerEmail, $customerAddress, $customerId, $businessId]);
            } else {
                // Save new customer when first sale is completed! (Prompt Requirement)
                $stmtNewCust = $pdo->prepare("INSERT INTO customers (business_id, name, phone, email, address) VALUES (?, ?, ?, ?, ?)");
                $stmtNewCust->execute([$businessId, $customerName, $customerPhone, $customerEmail, $customerAddress]);
                $customerId = (int)$pdo->lastInsertId();
            }

            // 2. Calculate Item Line Totals, Stock Checks, and COGS
            $subtotal = 0.0;
            $totalCost = 0.0;
            $itemsToProcess = [];

            for ($i = 0; $i < count($itemProductIds); $i++) {
                $pid = (int)($itemProductIds[$i] ?? 0);
                $qty = (float)($itemQtys[$i] ?? 0);
                $price = (float)($itemPrices[$i] ?? 0);

                if ($pid <= 0 || $qty <= 0) continue;

                // Lock product row to prevent race conditions & check stock
                $stmtProdCheck = $pdo->prepare("SELECT id, name, sku, unit, purchase_price, selling_price, stock_quantity FROM products WHERE id = ? AND business_id = ? FOR UPDATE");
                $stmtProdCheck->execute([$pid, $businessId]);
                $prodData = $stmtProdCheck->fetch();

                if (!$prodData) {
                    throw new Exception("Product ID $pid not found in inventory.");
                }

                $availStock = (float)$prodData['stock_quantity'];
                if ($qty > $availStock) {
                    throw new Exception("Insufficient stock for \"{$prodData['name']}\". Requested: $qty {$prodData['unit']}, Available: $availStock {$prodData['unit']}.");
                }

                $lineTotal = round($qty * $price, 2);
                $unitCost = (float)$prodData['purchase_price'];
                $lineCost = round($qty * $unitCost, 2);

                $subtotal += $lineTotal;
                $totalCost += $lineCost;

                $itemsToProcess[] = [
                    'product_id' => $pid,
                    'product_name' => $prodData['name'],
                    'unit' => $prodData['unit'],
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'unit_cost' => $unitCost,
                    'subtotal' => $lineTotal,
                    'cost' => $lineCost,
                    'current_stock' => $availStock
                ];
            }

            if (empty($itemsToProcess)) {
                throw new Exception("Please select at least one valid item with positive quantity.");
            }

            // 3. Calculate Discount, GST, Payable Total and Profit
            $discountAmount = round($subtotal * ($discountPercent / 100), 2);
            $taxableAmount = max(0, $subtotal - $discountAmount);
            $gstAmount = round($taxableAmount * ($gstPercent / 100), 2);
            $grandTotal = round($taxableAmount + $gstAmount, 2);

            // Gross Profit = (Subtotal - Discount) - Cost of Goods Sold
            // GST collected is passed to government, not store profit
            $grossProfit = round(($subtotal - $discountAmount) - $totalCost, 2);

            // 4. Generate Unique Sequential Invoice Number
            // Format: INV-YYYYMMDD-XXXX
            $datePrefix = date('Ymd');
            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM sales WHERE business_id = ? AND sale_date = CURDATE()");
            $stmtCount->execute([$businessId]);
            $todaySeq = ((int)$stmtCount->fetchColumn()) + 1;
            $invoiceNo = 'INV-' . $datePrefix . '-' . str_pad($todaySeq, 3, '0', STR_PAD_LEFT);

            // Double check uniqueness
            $stmtInvCheck = $pdo->prepare("SELECT id FROM sales WHERE business_id = ? AND invoice_no = ?");
            $stmtInvCheck->execute([$businessId, $invoiceNo]);
            if ($stmtInvCheck->fetch()) {
                $invoiceNo = 'INV-' . $datePrefix . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
            }

            // 5. Insert Sale Header
            $stmtSale = $pdo->prepare("INSERT INTO sales (
                business_id, customer_id, invoice_no, sale_date, subtotal, 
                discount_percent, discount, tax_percent, tax, total_amount, 
                cost_amount, profit_amount, payment_method, payment_status, notes
            ) VALUES (?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, 'paid', ?)");

            $stmtSale->execute([
                $businessId,
                $customerId,
                $invoiceNo,
                $subtotal,
                $discountPercent,
                $discountAmount,
                $gstPercent,
                $gstAmount,
                $grandTotal,
                $totalCost,
                $grossProfit,
                $paymentMethod,
                $notes
            ]);
            $saleId = (int)$pdo->lastInsertId();

            // 6. Insert Sale Items, Deduct Stock, and Record Movement Logs
            $stmtItem = $pdo->prepare("INSERT INTO sale_items (
                sale_id, product_id, product_name, unit, quantity, unit_price, unit_cost, subtotal, profit
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stmtStockUp = $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ? AND business_id = ?");

            $stmtMovement = $pdo->prepare("INSERT INTO stock_movements (
                business_id, product_id, type, quantity, previous_stock, new_stock, reference_id, reference_type, notes, created_by
            ) VALUES (?, ?, 'SALE', ?, ?, ?, ?, 'INVOICE', ?, ?)");

            foreach ($itemsToProcess as $item) {
                // Line profit after proportional discount
                $itemPortion = ($subtotal > 0) ? ($item['subtotal'] / $subtotal) : 0;
                $itemDisc = round($discountAmount * $itemPortion, 2);
                $itemNetRevenue = $item['subtotal'] - $itemDisc;
                $itemProfit = round($itemNetRevenue - $item['cost'], 2);

                $stmtItem->execute([
                    $saleId,
                    $item['product_id'],
                    $item['product_name'],
                    $item['unit'],
                    $item['quantity'],
                    $item['unit_price'],
                    $item['unit_cost'],
                    $item['subtotal'],
                    $itemProfit
                ]);

                // Update physical stock
                $stmtStockUp->execute([$item['quantity'], $item['product_id'], $businessId]);

                // Stock movement audit entry
                $prevStock = $item['current_stock'];
                $newStock = $prevStock - $item['quantity'];
                $stmtMovement->execute([
                    $businessId,
                    $item['product_id'],
                    $item['quantity'],
                    $prevStock,
                    $newStock,
                    $saleId,
                    "Sold under Invoice #$invoiceNo",
                    $currentUser['name']
                ]);
            }

            $pdo->commit();

            setFlash('success', 'Sale completed! Invoice #' . $invoiceNo . ' has been generated.');
            redirect('invoice.php?id=' . $saleId);

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $e->getMessage();
        }
    }
}

// Pass products to JS
$productsJson = json_encode($productsList);

require_once __DIR__ . '/includes/header.php';
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
  <div>
    <h2 style="font-size: 1.25rem; font-weight: 700;">Point of Sale (POS)</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">Enter customer phone, pick products, adjust discount/GST, and generate invoice.</p>
  </div>
  <a href="<?= baseUrl('sales.php') ?>" class="btn btn-secondary btn-sm">
    View Invoices History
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

<form method="POST" action="<?= baseUrl('sale_new.php') ?>" id="posForm">
  <?= csrfField() ?>
  <input type="hidden" name="subtotal" id="subtotalHidden" value="0.00">
  <input type="hidden" name="discount_amount" id="discountAmountHidden" value="0.00">
  <input type="hidden" name="gst_amount" id="gstAmountHidden" value="0.00">
  <input type="hidden" name="grand_total" id="grandTotalHidden" value="0.00">

  <div class="pos-layout">
    <!-- Left Main Column: Customer & Items -->
    <div>
      
      <!-- Customer Information Card -->
      <div class="card">
        <div class="card-header">
          <div class="card-title">
            <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            <span>Customer Information</span>
          </div>
          <div id="customerLookupBadge"></div>
        </div>
        <div class="card-body">
          <div class="grid-form">
            <div class="form-group" style="margin-bottom: 0;">
              <label class="form-label" for="customerPhone">Mobile Number <span class="required">*</span></label>
              <input type="tel" id="customerPhone" name="customer_phone" class="form-control" placeholder="e.g. 9820123456" required autofocus>
              <div class="form-text">Type phone to auto-retrieve returning customer details</div>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
              <label class="form-label" for="customerName">Customer Name <span class="required">*</span></label>
              <input type="text" id="customerName" name="customer_name" class="form-control" placeholder="Full name">
            </div>

            <div class="form-group" style="margin-bottom: 0;">
              <label class="form-label" for="customerEmail">Email Address (Optional)</label>
              <input type="email" id="customerEmail" name="customer_email" class="form-control" placeholder="customer@gmail.com">
            </div>

            <div class="form-group" style="margin-bottom: 0;">
              <label class="form-label" for="customerAddress">Address / City (Optional)</label>
              <input type="text" id="customerAddress" name="customer_address" class="form-control" placeholder="Street, City">
            </div>
          </div>
        </div>
      </div>

      <!-- Items Section -->
      <div class="card">
        <div class="card-header">
          <div class="card-title">
            <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
            <span>Products to Bill</span>
          </div>
          <button type="button" class="btn btn-secondary btn-sm" id="addItemBtn">
            + Add Product Line
          </button>
        </div>
        
        <div class="table-responsive">
          <table class="table pos-items-table">
            <thead>
              <tr>
                <th>Product & SKU</th>
                <th>Price (<?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?>)</th>
                <th>Qty</th>
                <th class="text-right">Line Total (<?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?>)</th>
                <th class="text-center"></th>
              </tr>
            </thead>
            <tbody id="posItemsBody">
              <!-- Dynamically populated rows by pos.js -->
            </tbody>
          </table>
        </div>
      </div>

      <!-- Notes -->
      <div class="card">
        <div class="card-body" style="padding: 1rem;">
          <label class="form-label" for="notes">Sale Remarks / Memo</label>
          <input type="text" id="notes" name="notes" class="form-control" placeholder="Optional notes printed on invoice">
        </div>
      </div>

    </div>

    <!-- Right Summary Column -->
    <div>
      <div class="card pos-summary-card">
        <div class="card-header">
          <div class="card-title">Payment & Totals</div>
        </div>
        <div class="card-body">
          
          <div class="summary-row">
            <span style="color: var(--text-muted);">Subtotal</span>
            <span style="font-weight: 600;">
              <?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?><span id="posSubtotal">0.00</span>
            </span>
          </div>

          <!-- Discount -->
          <div style="margin: 0.75rem 0; padding: 0.75rem; background: #f8fafc; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.35rem;">
              <label class="form-label" for="discountPercent" style="margin-bottom: 0; font-size: 0.8125rem;">
                Discount (%)
              </label>
              <span style="font-size: 0.8125rem; font-weight: 600; color: var(--danger);">
                - <?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?><span id="posDiscountAmount">0.00</span>
              </span>
            </div>
            <input type="number" step="0.5" min="0" max="100" id="discountPercent" name="discount_percent" class="form-control" value="0">
          </div>

          <!-- GST Rate -->
          <div style="margin: 0.75rem 0; padding: 0.75rem; background: #f8fafc; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.35rem;">
              <label class="form-label" for="gstPercent" style="margin-bottom: 0; font-size: 0.8125rem;">
                GST Rate (%)
              </label>
              <span style="font-size: 0.8125rem; font-weight: 600; color: var(--primary);">
                + <?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?><span id="posGstAmount">0.00</span>
              </span>
            </div>
            <select id="gstPercent" name="gst_percent" class="form-control">
              <option value="0">0% (GST Exempt / Non-GST)</option>
              <option value="5">5% GST (Essentials & Groceries)</option>
              <option value="12">12% GST (Standard)</option>
              <option value="18" selected>18% GST (Standard Services & Electronics)</option>
              <option value="28">28% GST (Luxury & Auto)</option>
            </select>
          </div>

          <!-- Total Payable -->
          <div class="summary-row total">
            <span>Payable Amount</span>
            <span>
              <?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?><span id="posGrandTotal">0.00</span>
            </span>
          </div>

          <!-- Payment Method -->
          <div style="margin-top: 1.25rem;">
            <label class="form-label">Payment Method <span class="required">*</span></label>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem;">
              <label style="border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 0.6rem; display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                <input type="radio" name="payment_method" value="Cash" checked>
                <span>Cash</span>
              </label>
              <label style="border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 0.6rem; display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                <input type="radio" name="payment_method" value="UPI">
                <span>UPI / QR</span>
              </label>
              <label style="border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 0.6rem; display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                <input type="radio" name="payment_method" value="Card">
                <span>Card (Debit/Credit)</span>
              </label>
              <label style="border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 0.6rem; display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                <input type="radio" name="payment_method" value="Other">
                <span>Other / Cheque</span>
              </label>
            </div>
          </div>

          <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top: 1.5rem; font-weight: 700; box-shadow: 0 4px 12px rgba(37, 99, 235, 0.35);">
            Complete Sale & Print Invoice &rarr;
          </button>
        </div>
      </div>
    </div>
  </div>
</form>

<script>
window.BASE_URL = '<?= baseUrl() ?>';
window.POS_PRODUCTS = <?= $productsJson ?>;
</script>
<script src="<?= baseUrl('assets/js/pos.js') ?>"></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

