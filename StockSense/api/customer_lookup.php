<?php
// api/customer_lookup.php - Instant Customer Phone Lookup for POS

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    echo json_encode(['found' => false, 'error' => 'Unauthorized']);
    exit;
}

$businessId = (int)$_SESSION['business_id'];
$phone = trim($_GET['phone'] ?? '');

if (strlen($phone) < 3) {
    echo json_encode(['found' => false]);
    exit;
}

$stmt = $pdo->prepare("SELECT id, name, phone, email, address FROM customers WHERE business_id = ? AND phone = ? LIMIT 1");
$stmt->execute([$businessId, $phone]);
$customer = $stmt->fetch();

if ($customer) {
    echo json_encode(['found' => true, 'customer' => $customer]);
} else {
    echo json_encode(['found' => false]);
}

