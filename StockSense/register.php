<?php
// register.php - User Registration for StockSense

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/config.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

$errors = [];
$formData = [
    'store_name' => '',
    'name' => '',
    'email' => '',
    'phone' => '',
    'currency_symbol' => '₹'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $storeName = trim($_POST['store_name'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $currencySymbol = trim($_POST['currency_symbol'] ?? '₹');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    $formData['store_name'] = $storeName;
    $formData['name'] = $name;
    $formData['email'] = $email;
    $formData['phone'] = $phone;
    $formData['currency_symbol'] = $currencySymbol;

    // Server-side validation
    if (empty($storeName)) {
        $errors[] = 'Business / Store Name is required.';
    }
    if (empty($name)) {
        $errors[] = 'Your Full Name is required.';
    }
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please provide a valid email address.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    // Check unique email
    if (empty($errors)) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = 'An account with this email address already exists. Please log in instead.';
        }
    }

    // If validation passes, create user and business in transaction
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // 1. Insert User
            $stmtUser = $pdo->prepare("INSERT INTO users (name, email, phone, password_hash, role, is_demo) VALUES (?, ?, ?, ?, 'admin', 0)");
            $stmtUser->execute([$name, $email, $phone, $passwordHash]);
            $newUserId = (int)$pdo->lastInsertId();

            // 2. Insert Business (Isolated workspace)
            $stmtBiz = $pdo->prepare("INSERT INTO businesses (user_id, name, owner_name, email, phone, currency_symbol, invoice_note) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmtBiz->execute([
                $newUserId,
                $storeName,
                $name,
                $email,
                $phone,
                $currencySymbol ?: '₹',
                'Thank you for your business!'
            ]);
            $newBizId = (int)$pdo->lastInsertId();

            // 3. Seed starter categories
            $starterCats = ['General', 'Groceries & Staples', 'Beverages & Dairy', 'Electronics', 'Apparel'];
            $stmtCat = $pdo->prepare("INSERT INTO categories (business_id, name) VALUES (?, ?)");
            foreach ($starterCats as $cat) {
                $stmtCat->execute([$newBizId, $cat]);
            }

            $pdo->commit();

            // Log user in automatically
            session_regenerate_id(true);
            $_SESSION['user_id'] = $newUserId;
            $_SESSION['user_name'] = $name;
            $_SESSION['user_email'] = $email;
            $_SESSION['business_id'] = $newBizId;

            setFlash('success', 'Welcome to StockSense! Your store workspace is ready.');
            redirect('dashboard.php');

        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = 'Registration failed: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register Store - <?= APP_NAME ?></title>
  <link rel="stylesheet" href="<?= baseUrl('assets/css/style.css') ?>">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="auth-wrapper">

  <div class="auth-card" style="max-width: 520px;">
    <div class="auth-header">
      <div class="auth-brand-logo">S</div>
      <h2 style="font-size: 1.5rem; font-weight: 700; color: #1e293b;">Create Your Store</h2>
      <p style="font-size: 0.875rem; color: #64748b;">Set up your independent StockSense inventory workspace</p>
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

    <form method="POST" action="<?= baseUrl('register.php') ?>">
      <?= csrfField() ?>

      <div class="form-group">
        <label class="form-label" for="store_name">Store / Business Name <span class="required">*</span></label>
        <input type="text" id="store_name" name="store_name" class="form-control" placeholder="e.g. Super Mart" value="<?= htmlspecialchars($formData['store_name']) ?>" required autofocus>
      </div>

      <div class="grid-form">
        <div class="form-group">
          <label class="form-label" for="name">Owner Full Name <span class="required">*</span></label>
          <input type="text" id="name" name="name" class="form-control" placeholder="Your full name" value="<?= htmlspecialchars($formData['name']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="phone">Mobile Number</label>
          <input type="tel" id="phone" name="phone" class="form-control" placeholder="+91 98765 43210" value="<?= htmlspecialchars($formData['phone']) ?>">
        </div>
      </div>

      <div class="grid-form">
        <div class="form-group">
          <label class="form-label" for="email">Email Address <span class="required">*</span></label>
          <input type="email" id="email" name="email" class="form-control" placeholder="owner@store.com" value="<?= htmlspecialchars($formData['email']) ?>" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="currency_symbol">Currency Symbol</label>
          <select id="currency_symbol" name="currency_symbol" class="form-control">
            <option value="₹" <?= ($formData['currency_symbol'] === '₹') ? 'selected' : '' ?>>₹ (INR)</option>
            <option value="$" <?= ($formData['currency_symbol'] === '$') ? 'selected' : '' ?>>$ (USD)</option>
            <option value="€" <?= ($formData['currency_symbol'] === '€') ? 'selected' : '' ?>>€ (EUR)</option>
            <option value="£" <?= ($formData['currency_symbol'] === '£') ? 'selected' : '' ?>>£ (GBP)</option>
            <option value="AED" <?= ($formData['currency_symbol'] === 'AED') ? 'selected' : '' ?>>AED</option>
          </select>
        </div>
      </div>

      <div class="grid-form">
        <div class="form-group">
          <label class="form-label" for="password">Password <span class="required">*</span></label>
          <input type="password" id="password" name="password" class="form-control" placeholder="Min 6 characters" required>
        </div>

        <div class="form-group">
          <label class="form-label" for="confirm_password">Confirm Password <span class="required">*</span></label>
          <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Repeat password" required>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-block" style="padding: 0.75rem; font-size: 0.9375rem; margin-top: 0.5rem;">
        Complete Registration & Launch Store
      </button>
    </form>

    <div style="margin-top: 1.5rem; text-align: center; font-size: 0.875rem; color: #64748b;">
      Already have an account? 
      <a href="<?= baseUrl('login.php') ?>" style="color: var(--primary); font-weight: 600; text-decoration: none;">Sign In</a>
      &nbsp;&bull;&nbsp;
      <a href="<?= baseUrl('demo_login.php') ?>" style="color: var(--success); font-weight: 600; text-decoration: none;">Try Demo Mode</a>
    </div>
  </div>

<script src="<?= baseUrl('assets/js/app.js') ?>"></script>
</body>
</html>

