<?php
// product_add.php - Simple Shopkeeper-Friendly Add Product & Inward Purchase Form

require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'Add Product & Inward Stock';
$errors = [];

// Fetch categories for dropdown
$stmtCats = $pdo->prepare("SELECT id, name FROM categories WHERE business_id = ? ORDER BY name ASC");
$stmtCats->execute([$businessId]);
$categories = $stmtCats->fetchAll();
$standardCategories = getStandardProductCategories();

// Fetch suppliers for dropdown
$stmtSups = $pdo->prepare("SELECT id, name, company, gstin, phone, email, address FROM suppliers WHERE business_id = ? ORDER BY company ASC, name ASC");
$stmtSups->execute([$businessId]);
$suppliers = $stmtSups->fetchAll();

// Fetch existing active products for auto-matching
$stmtProds = $pdo->prepare("SELECT id, name, sku, unit, purchase_price, selling_price, stock_quantity, category_id, supplier_id FROM products WHERE business_id = ? AND status = 'active' ORDER BY name ASC");
$stmtProds->execute([$businessId]);
$existingProducts = $stmtProds->fetchAll();

// Default values
$supplierMode = 'existing';
$supplierId = !empty($_GET['supplier_id']) ? (int)$_GET['supplier_id'] : '';
$newSupCompany = '';
$newSupName = '';
$newSupPhone = '';
$newSupEmail = '';
$newSupGstin = '';
$newSupAddress = '';
$supplierGstin = '';

