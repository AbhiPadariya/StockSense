<?php
// product_edit.php - Edit existing product details in StockSense

require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'Edit Product';
$errors = [];

$id = (int)($_GET['id'] ?? 0);

// Fetch product belonging strictly to current business
$stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? AND business_id = ? AND status = 'active'");
$stmt->execute([$id, $businessId]);
$product = $stmt->fetch();

if (!$product) {
    setFlash('danger', 'Product not found or has been removed.');
    redirect('products.php');
}

// Fetch categories & suppliers for dropdowns
$stmtCats = $pdo->prepare("SELECT id, name FROM categories WHERE business_id = ? ORDER BY name ASC");
$stmtCats->execute([$businessId]);
$categories = $stmtCats->fetchAll();
$standardCategories = getStandardProductCategories();

$stmtSups = $pdo->prepare("SELECT id, name, company FROM suppliers WHERE business_id = ? ORDER BY name ASC");
$stmtSups->execute([$businessId]);
$suppliers = $stmtSups->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $name = trim($_POST['name'] ?? '');
    $sku = trim($_POST['sku'] ?? '');
    $rawCategory = trim($_POST['category_id'] ?? '');
    $newCategoryName = trim($_POST['new_category'] ?? '');
    $categoryId = (is_numeric($rawCategory) && (int)$rawCategory > 0) ? (int)$rawCategory : null;
    $targetCat = !empty($newCategoryName) ? $newCategoryName : ((empty($categoryId) && !empty($rawCategory)) ? $rawCategory : null);
    $supplierId = !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null;
    $unit = trim($_POST['unit'] ?? 'Piece');
    $purchasePrice = (float)($_POST['purchase_price'] ?? 0);
    $sellingPrice = (float)($_POST['selling_price'] ?? 0);
    $minStock = (float)($_POST['min_stock'] ?? 5);
    $notes = trim($_POST['notes'] ?? '');

    // Server-side validation
    if (empty($name)) {
        $errors[] = 'Product Name is required.';
    }
    if (empty($sku)) {
        $errors[] = 'Product SKU is required.';
    }
    if ($purchasePrice < 0) {
        $errors[] = 'Purchase price cannot be negative.';
    }
    if ($sellingPrice < 0) {
        $errors[] = 'Selling price cannot be negative.';
    }
    if ($minStock < 0) {
        $errors[] = 'Minimum stock cannot be negative.';
    }

    // Check unique SKU for this business (excluding current product)
    if (empty($errors)) {
        $stmtCheck = $pdo->prepare("SELECT id FROM products WHERE business_id = ? AND sku = ? AND id != ? AND status = 'active'");
        $stmtCheck->execute([$businessId, $sku, $id]);
        if ($stmtCheck->fetch()) {
            $errors[] = 'Another product with SKU "' . htmlspecialchars($sku) . '" already exists.';
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            if (!empty($targetCat)) {
                $stmtFindCat = $pdo->prepare("SELECT id FROM categories WHERE business_id = ? AND LOWER(name) = LOWER(?) LIMIT 1");
                $stmtFindCat->execute([$businessId, $targetCat]);
                $existingCat = $stmtFindCat->fetch();
                if ($existingCat) {
                    $categoryId = (int)$existingCat['id'];
                } else {
                    $stmtNewCat = $pdo->prepare("INSERT INTO categories (business_id, name) VALUES (?, ?)");
                    $stmtNewCat->execute([$businessId, $targetCat]);
                    $categoryId = (int)$pdo->lastInsertId();
                }
            }

            $stmtUpdate = $pdo->prepare("UPDATE products SET 
                name = ?, 
                sku = ?, 
                category_id = ?, 
                supplier_id = ?, 
                unit = ?, 
                purchase_price = ?, 
                selling_price = ?, 
                min_stock = ?, 
                notes = ?
            WHERE id = ? AND business_id = ?");

            $stmtUpdate->execute([
                $name,
                $sku,
                $categoryId,
                $supplierId,
                $unit,
                $purchasePrice,
                $sellingPrice,
                $minStock,
                $notes,
                $id,
                $businessId
            ]);

            $pdo->commit();

            setFlash('success', 'Product "' . htmlspecialchars($name) . '" has been updated successfully!');
            redirect('products.php');

        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = 'Failed to update product: ' . $e->getMessage();
        }
    }
} else {
    // Populate form from existing product
    $name = $product['name'];
    $sku = $product['sku'];
    $categoryId = $product['category_id'];
    $supplierId = $product['supplier_id'];
    $unit = $product['unit'];
    $purchasePrice = $product['purchase_price'];
    $sellingPrice = $product['selling_price'];
    $minStock = $product['min_stock'];
    $notes = $product['notes'];
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 800px; margin: 0 auto;">
  <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
    <div>
      <h2 style="font-size: 1.25rem; font-weight: 700;">Edit Product: <?= htmlspecialchars($product['name']) ?></h2>
      <p style="font-size: 0.8125rem; color: var(--text-muted);">Current physical stock: <strong><?= formatQty($product['stock_quantity'], $product['unit']) ?></strong></p>
    </div>
    <div style="display: flex; gap: 0.5rem;">
      <a href="<?= baseUrl('stock.php?product_id=' . $product['id']) ?>" class="btn btn-secondary btn-sm">
        Adjust Stock
      </a>
      <a href="<?= baseUrl('products.php') ?>" class="btn btn-secondary btn-sm">
        &larr; Back to Products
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

  <div class="card">
    <div class="card-body">
      <form method="POST" action="<?= baseUrl('product_edit.php?id=' . $product['id']) ?>">
        <?= csrfField() ?>

        <div class="grid-form">
          <div class="form-group" style="grid-column: span 2;">
            <label class="form-label" for="name">Product Name <span class="required">*</span></label>
            <input type="text" id="name" name="name" class="form-control" value="<?= htmlspecialchars($name) ?>" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="sku">SKU (Stock Keeping Unit) <span class="required">*</span></label>
            <input type="text" id="sku" name="sku" class="form-control" value="<?= htmlspecialchars($sku) ?>" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="unit">Unit of Measurement <span class="required">*</span></label>
            <select id="unit" name="unit" class="form-control" required>
              <?php foreach (getSupportedUnits() as $u): ?>
                <option value="<?= $u ?>" <?= ($unit === $u) ? 'selected' : '' ?>><?= $u ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="category_id">Category</label>
            <select id="category_id" name="category_id" class="form-control">
              <option value="">-- Select Category --</option>
              <?php if (!empty($categories)): ?>
                <optgroup label="Store Categories">
                  <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= ($categoryId == $cat['id']) ? 'selected' : '' ?>>
                      <?= htmlspecialchars($cat['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
              <?php 
                $existingCatNames = array_map(function($c) { return strtolower(trim($c['name'])); }, $categories);
                $remainingStandard = array_filter($standardCategories, function($s) use ($existingCatNames) {
                    return !in_array(strtolower(trim($s)), $existingCatNames);
                });
              ?>
              <?php if (!empty($remainingStandard)): ?>
                <optgroup label="Popular Retail Categories">
                  <?php foreach ($remainingStandard as $sCat): ?>
                    <option value="<?= htmlspecialchars($sCat) ?>">
                      <?= htmlspecialchars($sCat) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="new_category">Or Add New Category</label>
            <input type="text" id="new_category" name="new_category" class="form-control" placeholder="e.g. Household Essentials">
          </div>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="supplier_id">Preferred Supplier</label>
            <select id="supplier_id" name="supplier_id" class="form-control">
              <option value="">-- Select Supplier (Optional) --</option>
              <?php foreach ($suppliers as $sup): ?>
                <option value="<?= $sup['id'] ?>" <?= ($supplierId == $sup['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($sup['company'] ? $sup['company'] . ' (' . $sup['name'] . ')' : $sup['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label" for="purchase_price">Purchase Price (Cost) <span class="required">*</span></label>
            <div class="input-group">
              <input type="number" step="0.01" min="0" id="purchase_price" name="purchase_price" class="form-control" value="<?= htmlspecialchars($purchasePrice) ?>" required>
              <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label" for="selling_price">Selling Price (Retail) <span class="required">*</span></label>
            <div class="input-group">
              <input type="number" step="0.01" min="0" id="selling_price" name="selling_price" class="form-control" value="<?= htmlspecialchars($sellingPrice) ?>" required>
              <span class="input-addon"><?= htmlspecialchars($currentBusiness['currency_symbol'] ?? '₹') ?></span>
            </div>
          </div>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label">Current Physical Stock</label>
            <input type="text" class="form-control" value="<?= formatQty($product['stock_quantity'], $product['unit']) ?>" disabled style="background: #f1f5f9;">
            <div class="form-text">To adjust stock, please use <a href="<?= baseUrl('stock.php?product_id=' . $product['id']) ?>" style="color: var(--primary);">Stock Movements</a>.</div>
          </div>

          <div class="form-group">
            <label class="form-label" for="min_stock">Minimum Stock Alert Threshold <span class="required">*</span></label>
            <input type="number" step="0.01" min="0" id="min_stock" name="min_stock" class="form-control" value="<?= htmlspecialchars($minStock) ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="notes">Notes</label>
          <textarea id="notes" name="notes" class="form-control" rows="2"><?= htmlspecialchars($notes) ?></textarea>
        </div>

        <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--border-color);">
          <a href="<?= baseUrl('products.php') ?>" class="btn btn-secondary">Cancel</a>
          <button type="submit" class="btn btn-primary" style="padding: 0.65rem 1.75rem;">
            Update Product
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

