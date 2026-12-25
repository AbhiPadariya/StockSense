<?php
// settings.php - Store Settings, User Profile, Security & Danger Zone

require_once __DIR__ . '/includes/auth_check.php';

$pageTitle = 'Settings';
$errors = [];
$successMsg = '';

// 1. Handle Account Profile Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    validateCsrf();

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    if (empty($name) || empty($email)) {
        $errors[] = 'Name and email are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email address format.';
    } else {
        // Check unique email among other users
        $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmtCheck->execute([$email, $userId]);
        if ($stmtCheck->fetch()) {
            $errors[] = 'This email address is already used by another user.';
        } else {
            $stmtUpUser = $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?");
            $stmtUpUser->execute([$name, $email, $phone, $userId]);
            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;
            $currentUser['name'] = $name;
            $currentUser['email'] = $email;
            $currentUser['phone'] = $phone;
            setFlash('success', 'Profile information updated successfully.');
            redirect('settings.php');
        }
    }
}

// 2. Handle Password Change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    validateCsrf();

    $currentPass = $_POST['current_password'] ?? '';
    $newPass = $_POST['new_password'] ?? '';
    $confirmPass = $_POST['confirm_password'] ?? '';

    // Fetch password hash
    $stmtP = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmtP->execute([$userId]);
    $userHash = $stmtP->fetchColumn();

    if (!password_verify($currentPass, $userHash)) {
        $errors[] = 'Current password does not match our records.';
    } elseif (strlen($newPass) < 6) {
        $errors[] = 'New password must be at least 6 characters long.';
    } elseif ($newPass !== $confirmPass) {
        $errors[] = 'New passwords do not match.';
    } else {
        $newHash = password_hash($newPass, PASSWORD_DEFAULT);
        $stmtUpPass = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmtUpPass->execute([$newHash, $userId]);
        setFlash('success', 'Password changed successfully. Please remember your new password.');
        redirect('settings.php');
    }
}

