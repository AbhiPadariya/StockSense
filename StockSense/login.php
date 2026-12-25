<?php
// login.php - StockSense Authentication & Demo Access

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/config.php';

if (isLoggedIn()) {
    redirect('dashboard.php');
}

$error = '';
$emailVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validateCsrf();

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $emailVal = $email;

    if (empty($email) || empty($password)) {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $pdo->prepare("SELECT id, name, email, password_hash, role, is_demo FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            // Password verified! Regenerate session ID for security
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email'] = $user['email'];

            // Find user's business
            $stmtBiz = $pdo->prepare("SELECT id FROM businesses WHERE user_id = ? LIMIT 1");
            $stmtBiz->execute([(int)$user['id']]);
            $biz = $stmtBiz->fetch();

            if ($biz) {
                $_SESSION['business_id'] = (int)$biz['id'];
            }

            setFlash('success', 'Welcome back, ' . htmlspecialchars($user['name']) . '!');
            redirect('dashboard.php');
        } else {
            $error = 'Invalid email or password. Please check your credentials.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - <?= APP_NAME ?></title>
  <link rel="stylesheet" href="<?= baseUrl('assets/css/style.css') ?>">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="auth-wrapper">

  <div class="auth-card">
    <div class="auth-header">
      <div class="auth-brand-logo">S</div>
      <h2 style="font-size: 1.5rem; font-weight: 700; color: #1e293b;"><?= APP_NAME ?></h2>
      <p style="font-size: 0.875rem; color: #64748b;"><?= APP_TAGLINE ?></p>
    </div>

    <!-- Flash Messages -->
    <?php $flashes = getFlashes(); if (!empty($flashes)): ?>
      <div class="flash-container">
        <?php foreach ($flashes as $flash): ?>
          <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
            <span><?= htmlspecialchars($flash['message']) ?></span>
            <button type="button" class="alert-close" aria-label="Close">&times;</button>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert alert-danger" style="margin-bottom: 1.25rem;">
        <span><?= htmlspecialchars($error) ?></span>
      </div>
    <?php endif; ?>

    <!-- One Click Demo Mode Banner & Button -->
    <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: var(--radius-md); padding: 1rem; margin-bottom: 1.5rem; text-align: center;">
      <div style="font-weight: 600; color: #166534; font-size: 0.875rem; margin-bottom: 0.35rem;">
        Want to explore immediately?
      </div>
      <p style="font-size: 0.775rem; color: #15803d; margin-bottom: 0.75rem;">
        Try Demo Mode with pre-populated products, suppliers, invoices, and expense records.
      </p>
      <a href="<?= baseUrl('demo_login.php') ?>" class="btn btn-success btn-block" style="font-weight: 600;">
        <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        Try Demo Mode (1-Click)
      </a>
    </div>

    <div style="display: flex; align-items: center; text-align: center; margin-bottom: 1.25rem; color: #94a3b8; font-size: 0.75rem;">
      <div style="flex: 1; border-bottom: 1px solid #e2e8f0;"></div>
      <span style="padding: 0 0.75rem; text-transform: uppercase; letter-spacing: 0.05em;">Or sign in to your store</span>
      <div style="flex: 1; border-bottom: 1px solid #e2e8f0;"></div>
    </div>

    <form method="POST" action="<?= baseUrl('login.php') ?>">
      <?= csrfField() ?>

      <div class="form-group">
        <label class="form-label" for="email">Email Address <span class="required">*</span></label>
        <input type="email" id="email" name="email" class="form-control" placeholder="name@yourstore.com" value="<?= htmlspecialchars($emailVal) ?>" required autofocus>
      </div>

      <div class="form-group">
        <label class="form-label" for="password">Password <span class="required">*</span></label>
        <input type="password" id="password" name="password" class="form-control" placeholder="Enter your password" required>
      </div>

      <button type="submit" class="btn btn-primary btn-block" style="padding: 0.75rem; font-size: 0.9375rem; margin-top: 0.5rem;">
        Sign In to StockSense
      </button>
    </form>

    <div style="margin-top: 1.5rem; text-align: center; font-size: 0.875rem; color: #64748b;">
      Don't have an account yet? 
      <a href="<?= baseUrl('register.php') ?>" style="color: var(--primary); font-weight: 600; text-decoration: none;">Register New Store</a>
    </div>

    <!-- <div style="margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid #f1f5f9; text-align: center; font-size: 0.75rem; color: #94a3b8;">
      Demo credentials: <code>demo@stocksense.local</code> / <code>password123</code>
    </div> -->
  </div>

<script src="<?= baseUrl('assets/js/app.js') ?>"></script>
</body>
</html>

