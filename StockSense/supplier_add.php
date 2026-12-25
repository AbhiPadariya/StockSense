<?php
// supplier_add.php - Add New Supplier

require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'Add Supplier';
$errors = [];

$name = '';
$company = '';
$gstin = '';
$phone = '';
$email = '';
$address = '';
$notes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $name = trim($_POST['name'] ?? '');
    $company = trim($_POST['company'] ?? '');
    $gstin = strtoupper(trim($_POST['gstin'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if (empty($name) && empty($company)) {
        $errors[] = 'Please provide either a Contact Person Name or a Company Name.';
    }

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO suppliers (business_id, name, company, gstin, phone, email, address, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $businessId,
                $name ?: $company,
                $company ?: $name,
                $gstin ?: null,
                $phone,
                $email,
                $address,
                $notes
            ]);

            setFlash('success', 'Supplier "' . htmlspecialchars($company ?: $name) . '" has been added successfully.');
            redirect('suppliers.php');

        } catch (Exception $e) {
            $errors[] = 'Failed to create supplier: ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 700px; margin: 0 auto;">
  <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.25rem;">
    <div>
      <h2 style="font-size: 1.25rem; font-weight: 700;">Add Supplier</h2>
      <p style="font-size: 0.8125rem; color: var(--text-muted);">Enter vendor company name, representative details, contact number, and payment terms.</p>
    </div>
    <a href="<?= baseUrl('suppliers.php') ?>" class="btn btn-secondary btn-sm">
      &larr; Back to Suppliers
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

  <div class="card">
    <div class="card-body">
      <form method="POST" action="<?= baseUrl('supplier_add.php') ?>">
        <?= csrfField() ?>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="company">Company / Distributor Name <span class="required">*</span></label>
            <input type="text" id="company" name="company" class="form-control" placeholder="e.g. Metro Wholesale Pvt Ltd" value="<?= htmlspecialchars($company) ?>" required autofocus>
          </div>

          <div class="form-group">
            <label class="form-label" for="name">Contact Representative Name</label>
            <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Rajesh Sharma" value="<?= htmlspecialchars($name) ?>">
          </div>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="phone">Phone / Mobile Number</label>
            <input type="tel" id="phone" name="phone" class="form-control" placeholder="+91 98200 12345" value="<?= htmlspecialchars($phone) ?>">
          </div>

          <div class="form-group">
            <label class="form-label" for="email">Email Address</label>
            <input type="email" id="email" name="email" class="form-control" placeholder="orders@supplier.com" value="<?= htmlspecialchars($email) ?>">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="gstin">Supplier GSTIN (Optional)</label>
          <input type="text" id="gstin" name="gstin" class="form-control" placeholder="e.g. 27AABCU9603R1ZM" value="<?= htmlspecialchars($gstin) ?>" style="text-transform: uppercase;">
          <div class="form-text">15-digit Goods and Services Tax Identification Number</div>
        </div>

        <div class="form-group">
          <label class="form-label" for="address">Warehouse / Office Address</label>
          <textarea id="address" name="address" class="form-control" rows="2" placeholder="Street, Industrial Area, City, Pincode"><?= htmlspecialchars($address) ?></textarea>
        </div>

        <div class="form-group">
          <label class="form-label" for="notes">Notes / Payment Terms</label>
          <textarea id="notes" name="notes" class="form-control" rows="2" placeholder="e.g. 15-day credit cycle, bank details, primary contact notes"><?= htmlspecialchars($notes) ?></textarea>
        </div>

        <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--border-color);">
          <a href="<?= baseUrl('suppliers.php') ?>" class="btn btn-secondary">Cancel</a>
          <button type="submit" class="btn btn-primary" style="padding: 0.65rem 1.75rem;">
            Save Supplier
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

