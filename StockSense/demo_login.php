<?php
// demo_login.php - One-click access to StockSense Demo Mode with isolated sample data

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/seed_demo.php';

try {
    // 1. Check if demo user already exists with sample data
    $stmt = $pdo->prepare("SELECT id, name, email FROM users WHERE email = 'demo@stocksense.local' LIMIT 1");
    $stmt->execute();
    $demoUser = $stmt->fetch();

    if (!$demoUser) {
        $seedRes = seedDemoData($pdo);
        $userId = $seedRes['user_id'];
        $bizId = $seedRes['business_id'];
        $name = 'Demo Store Admin';
        $email = $seedRes['email'];
    } else {
        $userId = (int)$demoUser['id'];
        $name = $demoUser['name'];
        $email = $demoUser['email'];

        $stmtBiz = $pdo->prepare("SELECT id FROM businesses WHERE user_id = ? LIMIT 1");
        $stmtBiz->execute([$userId]);
        $biz = $stmtBiz->fetch();

        if (!$biz) {
            $seedRes = seedDemoData($pdo);
            $bizId = $seedRes['business_id'];
        } else {
            $bizId = (int)$biz['id'];
        }
    }

    // Set demo session
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['user_name'] = $name;
    $_SESSION['user_email'] = $email;
    $_SESSION['business_id'] = $bizId;

    setFlash('success', 'You are now exploring StockSense in Demo Mode with isolated sample data. All actions are safe to test!');
    redirect('dashboard.php');

} catch (Exception $e) {
    setFlash('danger', 'Could not initialize demo mode: ' . $e->getMessage());
    redirect('login.php');
}