$invoiceNo = 'INV-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
$purchaseDate = date('Y-m-d');
$transportCharges = '0.00';
$loadingCharges = '0.00';
$otherCharges = '0.00';
$additionalTax = '0.00';
$paidAmount = '';
$dueDate = date('Y-m-d', strtotime('+15 days'));
$paymentMethod = 'Bank Transfer';
$purchaseNotes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    // 1. Supplier Details
    $supplierMode = trim($_POST['supplier_mode'] ?? 'existing');
    $supplierId = (!empty($_POST['supplier_id']) && $_POST['supplier_id'] !== 'new') ? (int)$_POST['supplier_id'] : null;
    $newSupCompany = trim($_POST['new_supplier_company'] ?? '');
    $newSupName = trim($_POST['new_supplier_name'] ?? '');
    $newSupPhone = trim($_POST['new_supplier_phone'] ?? '');
    $newSupEmail = trim($_POST['new_supplier_email'] ?? '');
    $newSupGstin = strtoupper(trim($_POST['new_supplier_gstin'] ?? ''));
    $newSupAddress = trim($_POST['new_supplier_address'] ?? '');
    $supplierGstin = strtoupper(trim($_POST['supplier_gstin'] ?? ''));

    // 2. Invoice Details
    $invoiceNo = trim($_POST['invoice_no'] ?? '');
    $purchaseDate = trim($_POST['purchase_date'] ?? date('Y-m-d'));

    // 3. Extra Expenses
    $transportCharges = max(0, (float)($_POST['transport_charges'] ?? 0));
    $loadingCharges = max(0, (float)($_POST['loading_charges'] ?? 0));
    $otherCharges = max(0, (float)($_POST['other_charges'] ?? 0));
    $additionalTax = max(0, (float)($_POST['additional_tax'] ?? 0));

    // 5. Payment Details
    $paidAmountInput = trim($_POST['paid_amount'] ?? '');
    $dueDate = !empty($_POST['due_date']) ? trim($_POST['due_date']) : null;
    $paymentMethod = trim($_POST['payment_method'] ?? 'Bank Transfer');
    $purchaseNotes = trim($_POST['purchase_notes'] ?? '');

    // 2 & 4. Products & Selling Prices
    $items = $_POST['items'] ?? [];
    $itemNames = $items['name'] ?? [];
    $itemSkus = $items['sku'] ?? [];
    $itemCategories = $items['category_id'] ?? [];
    $itemCustomCategories = $items['custom_category'] ?? [];
    $itemUnits = $items['unit'] ?? [];
    $itemQtys = $items['quantity'] ?? [];
    $itemWholesalePrices = $items['wholesale_price'] ?? [];
    $itemSellingPrices = $items['selling_price'] ?? [];

    // Validation - Supplier
    if ($supplierMode === 'new' || (!empty($newSupCompany) || !empty($newSupName))) {
        if (empty($newSupCompany) && empty($newSupName)) {
            $errors[] = 'Please provide Supplier / Business Name or Contact Person for the new supplier.';
        }
    } else {
        if (empty($supplierId) || $supplierId <= 0) {
            $errors[] = 'Please select a supplier from the list or add a new one.';
        }
    }

    if (empty($invoiceNo)) {
        $errors[] = 'Purchase Invoice Number is required.';
    }
    if (empty($purchaseDate)) {
        $errors[] = 'Purchase Date is required.';
    }

    if (empty($itemNames) || !is_array($itemNames)) {
        $errors[] = 'Please add at least one product to the purchase.';
    }

    $validProducts = [];
    $totalWholesaleSubtotal = 0.0;

    for ($i = 0; $i < count($itemNames); $i++) {
        $pName = trim($itemNames[$i] ?? '');
        $pSku = trim($itemSkus[$i] ?? '');
        $rawCat = trim($itemCategories[$i] ?? '');
        $customCat = trim($itemCustomCategories[$i] ?? '');
        $pUnit = trim($itemUnits[$i] ?? 'Piece');
        $pQty = (float)($itemQtys[$i] ?? 0);
        $pWholesale = (float)($itemWholesalePrices[$i] ?? 0);
        $pSelling = (float)($itemSellingPrices[$i] ?? 0);

        if (empty($pName) && $pQty <= 0 && $pWholesale <= 0) {
            continue;
        }

        $rowNum = $i + 1;
        if (empty($pName)) {
            $errors[] = "Product #{$rowNum}: Name is required.";
        }
        if (empty($pSku)) {
            $pSku = 'SKU-' . strtoupper(bin2hex(random_bytes(3)));
        }
        if ($pQty <= 0) {
            $errors[] = "Product #{$rowNum} (\"{$pName}\"): Quantity must be greater than zero.";
        }
        if ($pWholesale < 0) {
            $errors[] = "Product #{$rowNum} (\"{$pName}\"): Wholesale purchase price cannot be negative.";
        }
        if ($pSelling < 0) {
            $errors[] = "Product #{$rowNum} (\"{$pName}\"): Selling price cannot be negative.";
        }
        if (!in_array($pUnit, getSupportedUnits())) {
            $pUnit = 'Piece';
        }

        // Category resolution
        $pCatId = null;
        $targetCatName = null;
        if ($rawCat === '__NEW__' && !empty($customCat)) {
            $targetCatName = $customCat;
        } elseif (is_numeric($rawCat) && (int)$rawCat > 0) {
            $pCatId = (int)$rawCat;
        } elseif (!empty($rawCat) && $rawCat !== '__NEW__') {
            $targetCatName = $rawCat;
        }

        $sub = round($pQty * $pWholesale, 2);
        $totalWholesaleSubtotal += $sub;

        $validProducts[] = [
            'row_num' => $rowNum,
            'name' => $pName,
            'sku' => $pSku,
            'category_id' => $pCatId,
            'target_category_name' => $targetCatName,
            'unit' => $pUnit,
            'quantity' => $pQty,
            'wholesale_price' => $pWholesale,
            'subtotal' => $sub,
            'selling_price' => $pSelling
        ];
    }

    if (empty($validProducts)) {
        $errors[] = 'Please add at least one product with valid quantity and price.';
    }

    // Calculations: Extra Expenses & Total Purchase Cost
    $totalExtraExpenses = round($transportCharges + $loadingCharges + $otherCharges + $additionalTax, 2);
    $totalPurchaseCost = round($totalWholesaleSubtotal + $totalExtraExpenses, 2);

    // Payment Settlement
    $paidAmount = ($paidAmountInput === '') ? $totalPurchaseCost : max(0, (float)$paidAmountInput);
    if ($paidAmount > $totalPurchaseCost) {
        $paidAmount = $totalPurchaseCost;
    }
    $dueAmount = round($totalPurchaseCost - $paidAmount, 2);
    $paymentStatus = ($dueAmount <= 0) ? 'paid' : (($paidAmount > 0) ? 'partial' : 'unpaid');

    if ($dueAmount > 0 && empty($dueDate)) {
        $dueDate = date('Y-m-d', strtotime('+15 days'));
    }

    if (!in_array($paymentMethod, getSupportedPaymentMethods())) {
        $paymentMethod = 'Bank Transfer';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // 1. Resolve or Create Supplier (Prevent duplicates)
            $supplierName = 'Vendor';
            if ($supplierMode === 'new' || (!empty($newSupCompany) || !empty($newSupName))) {
                $supComp = $newSupCompany ?: $newSupName;
                $supRep = $newSupName ?: $newSupCompany;

                // Check for existing supplier by phone or company
                $stmtCheckSup = $pdo->prepare("SELECT id, name, company, gstin FROM suppliers WHERE business_id = ? AND (phone = ? OR company = ?) LIMIT 1 FOR UPDATE");
                $stmtCheckSup->execute([$businessId, $newSupPhone, $supComp]);
                $existingSup = $stmtCheckSup->fetch();

                if ($existingSup) {
                    $supplierId = (int)$existingSup['id'];
                    $supplierName = $existingSup['company'] ?: $existingSup['name'];
                    if (!empty($newSupGstin) && empty($existingSup['gstin'])) {
                        $pdo->prepare("UPDATE suppliers SET gstin = ? WHERE id = ?")->execute([$newSupGstin, $supplierId]);
                    }
                } else {
                    $stmtNewSup = $pdo->prepare("INSERT INTO suppliers (
                        business_id, name, company, gstin, phone, email, address, notes
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmtNewSup->execute([
                        $businessId,
                        $supRep,
                        $supComp,
                        $newSupGstin ?: null,
                        $newSupPhone,
                        $newSupEmail,
                        $newSupAddress,
                        'Added via Inward Purchase Form'
                    ]);
                    $supplierId = (int)$pdo->lastInsertId();
                    $supplierName = $supComp;
                }
            } elseif ($supplierId > 0) {
                if (!empty($supplierGstin)) {
                    $pdo->prepare("UPDATE suppliers SET gstin = ? WHERE id = ? AND business_id = ? AND (gstin IS NULL OR gstin = '')")
                        ->execute([$supplierGstin, $supplierId, $businessId]);
                }
                $stmtSupInfo = $pdo->prepare("SELECT name, company FROM suppliers WHERE id = ? AND business_id = ?");
                $stmtSupInfo->execute([$supplierId, $businessId]);
                $supData = $stmtSupInfo->fetch();
                if ($supData) {
                    $supplierName = $supData['company'] ?: $supData['name'];
                }
            }

            // 2. Save Purchase Record
            $extraTotalExceptTax = round($transportCharges + $loadingCharges + $otherCharges, 2);

            $stmtPurch = $pdo->prepare("INSERT INTO purchases (
                business_id, supplier_id, invoice_no, purchase_date, 
                subtotal, additional_cost, tax_amount, total_amount, 
                paid_amount, due_amount, due_date, payment_status, payment_method, notes
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stmtPurch->execute([
                $businessId,
                $supplierId,
                $invoiceNo,
                $purchaseDate,
                $totalWholesaleSubtotal,
                $extraTotalExceptTax,
                $additionalTax,
                $totalPurchaseCost,
                $paidAmount,
                $dueAmount,
                $dueDate,
                $paymentStatus,
                $paymentMethod,
                $purchaseNotes ?: "Purchase Bill #{$invoiceNo}"
            ]);
            $purchaseId = (int)$pdo->lastInsertId();

            // Prepare Statements for Inventory and Items
            $stmtFindProd = $pdo->prepare("SELECT id, name, sku, unit, purchase_price, selling_price, stock_quantity, min_stock, category_id 
                FROM products WHERE business_id = ? AND (sku = ? OR LOWER(name) = LOWER(?)) AND status = 'active' LIMIT 1 FOR UPDATE");

            $stmtInsertProd = $pdo->prepare("INSERT INTO products (
                business_id, category_id, supplier_id, name, sku, unit, 
                purchase_price, selling_price, stock_quantity, min_stock, notes, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 5.00, ?, 'active')");

            $stmtUpdateProd = $pdo->prepare("UPDATE products SET 
                stock_quantity = stock_quantity + ?,
                purchase_price = ?,
                selling_price = CASE WHEN ? > 0 THEN ? ELSE selling_price END,
                unit = COALESCE(NULLIF(?, ''), unit),
                category_id = COALESCE(?, category_id),
                supplier_id = COALESCE(?, supplier_id)
            WHERE id = ? AND business_id = ?");

            $stmtInsertItem = $pdo->prepare("INSERT INTO purchase_items (
                purchase_id, product_id, product_name, unit, quantity, unit_price, subtotal, allocated_cost, landed_cost, selling_price
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stmtStockMove = $pdo->prepare("INSERT INTO stock_movements (
                business_id, product_id, type, quantity, previous_stock, new_stock, reference_id, reference_type, notes, created_by
            ) VALUES (?, ?, 'PURCHASE', ?, ?, ?, ?, 'PURCHASE_BILL', ?, ?)");

            $createdCount = 0;
            $restockedCount = 0;

            // 3. Process Each Product & Update Stock
            foreach ($validProducts as $line) {
                // Proportional expense allocation to calculate actual cost per unit
                $weight = ($totalWholesaleSubtotal > 0) ? ($line['subtotal'] / $totalWholesaleSubtotal) : (1.0 / count($validProducts));
                $allocatedExtra = round($totalExtraExpenses * $weight, 2);
                $allocatedTotalLineCost = round($line['subtotal'] + $allocatedExtra, 2);
                $actualCostPerUnit = ($line['quantity'] > 0) ? round($allocatedTotalLineCost / $line['quantity'], 2) : $line['wholesale_price'];

                // Resolve category if custom or standard category name was provided
                $resolvedCatId = $line['category_id'];
                if (empty($resolvedCatId) && !empty($line['target_category_name'])) {
                    $stmtFindCat = $pdo->prepare("SELECT id FROM categories WHERE business_id = ? AND LOWER(name) = LOWER(?) LIMIT 1");
                    $stmtFindCat->execute([$businessId, $line['target_category_name']]);
                    $existingCat = $stmtFindCat->fetch();
                    if ($existingCat) {
                        $resolvedCatId = (int)$existingCat['id'];
                    } else {
                        $stmtInsCat = $pdo->prepare("INSERT INTO categories (business_id, name) VALUES (?, ?)");
                        $stmtInsCat->execute([$businessId, $line['target_category_name']]);
                        $resolvedCatId = (int)$pdo->lastInsertId();
                    }
                }

                // Deduplication check
                $stmtFindProd->execute([$businessId, $line['sku'], $line['name']]);
                $existing = $stmtFindProd->fetch();

                if ($existing) {
                    $restockedCount++;
                    $productId = (int)$existing['id'];
                    $prevStock = (float)$existing['stock_quantity'];
                    $newStock = $prevStock + $line['quantity'];

                    $finalSelling = ($line['selling_price'] > 0) ? $line['selling_price'] : (float)$existing['selling_price'];

                    $stmtUpdateProd->execute([
                        $line['quantity'],
                        $actualCostPerUnit,
                        $line['selling_price'], $line['selling_price'],
                        $line['unit'],
                        $resolvedCatId,
                        $supplierId,
                        $productId,
                        $businessId
                    ]);
                } else {
                    $createdCount++;
                    $prevStock = 0.0;
                    $newStock = $line['quantity'];
                    $finalSelling = $line['selling_price'];

                    $stmtInsertProd->execute([
                        $businessId,
                        $resolvedCatId,
                        $supplierId,
                        $line['name'],
                        $line['sku'],
                        $line['unit'],
                        $actualCostPerUnit,
                        $finalSelling,
                        $line['quantity'],
                        "Purchased via Invoice #{$invoiceNo}"
                    ]);
                    $productId = (int)$pdo->lastInsertId();
                }

                // Insert purchase item record
                $stmtInsertItem->execute([
                    $purchaseId,
                    $productId,
                    $line['name'],
                    $line['unit'],
                    $line['quantity'],
                    $line['wholesale_price'],
                    $line['subtotal'],
                    $allocatedExtra,
                    $actualCostPerUnit,
                    $finalSelling
                ]);

                // Record stock movement
                $stmtStockMove->execute([
                    $businessId,
                    $productId,
                    $line['quantity'],
                    $prevStock,
                    $newStock,
                    $purchaseId,
                    "Inward stock via Invoice #{$invoiceNo}",
                    $currentUser['name']
                ]);
            }

            // 4. Record Supplier Payment if amount paid > 0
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
                    $invoiceNo,
                    "Payment on Invoice #{$invoiceNo}"
                ]);
            }

            $pdo->commit();

            setFlash('success', "Purchase Invoice #{$invoiceNo} saved successfully! Inventory has been updated.");
            redirect('purchase_view.php?id=' . $purchaseId);

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Failed to save purchase: ' . $e->getMessage();
        }
    }
}