// 3. Handle Store Information Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_store') {
    validateCsrf();

    $storeName = trim($_POST['store_name'] ?? '');
    $ownerName = trim($_POST['owner_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $gstin = trim($_POST['gstin'] ?? '');
    $currencySymbol = trim($_POST['currency_symbol'] ?? '₹');
    $invoiceNote = trim($_POST['invoice_note'] ?? '');

    if (empty($storeName)) {
        $errors[] = 'Store Name cannot be empty.';
    } else {
        $stmtUpBiz = $pdo->prepare("UPDATE businesses SET 
            name = ?, owner_name = ?, phone = ?, email = ?, 
            address = ?, gstin = ?, currency_symbol = ?, invoice_note = ? 
        WHERE id = ?");
        $stmtUpBiz->execute([
            $storeName,
            $ownerName,
            $phone,
            $email,
            $address,
            $gstin,
            $currencySymbol ?: '₹',
            $invoiceNote,
            $businessId
        ]);

        $currentBusiness['name'] = $storeName;
        $currentBusiness['owner_name'] = $ownerName;
        $currentBusiness['phone'] = $phone;
        $currentBusiness['email'] = $email;
        $currentBusiness['address'] = $address;
        $currentBusiness['gstin'] = $gstin;
        $currentBusiness['currency_symbol'] = $currencySymbol;
        $currentBusiness['invoice_note'] = $invoiceNote;

        setFlash('success', 'Store information and invoice preferences updated successfully.');
        redirect('settings.php');
    }
}

// 4. Handle Clear Business Data (Irreversible Business Data Wipe)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear_business_data') {
    validateCsrf();

    $confirmClear = trim($_POST['confirm_clear'] ?? '');

    if ($confirmClear !== 'CLEAR DATA') {
        $errors[] = 'Action aborted! You must type CLEAR DATA in exact capital letters to confirm.';
    } else {
        try {
            $pdo->beginTransaction();
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

            // 1. Delete line items referencing sales and purchases of this business or products of this business
            $pdo->prepare("DELETE FROM sale_items WHERE sale_id IN (SELECT id FROM sales WHERE business_id = ?) OR product_id IN (SELECT id FROM products WHERE business_id = ?)")->execute([$businessId, $businessId]);
            $pdo->prepare("DELETE FROM purchase_items WHERE purchase_id IN (SELECT id FROM purchases WHERE business_id = ?) OR product_id IN (SELECT id FROM products WHERE business_id = ?)")->execute([$businessId, $businessId]);

            // 2. Delete all records directly belonging to this business_id
            $businessTables = [
                'stock_movements',
                'supplier_payments',
                'sales',
                'purchases',
                'products',
                'customers',
                'suppliers',
                'categories',
                'expenses',
                'daily_closings'
            ];

            foreach ($businessTables as $tbl) {
                $stmtDel = $pdo->prepare("DELETE FROM $tbl WHERE business_id = ?");
                $stmtDel->execute([$businessId]);
            }

            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
            $pdo->commit();

            setFlash('success', 'All business data has been permanently cleared. Your account and settings have been preserved.');
            redirect('dashboard.php');

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
            $errors[] = 'Failed to clear business data: ' . $e->getMessage();
        }
    }
}

// 5. Handle Danger Zone: Reset Data or Delete Account
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'danger_action') {
    validateCsrf();

    $dangerType = $_POST['danger_type'] ?? '';
    $confirmation = trim($_POST['confirm_delete'] ?? '');

    if ($confirmation !== 'DELETE') {
        $errors[] = 'Action aborted! You must type DELETE in exact capital letters to confirm.';
    } else {
        try {
            if ($dangerType === 'reset_data') {
                // Wipe business transaction data
                $pdo->beginTransaction();
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
                $pdo->prepare("DELETE FROM sale_items WHERE sale_id IN (SELECT id FROM sales WHERE business_id = ?)")->execute([$businessId]);
                $pdo->prepare("DELETE FROM purchase_items WHERE purchase_id IN (SELECT id FROM purchases WHERE business_id = ?)")->execute([$businessId]);
                $tables = ['stock_movements', 'sales', 'supplier_payments', 'purchases', 'products', 'customers', 'suppliers', 'categories', 'expenses', 'daily_closings'];
                foreach ($tables as $tbl) {
                    $pdo->prepare("DELETE FROM $tbl WHERE business_id = ?")->execute([$businessId]);
                }
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
                $pdo->commit();

                setFlash('info', 'All store inventory, sales, purchases, and expense data have been completely reset.');
                redirect('dashboard.php');

            } elseif ($dangerType === 'delete_account') {
                // Permanently delete user and associated business
                $pdo->beginTransaction();
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
                $pdo->prepare("DELETE FROM sale_items WHERE sale_id IN (SELECT id FROM sales WHERE business_id = ?)")->execute([$businessId]);
                $pdo->prepare("DELETE FROM purchase_items WHERE purchase_id IN (SELECT id FROM purchases WHERE business_id = ?)")->execute([$businessId]);
                $tables = ['stock_movements', 'sales', 'supplier_payments', 'purchases', 'products', 'customers', 'suppliers', 'categories', 'expenses', 'daily_closings'];
                foreach ($tables as $tbl) {
                    $pdo->prepare("DELETE FROM $tbl WHERE business_id = ?")->execute([$businessId]);
                }
                $pdo->prepare("DELETE FROM businesses WHERE id = ?")->execute([$businessId]);
                $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
                $pdo->commit();

                session_destroy();
                session_start();
                setFlash('info', 'Your StockSense store and account have been permanently deleted.');
                redirect('login.php');
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Danger operation failed: ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 900px; margin: 0 auto;">
  <div style="margin-bottom: 1.5rem;">
    <h2 style="font-size: 1.25rem; font-weight: 700;">Settings & Preferences</h2>
    <p style="font-size: 0.8125rem; color: var(--text-muted);">Manage your account profile, credentials, store details, and security.</p>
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

  <!-- 1. Store Profile Settings -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
        <span>Store / Business Profile</span>
      </div>
    </div>
    <div class="card-body">
      <form method="POST" action="<?= baseUrl('settings.php') ?>">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_store">

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="store_name">Store / Business Name <span class="required">*</span></label>
            <input type="text" id="store_name" name="store_name" class="form-control" value="<?= htmlspecialchars($currentBusiness['name'] ?? '') ?>" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="owner_name">Proprietor / Owner Name</label>
            <input type="text" id="owner_name" name="owner_name" class="form-control" value="<?= htmlspecialchars($currentBusiness['owner_name'] ?? '') ?>">
          </div>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="phone">Store Contact Phone</label>
            <input type="text" id="phone" name="phone" class="form-control" value="<?= htmlspecialchars($currentBusiness['phone'] ?? '') ?>">
          </div>

          <div class="form-group">
            <label class="form-label" for="email">Store Email</label>
            <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($currentBusiness['email'] ?? '') ?>">
          </div>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="gstin">GSTIN / Business Tax ID</label>
            <input type="text" id="gstin" name="gstin" class="form-control" placeholder="e.g. 27AABCU9603R1ZM" value="<?= htmlspecialchars($currentBusiness['gstin'] ?? '') ?>">
          </div>

          <div class="form-group">
            <label class="form-label" for="currency_symbol">Default Currency Symbol</label>
            <select id="currency_symbol" name="currency_symbol" class="form-control">
              <option value="₹" <?= ($currentBusiness['currency_symbol'] === '₹') ? 'selected' : '' ?>>₹ (INR)</option>
              <option value="$" <?= ($currentBusiness['currency_symbol'] === '$') ? 'selected' : '' ?>>$ (USD)</option>
              <option value="€" <?= ($currentBusiness['currency_symbol'] === '€') ? 'selected' : '' ?>>€ (EUR)</option>
              <option value="£" <?= ($currentBusiness['currency_symbol'] === '£') ? 'selected' : '' ?>>£ (GBP)</option>
              <option value="AED" <?= ($currentBusiness['currency_symbol'] === 'AED') ? 'selected' : '' ?>>AED</option>
            </select>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="address">Store Street Address (Printed on Invoices)</label>
          <textarea id="address" name="address" class="form-control" rows="2"><?= htmlspecialchars($currentBusiness['address'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
          <label class="form-label" for="invoice_note">Invoice Footer Note / Return Policy</label>
          <textarea id="invoice_note" name="invoice_note" class="form-control" rows="2"><?= htmlspecialchars($currentBusiness['invoice_note'] ?? '') ?></textarea>
        </div>

        <div style="display: flex; justify-content: flex-end;">
          <button type="submit" class="btn btn-primary">Save Store Settings</button>
        </div>
      </form>
    </div>
  </div>

  <!-- 2. Account Profile Settings -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
        <span>Account Profile</span>
      </div>
    </div>
    <div class="card-body">
      <form method="POST" action="<?= baseUrl('settings.php') ?>">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="update_profile">

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="user_name">Full Name <span class="required">*</span></label>
            <input type="text" id="user_name" name="name" class="form-control" value="<?= htmlspecialchars($currentUser['name']) ?>" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="user_email">Email Address <span class="required">*</span></label>
            <input type="email" id="user_email" name="email" class="form-control" value="<?= htmlspecialchars($currentUser['email']) ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="user_phone">Mobile Number</label>
          <input type="tel" id="user_phone" name="phone" class="form-control" value="<?= htmlspecialchars($currentUser['phone'] ?? '') ?>">
        </div>

        <div style="display: flex; justify-content: flex-end;">
          <button type="submit" class="btn btn-primary">Update Profile</button>
        </div>
      </form>
    </div>
  </div>

  <!-- 3. Password Change -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
        <span>Change Password</span>
      </div>
    </div>
    <div class="card-body">
      <form method="POST" action="<?= baseUrl('settings.php') ?>">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="change_password">

        <div class="form-group">
          <label class="form-label" for="current_password">Current Password <span class="required">*</span></label>
          <input type="password" id="current_password" name="current_password" class="form-control" placeholder="Enter current password" required>
        </div>

        <div class="grid-form">
          <div class="form-group">
            <label class="form-label" for="new_password">New Password <span class="required">*</span></label>
            <input type="password" id="new_password" name="new_password" class="form-control" placeholder="Min 6 characters" required>
          </div>

          <div class="form-group">
            <label class="form-label" for="confirm_password">Confirm New Password <span class="required">*</span></label>
            <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Repeat new password" required>
          </div>
        </div>

        <div style="display: flex; justify-content: flex-end;">
          <button type="submit" class="btn btn-secondary">Update Password</button>
        </div>
      </form>
    </div>
  </div>

  <!-- 4. Security & System Status -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
        <span>Security & Active Session</span>
      </div>
    </div>
    <div class="card-body">
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);">
        <span>Security Role</span>
        <span class="badge badge-success"><?= strtoupper(htmlspecialchars($currentUser['role'] ?? 'admin')) ?></span>
      </div>
      <div class="summary-row" style="border-bottom: 1px solid var(--border-color);">
        <span>Account Created</span>
        <span><?= formatDate($currentUser['created_at'], true) ?></span>
      </div>
    </div>
  </div>

  <!-- 5. Clear Business Data -->
  <div class="card" style="border: 1px solid #fde68a; background: #fffdf5;">
    <div class="card-header" style="background: #fef3c7; border-bottom: 1px solid #fde68a;">
      <div class="card-title" style="color: #92400e;">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        <span>Clear Business Data</span>
        <span class="badge badge-warning" style="font-size: 0.7rem; margin-left: 0.5rem; text-transform: uppercase;">Irreversible</span>
      </div>
    </div>
    <div class="card-body">
      <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1.25rem;">
        <div style="flex: 1; min-width: 280px;">
          <h4 style="font-size: 0.95rem; font-weight: 700; color: #92400e; margin-bottom: 0.35rem;">
            Changing your business line or starting fresh?
          </h4>
          <p style="font-size: 0.8125rem; color: #78350f; line-height: 1.5; margin: 0;">
            Permanently delete all existing inventory products, stock movement logs, suppliers, purchases, sales invoices, customer records, and operating expenses. Your <strong>user login, password, profile, and store settings will remain intact</strong>.
          </p>
        </div>
        <div>
          <button type="button" class="btn btn-warning" onclick="openModal('clearBusinessDataModal')" style="font-weight: 700; display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.65rem 1.25rem; border: 1px solid #d97706;">
            <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            <span>Clear Business Data</span>
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- 6. Danger Zone -->
  <div class="card" style="border: 1px solid #fecaca; background: #fffdfd;">
    <div class="card-header" style="background: #fef2f2; border-bottom: 1px solid #fee2e2;">
      <div class="card-title" style="color: var(--danger);">
        <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span>Danger Zone</span>
      </div>
    </div>
    <div class="card-body">
      <p style="font-size: 0.875rem; color: #991b1b; margin-bottom: 1rem;">
        Irreversible operations. To prevent accidental data destruction, you must explicitly type <strong>DELETE</strong> in capital letters to confirm.
      </p>

      <form method="POST" action="<?= baseUrl('settings.php') ?>" id="dangerZoneForm">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="danger_action">

        <div class="form-group">
          <label class="form-label" style="font-weight: 700; color: #991b1b;">Choose Danger Action</label>
          <div style="display: flex; flex-direction: column; gap: 0.5rem;">
            <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; cursor: pointer;">
              <input type="radio" name="danger_type" value="reset_data" checked>
              <span><strong>Reset Store Data:</strong> Clears all inventory products, sales invoices, purchases, customers, and expenses, but retains your login credentials.</span>
            </label>
            <label style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.875rem; cursor: pointer;">
              <input type="radio" name="danger_type" value="delete_account">
              <span><strong>Delete Account & Store:</strong> Permanently destroys this business workspace and deletes your user account from the system.</span>
            </label>
          </div>
        </div>

        <div class="form-group" style="max-width: 400px; margin-top: 1rem;">
          <label class="form-label" for="deleteConfirmInput" style="color: #991b1b;">
            Type <span style="font-family: monospace; background: #fee2e2; padding: 2px 6px; border-radius: 4px;">DELETE</span> to confirm:
          </label>
          <input type="text" id="deleteConfirmInput" name="confirm_delete" class="form-control" placeholder="DELETE" required autocomplete="off">
        </div>

        <button type="submit" class="btn btn-danger" style="margin-top: 0.5rem;">
          Execute Irreversible Action
        </button>
      </form>
    </div>
  </div>

</div>

<!-- Clear Business Data Confirmation Modal -->
<div id="clearBusinessDataModal" class="modal-backdrop">
  <div class="modal-dialog" style="max-width: 540px;">
    <div class="modal-header" style="background: #fffbeb; border-bottom: 1px solid #fde68a;">
      <div class="modal-title" style="color: #92400e; display: flex; align-items: center; gap: 0.5rem; font-weight: 700;">
        <svg width="22" height="22" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span>Confirm Clear Business Data</span>
      </div>
      <button type="button" class="btn btn-secondary btn-sm" onclick="closeModal('clearBusinessDataModal')" style="padding: 2px 8px; font-size: 1.2rem; line-height: 1;">&times;</button>
    </div>

    <form method="POST" action="<?= baseUrl('settings.php') ?>" id="clearBusinessDataForm">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="clear_business_data">

      <div class="modal-body" style="font-size: 0.875rem; line-height: 1.5; color: var(--text-main);">
        <div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: var(--radius-sm); padding: 0.875rem 1rem; margin-bottom: 1rem; color: #991b1b;">
          <strong>Warning: This action is permanent and cannot be undone!</strong>
        </div>

        <p style="margin-bottom: 0.75rem;">
          You are about to permanently erase all business and transaction data for <strong><?= htmlspecialchars($currentBusiness['name'] ?: 'your business') ?></strong>.
        </p>

        <p style="margin-bottom: 0.35rem; font-weight: 600; color: var(--text-muted); font-size: 0.8125rem; text-transform: uppercase;">
          The following records will be permanently deleted:
        </p>
        <ul style="padding-left: 1.25rem; margin-bottom: 1rem; color: var(--danger); font-size: 0.8125rem;">
          <li>All Products, Inventory Balances & Categories</li>
          <li>All Inward/Outward Stock Movement Records & Audit Logs</li>
          <li>All Suppliers, Purchase Orders & Supplier Payment History</li>
          <li>All Sales, Tax Invoices & Customer Transaction Records</li>
          <li>All Recorded Operating Expenses & Daily Register Closings</li>
        </ul>

        <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: var(--radius-sm); padding: 0.75rem 1rem; margin-bottom: 1.25rem; font-size: 0.8125rem; color: #166534;">
          <strong>What is preserved:</strong> Your user account, login credentials (email & password), active session, and basic store profile (store name, phone, currency) will remain intact.
        </div>

        <div class="form-group" style="margin-bottom: 0;">
          <label class="form-label" for="confirmClearInput" style="font-weight: 700; color: #991b1b;">
            To confirm, type <span style="font-family: monospace; background: #fee2e2; padding: 2px 6px; border-radius: 4px; font-weight: 800;">CLEAR DATA</span> below:
          </label>
          <input type="text" id="confirmClearInput" name="confirm_clear" class="form-control" placeholder="CLEAR DATA" required autocomplete="off">
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" onclick="closeModal('clearBusinessDataModal')">Cancel</button>
        <button type="submit" id="confirmClearSubmitBtn" class="btn btn-danger" style="font-weight: 700;">
          Permanently Clear Business Data
        </button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const clearForm = document.getElementById('clearBusinessDataForm');
  const clearInput = document.getElementById('confirmClearInput');

  if (clearForm && clearInput) {
    clearForm.addEventListener('submit', function (e) {
      if (clearInput.value.trim() !== 'CLEAR DATA') {
        e.preventDefault();
        alert('Please type CLEAR DATA in exact capital letters to confirm this action.');
        clearInput.focus();
      }
    });
  }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

