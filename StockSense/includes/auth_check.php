<?php
// includes/auth_check.php - Enforce authentication and load active business

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

if (!isLoggedIn()) {
    setFlash('warning', 'Please log in to access the system.');
    redirect('login.php');
}

$userId = (int)$_SESSION['user_id'];

// Load current user
$stmt = $pdo->prepare("SELECT id, name, email, phone, role, is_demo, created_at FROM users WHERE id = ?");
$stmt->execute([$userId]);
$currentUser = $stmt->fetch();

if (!$currentUser) {
    session_destroy();
    redirect('login.php');
}

// Load current user's business
$stmt = $pdo->prepare("SELECT * FROM businesses WHERE user_id = ? LIMIT 1");
$stmt->execute([$userId]);
$currentBusiness = $stmt->fetch();

if (!$currentBusiness) {
    // If user has no business record yet, create one automatically
    $bizName = $currentUser['name'] . "'s Store";
    $stmt = $pdo->prepare("INSERT INTO businesses (user_id, name, owner_name, email, phone, currency_symbol) VALUES (?, ?, ?, ?, ?, '₹')");
    $stmt->execute([$userId, $bizName, $currentUser['name'], $currentUser['email'], $currentUser['phone']]);
    $bizId = (int)$pdo->lastInsertId();

    $stmt = $pdo->prepare("SELECT * FROM businesses WHERE id = ?");
    $stmt->execute([$bizId]);
    $currentBusiness = $stmt->fetch();
}

$businessId = (int)$currentBusiness['id'];
$_SESSION['business_id'] = $businessId;