// Pass data for JS
$suppliersJson = json_encode($suppliers);
$existingProductsJson = json_encode($existingProducts);
$categoriesJson = json_encode($categories);
$standardCategoriesJson = json_encode($standardCategories);
$supportedUnits = getSupportedUnits();

$initialRows = [];
if (!empty($itemNames) && is_array($itemNames)) {
    for ($i = 0; $i < count($itemNames); $i++) {
        if (!empty($itemNames[$i]) || !empty($itemSkus[$i]) || !empty($itemQtys[$i])) {
            $initialRows[] = [
                'name' => $itemNames[$i] ?? '',
                'sku' => $itemSkus[$i] ?? '',
                'category_id' => $itemCategories[$i] ?? '',
                'custom_category' => $itemCustomCategories[$i] ?? '',
                'unit' => $itemUnits[$i] ?? 'Piece',
                'quantity' => $itemQtys[$i] ?? '10',
                'wholesale_price' => $itemWholesalePrices[$i] ?? '0.00',
                'selling_price' => $itemSellingPrices[$i] ?? ''
            ];
        }
    }
}
$initialRowsJson = json_encode($initialRows);

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 960px; margin: 0 auto; padding-bottom: 3rem;">
  
  <!-- Header -->
  <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem; margin-bottom: 1.5rem;">
    <div>
      <h2 style="font-size: 1.35rem; font-weight: 700;">Purchase & Inward Stock</h2>
      <p style="font-size: 0.8125rem; color: var(--text-muted);">
        Enter purchase bill details, set retail selling prices, and update your shop inventory.
      </p>
    </div>
    <div style="display: flex; gap: 0.5rem;">
      <a href="<?= baseUrl('products.php') ?>" class="btn btn-secondary btn-sm">&larr; Products</a>
      <a href="<?= baseUrl('purchases.php') ?>" class="btn btn-secondary btn-sm">Purchases</a>
    </div>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger" style="margin-bottom: 1.5rem;">
      <ul style="padding-left: 1.25rem; margin: 0;">
        <?php foreach ($errors as $err): ?>
          <li><?= htmlspecialchars($err) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="POST" action="<?= baseUrl('product_add.php') ?>" id="shopPurchaseForm">
    <?= csrfField() ?>
    <input type="hidden" name="supplier_mode" id="supplierMode" value="<?= htmlspecialchars($supplierMode) ?>">

    <!-- ========================================================================= -->
    <!-- 1. SUPPLIER DETAILS                                                      -->
    <!-- ========================================================================= -->
    <div class="card" style="margin-bottom: 1.5rem;">
      <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div class="card-title">
          <strong>1. Supplier Details</strong>
        </div>
        <div style="display: flex; gap: 0.25rem;">
          <button type="button" class="btn btn-sm <?= ($supplierMode === 'existing') ? 'btn-primary' : 'btn-secondary' ?>" id="btnExistingSupplier">
            Select Existing Supplier
          </button>
          <button type="button" class="btn btn-sm <?= ($supplierMode === 'new') ? 'btn-primary' : 'btn-secondary' ?>" id="btnNewSupplier">
            + Add New Supplier
          </button>
        </div>
      </div>
      <div class="card-body">

        <!-- Existing Supplier Selection -->
        <div id="boxExistingSupplier" style="<?= ($supplierMode === 'new') ? 'display: none;' : '' ?>">
          <div class="form-group" style="margin-bottom: 0.75rem;">
            <label class="form-label" for="supplier_id">Select Supplier <span class="required">*</span></label>
            <select id="supplier_id" name="supplier_id" class="form-control">
              <option value="">-- Choose Supplier --</option>
              <?php foreach ($suppliers as $s): ?>
                <option value="<?= $s['id'] ?>" <?= ($supplierId == $s['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($s['company'] ?: $s['name']) ?> 
                  <?= (!empty($s['phone'])) ? ' (' . htmlspecialchars($s['phone']) . ')' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Retrieved Supplier Details Display -->
          <div id="supplierPreview" style="display: none; background: #f8fafc; border: 1px solid var(--border-color); border-radius: 8px; padding: 0.875rem; font-size: 0.875rem;">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.75rem;">
              <div><strong>Supplier Name:</strong> <span id="dispSupCompany">-</span></div>
              <div><strong>Contact Person:</strong> <span id="dispSupName">-</span></div>
              <div><strong>Mobile:</strong> <span id="dispSupPhone">-</span></div>
              <div><strong>Email:</strong> <span id="dispSupEmail">-</span></div>
              <div>
                <strong>GSTIN:</strong> 
                <input type="text" id="supplier_gstin" name="supplier_gstin" class="form-control form-control-sm" placeholder="Optional" style="display: inline-block; width: 160px; font-family: monospace; text-transform: uppercase;">
              </div>
              <div style="grid-column: 1 / -1;"><strong>Address:</strong> <span id="dispSupAddress">-</span></div>
            </div>
          </div>
        </div>

        <!-- Add New Supplier Form -->
        <div id="boxNewSupplier" style="<?= ($supplierMode === 'new') ? '' : 'display: none;' ?>; background: #f8fafc; border: 1px dashed var(--border-color); border-radius: 8px; padding: 1rem;">
          <div style="font-weight: 700; margin-bottom: 0.75rem; color: var(--primary);">New Supplier Information</div>
          <div class="grid-form">
            <div class="form-group">
              <label class="form-label" for="new_supplier_company">Supplier / Business Name <span class="required">*</span></label>
              <input type="text" id="new_supplier_company" name="new_supplier_company" class="form-control" placeholder="e.g. Ramesh Trading Co" value="<?= htmlspecialchars($newSupCompany) ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="new_supplier_name">Contact Person</label>
              <input type="text" id="new_supplier_name" name="new_supplier_name" class="form-control" placeholder="e.g. Ramesh Kumar" value="<?= htmlspecialchars($newSupName) ?>">
            </div>
          </div>
          <div class="grid-form">
            <div class="form-group">
              <label class="form-label" for="new_supplier_phone">Mobile Number</label>
              <input type="tel" id="new_supplier_phone" name="new_supplier_phone" class="form-control" placeholder="+91 98000 00000" value="<?= htmlspecialchars($newSupPhone) ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="new_supplier_email">Email</label>
              <input type="email" id="new_supplier_email" name="new_supplier_email" class="form-control" placeholder="supplier@email.com" value="<?= htmlspecialchars($newSupEmail) ?>">
            </div>
            <div class="form-group">
              <label class="form-label" for="new_supplier_gstin">GSTIN (Optional)</label>
              <input type="text" id="new_supplier_gstin" name="new_supplier_gstin" class="form-control" placeholder="15-digit GSTIN" value="<?= htmlspecialchars($newSupGstin) ?>" style="text-transform: uppercase;">
            </div>
          </div>
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="new_supplier_address">Business Address</label>
            <input type="text" id="new_supplier_address" name="new_supplier_address" class="form-control" placeholder="Shop / Warehouse address" value="<?= htmlspecialchars($newSupAddress) ?>">
          </div>
        </div>

      </div>
    </div>

    <!-- ========================================================================= -->
    <!-- 2. PRODUCT PURCHASE & PRICING DETAILS                                     -->
    <!-- ========================================================================= -->
    <div class="card" style="margin-bottom: 1.5rem;">
      <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div class="card-title">
          <strong>2. Product Purchase &amp; Pricing Details</strong>
        </div>
        <div style="font-size: 0.8125rem; color: var(--text-muted);">
          Products in this purchase: <strong id="productCount">0</strong>
        </div>
      </div>
      <div class="card-body">

        <!-- Invoice # and Date -->
        <div class="grid-form" style="margin-bottom: 1.25rem;">
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="invoice_no">Purchase Invoice Number <span class="required">*</span></label>
            <input type="text" id="invoice_no" name="invoice_no" class="form-control" placeholder="e.g. INV-1002" value="<?= htmlspecialchars($invoiceNo) ?>" required>
          </div>
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" for="purchase_date">Purchase Date <span class="required">*</span></label>
            <input type="date" id="purchase_date" name="purchase_date" class="form-control" value="<?= htmlspecialchars($purchaseDate) ?>" required>
          </div>
        </div>

        <!-- Products List Container -->
        <div id="productList">
          <!-- Dynamic product rows inserted here -->
        </div>

        <div style="margin-top: 0.75rem; margin-bottom: 1.5rem;">
          <button type="button" class="btn btn-secondary btn-sm" id="btnAddProduct">
            + Add Another Product
          </button>
        </div>

        <!-- Extra Expenses (Integrated) -->
        <div style="border-top: 1px solid var(--border-color); padding-top: 1.25rem; margin-top: 0.5rem;">
          <div style="font-weight: 700; font-size: 0.95rem; margin-bottom: 0.75rem; color: var(--text-main);">
            Extra Expenses (Optional)
          </div>
          <div class="grid-form">
            <div class="form-group">
              <label class="form-label" for="transport_charges">Transport Charges</label>
              <div class="input-group">
                <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
                <input type="number" step="any" min="0" id="transport_charges" name="transport_charges" class="form-control expense-input" placeholder="0.00" value="<?= htmlspecialchars($transportCharges) ?>">
              </div>
            </div>

            <div class="form-group">
              <label class="form-label" for="loading_charges">Loading / Unloading Charges</label>
              <div class="input-group">
                <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
                <input type="number" step="any" min="0" id="loading_charges" name="loading_charges" class="form-control expense-input" placeholder="0.00" value="<?= htmlspecialchars($loadingCharges) ?>">
              </div>
            </div>

            <div class="form-group">
              <label class="form-label" for="other_charges">Other Expenses</label>
              <div class="input-group">
                <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
                <input type="number" step="any" min="0" id="other_charges" name="other_charges" class="form-control expense-input" placeholder="0.00" value="<?= htmlspecialchars($otherCharges) ?>">
              </div>
            </div>

            <div class="form-group">
              <label class="form-label" for="additional_tax">Additional Tax (Optional)</label>
              <div class="input-group">
                <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
                <input type="number" step="any" min="0" id="additional_tax" name="additional_tax" class="form-control expense-input" placeholder="0.00" value="<?= htmlspecialchars($additionalTax) ?>">
              </div>
            </div>
          </div>
        </div>

        <!-- Unified Purchase & Profit Summary -->
        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: 8px; padding: 1rem; margin-top: 0.75rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem; text-align: center;">
          <div>
            <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">Product Subtotal</div>
            <div style="font-size: 1.1rem; font-weight: 700;" id="dispProductSubtotal"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?> 0.00</div>
          </div>
          <div>
            <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">Extra Expenses</div>
            <div style="font-size: 1.1rem; font-weight: 700; color: #475569;" id="dispTotalExpenses"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?> 0.00</div>
          </div>
          <div>
            <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">Total Purchase Cost</div>
            <div style="font-size: 1.15rem; font-weight: 800; color: var(--primary);" id="dispTotalPurchaseCost"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?> 0.00</div>
          </div>
          <div>
            <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">Total Expected Revenue</div>
            <div style="font-size: 1.1rem; font-weight: 700;" id="dispTotalRevenue"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?> 0.00</div>
          </div>
          <div>
            <div style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">Total Expected Profit</div>
            <div style="font-size: 1.2rem; font-weight: 800; color: var(--success);" id="dispTotalProfit"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?> 0.00</div>
          </div>
        </div>

      </div>
    </div>

    <!-- ========================================================================= -->
    <!-- 3. SUPPLIER PAYMENT                                                      -->
    <!-- ========================================================================= -->
    <div class="card" style="margin-bottom: 1.5rem;">
      <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <div class="card-title">
          <strong>3. Supplier Payment</strong>
        </div>
        <span id="badgePaymentStatus" class="badge badge-success">Paid in Full</span>
      </div>
      <div class="card-body">
        <div class="grid-form">
          <div class="form-group">
            <label class="form-label">Total Purchase Amount</label>
            <div class="input-group">
              <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
              <input type="text" id="dispFinalTotal" class="form-control" readonly style="background: #f1f5f9; font-weight: 700;" value="0.00">
            </div>
          </div>

          <div class="form-group">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.25rem;">
              <label class="form-label" for="paid_amount" style="margin-bottom: 0;">Amount Paid Now <span class="required">*</span></label>
              <div style="display: flex; gap: 0.25rem;">
                <button type="button" class="btn btn-secondary btn-sm" id="btnFullPayment" style="padding: 0.15rem 0.45rem; font-size: 0.7rem;">Full Paid</button>
                <button type="button" class="btn btn-secondary btn-sm" id="btnHalfPayment" style="padding: 0.15rem 0.45rem; font-size: 0.7rem;">50% Paid</button>
                <button type="button" class="btn btn-secondary btn-sm" id="btnZeroPayment" style="padding: 0.15rem 0.45rem; font-size: 0.7rem;">Unpaid (Credit)</button>
              </div>
            </div>
            <div class="input-group">
              <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
              <input type="number" step="0.01" min="0" id="paid_amount" name="paid_amount" class="form-control" placeholder="0.00" value="<?= htmlspecialchars($paidAmount) ?>">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Remaining Supplier Due</label>
            <div class="input-group">
              <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
              <input type="text" id="dispRemainingDue" class="form-control" readonly style="background: #f1f5f9; font-weight: 700; color: var(--danger);" value="0.00">
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="due_date">Payment Due Date</label>
            <input type="date" id="due_date" name="due_date" class="form-control" value="<?= htmlspecialchars($dueDate) ?>">
          </div>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="payment_method">Payment Mode</label>
            <select id="payment_method" name="payment_method" class="form-control">
              <?php foreach (getSupportedPaymentMethods() as $m): ?>
                <option value="<?= $m ?>" <?= ($paymentMethod === $m) ? 'selected' : '' ?>><?= $m ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="purchase_notes">Transaction Reference / Notes</label>
            <input type="text" id="purchase_notes" name="purchase_notes" class="form-control" placeholder="e.g. UPI Ref, Cheque #, or remarks..." value="<?= htmlspecialchars($purchaseNotes) ?>">
          </div>
        </div>

      </div>
    </div>

    <!-- Submit Button -->
    <div style="display: flex; gap: 1rem; justify-content: flex-end; align-items: center; margin-top: 1.5rem;">
      <a href="<?= baseUrl('products.php') ?>" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary" style="padding: 0.75rem 2rem; font-weight: 700; font-size: 1rem;">
        Save Purchase & Update Stock
      </button>
    </div>
  </form>
</div>

<!-- Autocomplete datalist for existing products -->
<datalist id="productsDatalist">
  <?php foreach ($existingProducts as $p): ?>
    <option value="<?= htmlspecialchars($p['name']) ?>"><?= htmlspecialchars($p['sku']) ?> &bull; Stock: <?= $p['stock_quantity'] ?> <?= $p['unit'] ?></option>
  <?php endforeach; ?>
</datalist>

<script>
document.addEventListener('DOMContentLoaded', function() {
  const currencySymbol = <?= json_encode($currentBusiness['currency_symbol'] ?? '₹') ?>;
  const suppliers = <?= $suppliersJson ?> || [];
  const existingProducts = <?= $existingProductsJson ?> || [];
  const categories = <?= $categoriesJson ?> || [];
  const standardCategories = <?= $standardCategoriesJson ?> || [];
  const initialRows = <?= $initialRowsJson ?> || [];
  const units = <?= json_encode($supportedUnits) ?>;

  // 1. Supplier Switcher
  const btnExistingSupplier = document.getElementById('btnExistingSupplier');
  const btnNewSupplier = document.getElementById('btnNewSupplier');
  const supplierModeInput = document.getElementById('supplierMode');
  const boxExisting = document.getElementById('boxExistingSupplier');
  const boxNew = document.getElementById('boxNewSupplier');
  const supplierSelect = document.getElementById('supplier_id');
  const supplierPreview = document.getElementById('supplierPreview');

  btnExistingSupplier.addEventListener('click', function() {
    supplierModeInput.value = 'existing';
    btnExistingSupplier.className = 'btn btn-sm btn-primary';
    btnNewSupplier.className = 'btn btn-sm btn-secondary';
    boxExisting.style.display = 'block';
    boxNew.style.display = 'none';
  });

  btnNewSupplier.addEventListener('click', function() {
    supplierModeInput.value = 'new';
    btnNewSupplier.className = 'btn btn-sm btn-primary';
    btnExistingSupplier.className = 'btn btn-sm btn-secondary';
    boxNew.style.display = 'block';
    boxExisting.style.display = 'none';
  });

  supplierSelect.addEventListener('change', function() {
    const sId = parseInt(this.value, 10);
    if (!sId) {
      supplierPreview.style.display = 'none';
      return;
    }
    const sup = suppliers.find(s => parseInt(s.id, 10) === sId);
    if (sup) {
      supplierPreview.style.display = 'block';
      document.getElementById('dispSupCompany').textContent = sup.company || sup.name || '-';
      document.getElementById('dispSupName').textContent = sup.name || '-';
      document.getElementById('dispSupPhone').textContent = sup.phone || '-';
      document.getElementById('dispSupEmail').textContent = sup.email || '-';
      document.getElementById('dispSupAddress').textContent = sup.address || '-';
      document.getElementById('supplier_gstin').value = sup.gstin || '';
    } else {
      supplierPreview.style.display = 'none';
    }
  });

  if (supplierSelect.value) {
    supplierSelect.dispatchEvent(new Event('change'));
  }

  // 2. Product Row Management
  const productList = document.getElementById('productList');
  const btnAddProduct = document.getElementById('btnAddProduct');
  const productCountDisplay = document.getElementById('productCount');

  // Expense & Summary Displays
  const expenseInputs = document.querySelectorAll('.expense-input');
  const dispProductSubtotal = document.getElementById('dispProductSubtotal');
  const dispTotalExpenses = document.getElementById('dispTotalExpenses');
  const dispTotalPurchaseCost = document.getElementById('dispTotalPurchaseCost');
  const dispTotalRevenue = document.getElementById('dispTotalRevenue');
  const dispTotalProfit = document.getElementById('dispTotalProfit');

  // Payment Inputs
  const dispFinalTotal = document.getElementById('dispFinalTotal');
  const paidAmountInput = document.getElementById('paid_amount');
  const dispRemainingDue = document.getElementById('dispRemainingDue');
  const badgePaymentStatus = document.getElementById('badgePaymentStatus');
  const btnFull = document.getElementById('btnFullPayment');
  const btnHalf = document.getElementById('btnHalfPayment');
  const btnZero = document.getElementById('btnZeroPayment');

  let rowCounter = 0;
  let paidEditedManually = false;

  function generateSku() {
    return 'SKU-' + Math.random().toString(16).substring(2, 8).toUpperCase();
  }

  function addProductRow(data = {}) {
    rowCounter++;
    const rowId = 'prodRow_' + rowCounter;

    const row = document.createElement('div');
    row.className = 'product-row-item';
    row.id = rowId;
    row.style.background = '#ffffff';
    row.style.border = '1px solid var(--border-color)';
    row.style.borderRadius = '8px';
    row.style.padding = '1rem';
    row.style.marginBottom = '0.85rem';

    // Unit options HTML
    let unitOptionsHtml = '';
    units.forEach(u => {
      const sel = (data.unit === u || (!data.unit && u === 'Piece')) ? 'selected' : '';
      unitOptionsHtml += `<option value="${u}" ${sel}>${u}</option>`;
    });

    // Category options HTML
    let catOptionsHtml = '<option value="">-- Category --</option>';

    if (categories && categories.length > 0) {
      catOptionsHtml += '<optgroup label="Store Categories">';
      categories.forEach(c => {
        const isSel = (data.category_id && String(data.category_id) === String(c.id)) ||
                      (data.category_name && data.category_name.toLowerCase() === c.name.toLowerCase());
        catOptionsHtml += `<option value="${c.id}" ${isSel ? 'selected' : ''}>${escapeHtml(c.name)}</option>`;
      });
      catOptionsHtml += '</optgroup>';
    }

    const existingCatNamesLower = (categories || []).map(c => (c.name || '').trim().toLowerCase());
    const remainingStandard = standardCategories.filter(s => !existingCatNamesLower.includes(s.toLowerCase()));

    if (remainingStandard.length > 0) {
      catOptionsHtml += '<optgroup label="Popular Retail Categories">';
      remainingStandard.forEach(s => {
        const isSel = (data.category_id && String(data.category_id) === s) ||
                      (data.category_name && data.category_name.toLowerCase() === s.toLowerCase());
        catOptionsHtml += `<option value="${escapeHtml(s)}" ${isSel ? 'selected' : ''}>${escapeHtml(s)}</option>`;
      });
      catOptionsHtml += '</optgroup>';
    }

    const isCustomCat = (data.category_id === '__NEW__' || (data.custom_category && data.custom_category.length > 0));
    catOptionsHtml += `<option value="__NEW__" ${isCustomCat ? 'selected' : ''}>+ Type Custom Category...</option>`;

    const initSku = data.sku || generateSku();
    const initName = data.name || '';
    const initUnit = data.unit || 'Piece';
    const initQty = data.quantity || '10';
    const initWholesale = data.wholesale_price || '0.00';
    const initSelling = (data.selling_price !== undefined && data.selling_price !== null) ? data.selling_price : '';

    row.innerHTML = `
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.65rem;">
        <div style="font-weight: 700; font-size: 0.875rem;">
          Product #<span class="row-num">1</span>
          <span class="badge badge-info match-badge" style="display: none; margin-left: 0.5rem;">Existing Product</span>
        </div>
        <button type="button" class="btn btn-danger btn-sm btn-remove-product" style="padding: 0.15rem 0.5rem; font-size: 0.75rem;">
          &times; Remove
        </button>
      </div>

      <div class="grid-form" style="margin-bottom: 0.5rem;">
        <div class="form-group" style="grid-column: span 2;">
          <label class="form-label">Product Name <span class="required">*</span></label>
          <input type="text" name="items[name][]" class="form-control item-name" placeholder="Type product name..." value="${escapeHtml(initName)}" list="productsDatalist" required autocomplete="off">
        </div>

        <div class="form-group">
          <label class="form-label">SKU <span class="required">*</span></label>
          <input type="text" name="items[sku][]" class="form-control item-sku" value="${escapeHtml(initSku)}" required>
        </div>

        <div class="form-group">
          <label class="form-label">Category</label>
          <select name="items[category_id][]" class="form-control item-category">
            ${catOptionsHtml}
          </select>
          <input type="text" name="items[custom_category][]" class="form-control item-custom-category" placeholder="Type new category..." style="margin-top: 0.35rem; ${isCustomCat ? '' : 'display: none;'}" value="${escapeHtml(data.custom_category || '')}">
        </div>

        <div class="form-group">
          <label class="form-label">Unit <span class="required">*</span></label>
          <select name="items[unit][]" class="form-control item-unit" required>
            ${unitOptionsHtml}
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Quantity <span class="required">*</span></label>
          <input type="number" step="any" min="0.01" name="items[quantity][]" class="form-control item-qty" placeholder="0" value="${escapeHtml(initQty)}" required>
        </div>

        <div class="form-group">
          <label class="form-label">Wholesale Price / Unit <span class="required">*</span></label>
          <div class="input-group">
            <span class="input-addon">${currencySymbol}</span>
            <input type="number" step="any" min="0" name="items[wholesale_price][]" class="form-control item-wholesale" placeholder="0.00" value="${escapeHtml(initWholesale)}" required>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Purchase Subtotal</label>
          <div class="input-group">
            <span class="input-addon">${currencySymbol}</span>
            <input type="text" class="form-control item-subtotal" readonly style="background: #f1f5f9; font-weight: 600;" value="0.00">
          </div>
        </div>
      </div>

      <!-- Integrated Retail Selling Price & Profit Box -->
      <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: 6px; padding: 0.75rem; margin-top: 0.5rem;">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0.85rem; align-items: center;">
          <div class="form-group" style="margin-bottom: 0;">
            <label class="form-label" style="font-size: 0.8125rem; font-weight: 700;">
              Your Selling Price per <span class="item-selling-unit-label">${escapeHtml(initUnit)}</span> <span class="required">*</span>
            </label>
            <div class="input-group">
              <span class="input-addon">${currencySymbol}</span>
              <input type="number" step="any" min="0" name="items[selling_price][]" class="form-control item-selling-price" placeholder="e.g. 70.00" value="${escapeHtml(initSelling)}" style="font-size: 0.95rem; font-weight: 700;">
            </div>
          </div>

          <div>
            <div style="font-size: 0.75rem; color: var(--text-muted); margin-bottom: 0.15rem;">
              Actual Cost / Unit (incl. expenses): <strong class="item-actual-cost">${currencySymbol} 0.00</strong>
            </div>
            <div class="item-profit-display" style="font-size: 0.85rem; color: var(--text-muted); font-style: italic;">
              Enter selling price to see expected profit.
            </div>
          </div>
        </div>
      </div>
    `;

    // Remove row button
    row.querySelector('.btn-remove-product').addEventListener('click', function() {
      const allRows = productList.querySelectorAll('.product-row-item');
      if (allRows.length <= 1) {
        alert('You must have at least one product in this purchase.');
        return;
      }
      row.remove();
      updateRowNumbers();
      calculateAll();
    });

    // Elements
    const nameInput = row.querySelector('.item-name');
    const skuInput = row.querySelector('.item-sku');
    const catSelect = row.querySelector('.item-category');
    const customCatInput = row.querySelector('.item-custom-category');
    const unitSelect = row.querySelector('.item-unit');
    const wholesaleInput = row.querySelector('.item-wholesale');
    const sellingInput = row.querySelector('.item-selling-price');
    const matchBadge = row.querySelector('.match-badge');

    // Category custom input toggle
    catSelect.addEventListener('change', function() {
      if (this.value === '__NEW__') {
        customCatInput.style.display = 'block';
        customCatInput.focus();
      } else {
        customCatInput.style.display = 'none';
        customCatInput.value = '';
      }
    });

    function checkMatch() {
      const typedName = (nameInput.value || '').trim().toLowerCase();
      const typedSku = (skuInput.value || '').trim().toUpperCase();

      if (!typedName && !typedSku) {
        matchBadge.style.display = 'none';
        return;
      }

      const match = existingProducts.find(p => {
        return (typedSku && p.sku.toUpperCase() === typedSku) || (typedName && p.name.toLowerCase() === typedName);
      });

      if (match) {
        matchBadge.style.display = 'inline-block';
        matchBadge.textContent = 'Existing: ' + match.stock_quantity + ' ' + match.unit + ' in stock';
        if (catSelect && match.category_id && !catSelect.value) {
          catSelect.value = match.category_id;
          if (customCatInput) customCatInput.style.display = 'none';
        }
        if (unitSelect && match.unit) {
          unitSelect.value = match.unit;
        }
        if (document.activeElement !== wholesaleInput && (!wholesaleInput.value || parseFloat(wholesaleInput.value) === 0) && parseFloat(match.purchase_price) > 0) {
          wholesaleInput.value = parseFloat(match.purchase_price).toFixed(2);
        }
        if (document.activeElement !== sellingInput && !sellingInput.value && parseFloat(match.selling_price) > 0) {
          sellingInput.value = parseFloat(match.selling_price).toFixed(2);
        }
      } else {
        matchBadge.style.display = 'none';
      }
    }

    nameInput.addEventListener('input', function() {
      checkMatch();
      calculateAll();
    });
    skuInput.addEventListener('input', function() {
      checkMatch();
      calculateAll();
    });

    unitSelect.addEventListener('change', calculateAll);
    row.querySelector('.item-qty').addEventListener('input', calculateAll);
    wholesaleInput.addEventListener('input', calculateAll);
    sellingInput.addEventListener('input', calculateAll);

    productList.appendChild(row);
    updateRowNumbers();
    checkMatch();
    calculateAll();
  }

  function updateRowNumbers() {
    const rows = productList.querySelectorAll('.product-row-item');
    productCountDisplay.textContent = rows.length;
    rows.forEach((r, idx) => {
      r.querySelector('.row-num').textContent = idx + 1;
      const removeBtn = r.querySelector('.btn-remove-product');
      removeBtn.style.visibility = (rows.length === 1) ? 'hidden' : 'visible';
    });
  }

  btnAddProduct.addEventListener('click', function() {
    addProductRow();
  });

  // Cost Distribution & Profit Engine (never overwrites user inputs)
  function calculateAll() {
    const rows = productList.querySelectorAll('.product-row-item');

    let transport = Math.max(0, parseFloat(document.getElementById('transport_charges').value) || 0);
    let loading = Math.max(0, parseFloat(document.getElementById('loading_charges').value) || 0);
    let other = Math.max(0, parseFloat(document.getElementById('other_charges').value) || 0);
    let tax = Math.max(0, parseFloat(document.getElementById('additional_tax').value) || 0);
    let totalExpenses = transport + loading + other + tax;

    let subtotalSum = 0;
    const itemsData = [];

    rows.forEach((row) => {
      const unit = row.querySelector('.item-unit').value || 'Piece';
      const qty = Math.max(0, parseFloat(row.querySelector('.item-qty').value) || 0);
      const wholesale = Math.max(0, parseFloat(row.querySelector('.item-wholesale').value) || 0);
      const subtotal = qty * wholesale;

      row.querySelector('.item-subtotal').value = subtotal.toFixed(2);
      subtotalSum += subtotal;

      itemsData.push({
        row: row,
        unit: unit,
        qty: qty,
        wholesale: wholesale,
        subtotal: subtotal
      });
    });

    const totalCost = subtotalSum + totalExpenses;

    // Update Expense & Purchase Cost Summary
    dispProductSubtotal.textContent = currencySymbol + ' ' + subtotalSum.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    dispTotalExpenses.textContent = currencySymbol + ' ' + totalExpenses.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    dispTotalPurchaseCost.textContent = currencySymbol + ' ' + totalCost.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // Update Per-Product Cost, Profit & Overall Revenue/Profit
    let grandTotalRevenue = 0;
    let grandTotalProfit = 0;

    itemsData.forEach((item) => {
      const weight = (subtotalSum > 0) ? (item.subtotal / subtotalSum) : (1.0 / (itemsData.length || 1));
      const allocatedExtra = totalExpenses * weight;
      const totalLineCost = item.subtotal + allocatedExtra;
      const actualCostPerUnit = (item.qty > 0) ? (totalLineCost / item.qty) : item.wholesale;

      item.row.querySelector('.item-selling-unit-label').textContent = item.unit;
      item.row.querySelector('.item-actual-cost').textContent = currencySymbol + ' ' + actualCostPerUnit.toFixed(2);

      const sellingInput = item.row.querySelector('.item-selling-price');
      const profitDisplay = item.row.querySelector('.item-profit-display');
      const rawVal = sellingInput.value.trim();
      const userSellingPrice = (rawVal !== '' && !isNaN(parseFloat(rawVal))) ? parseFloat(rawVal) : null;

      if (userSellingPrice !== null) {
        const profitPerUnit = userSellingPrice - actualCostPerUnit;
        const totalProfit = profitPerUnit * item.qty;
        grandTotalRevenue += (userSellingPrice * item.qty);
        grandTotalProfit += totalProfit;

        if (profitPerUnit > 0.001) {
          profitDisplay.style.fontStyle = 'normal';
          profitDisplay.innerHTML = `
            <span style="font-weight: 700; color: var(--success);">
              Profit: +${currencySymbol} ${profitPerUnit.toFixed(2)} / ${escapeHtml(item.unit)}
            </span>
            <span style="color: var(--success); margin-left: 0.4rem;">
              (Total: <strong>+${currencySymbol} ${totalProfit.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</strong>)
            </span>
          `;
        } else if (profitPerUnit < -0.001) {
          profitDisplay.style.fontStyle = 'normal';
          profitDisplay.innerHTML = `
            <span style="font-weight: 700; color: var(--danger);">
              Loss: -${currencySymbol} ${Math.abs(profitPerUnit).toFixed(2)} / ${escapeHtml(item.unit)}
            </span>
            <span style="color: var(--danger); margin-left: 0.4rem;">
              (Total: <strong>-${currencySymbol} ${Math.abs(totalProfit).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</strong>)
            </span>
          `;
        } else {
          profitDisplay.style.fontStyle = 'normal';
          profitDisplay.innerHTML = `<span style="font-weight: 700; color: var(--text-muted);">Break-Even (${currencySymbol}0.00 Profit)</span>`;
        }
      } else {
        profitDisplay.style.fontStyle = 'italic';
        profitDisplay.innerHTML = `<span style="color: var(--text-muted);">Enter selling price to see expected profit.</span>`;
      }
    });

    dispTotalRevenue.textContent = currencySymbol + ' ' + grandTotalRevenue.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    if (grandTotalProfit >= 0) {
      dispTotalProfit.style.color = 'var(--success)';
      dispTotalProfit.textContent = '+' + currencySymbol + ' ' + grandTotalProfit.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    } else {
      dispTotalProfit.style.color = 'var(--danger)';
      dispTotalProfit.textContent = '-' + currencySymbol + ' ' + Math.abs(grandTotalProfit).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Update Payment Due
    updatePaymentSection(totalCost);
  }

  // 5. Payment Due Calculation
  function updatePaymentSection(totalCost) {
    dispFinalTotal.value = totalCost.toFixed(2);

    if (!paidEditedManually && totalCost > 0) {
      paidAmountInput.value = totalCost.toFixed(2);
    }

    let paid = parseFloat(paidAmountInput.value);
    if (isNaN(paid)) paid = totalCost;
    if (paid > totalCost) paid = totalCost;

    const due = Math.max(0, totalCost - paid);
    dispRemainingDue.value = due.toFixed(2);

    if (due <= 0.001) {
      badgePaymentStatus.className = 'badge badge-success';
      badgePaymentStatus.textContent = 'Paid in Full';
      dispRemainingDue.style.color = 'var(--success)';
    } else if (paid > 0) {
      badgePaymentStatus.className = 'badge badge-warning';
      badgePaymentStatus.textContent = 'Partially Paid';
      dispRemainingDue.style.color = 'var(--warning-text)';
    } else {
      badgePaymentStatus.className = 'badge badge-danger';
      badgePaymentStatus.textContent = 'Unpaid (Credit)';
      dispRemainingDue.style.color = 'var(--danger)';
    }
  }

  paidAmountInput.addEventListener('input', function() {
    paidEditedManually = true;
    calculateAll();
  });

  expenseInputs.forEach(inp => {
    inp.addEventListener('input', calculateAll);
  });

  btnFull.addEventListener('click', function() {
    paidEditedManually = true;
    const total = parseFloat(dispFinalTotal.value) || 0;
    paidAmountInput.value = total.toFixed(2);
    calculateAll();
  });

  btnHalf.addEventListener('click', function() {
    paidEditedManually = true;
    const total = parseFloat(dispFinalTotal.value) || 0;
    paidAmountInput.value = (total * 0.5).toFixed(2);
    calculateAll();
  });

  btnZero.addEventListener('click', function() {
    paidEditedManually = true;
    paidAmountInput.value = '0.00';
    calculateAll();
  });

  function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text || '';
    return div.innerHTML;
  }

  // Initialize rows
  if (initialRows && initialRows.length > 0) {
    initialRows.forEach(r => addProductRow(r));
  } else {
    addProductRow({
      quantity: '10',
      wholesale_price: '0.00'
    });
  }

});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
