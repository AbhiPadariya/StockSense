<?php
// product_delete.php - Safe product removal / archiving

require_once __DIR__ . '/includes/auth_check.php';

$id = (int)($_GET['id'] ?? 0);
$token = $_GET['csrf_token'] ?? '';

if (!hash_equals(csrfToken(), $token)) {
    setFlash('danger', 'Invalid security token.');
    redirect('products.php');
}

// Fetch product belonging strictly to current business
$stmt = $pdo->prepare("SELECT id, name FROM products WHERE id = ? AND business_id = ?");
$stmt->execute([$id, $businessId]);
$product = $stmt->fetch();

if (!$product) {
    setFlash('danger', 'Product not found.');
    redirect('products.php');
}

try {
    // Check if product is referenced in sale_items or purchase_items
    $stmtCheckSales = $pdo->prepare("SELECT COUNT(*) FROM sale_items WHERE product_id = ?");
    $stmtCheckSales->execute([$id]);
    $salesCount = (int)$stmtCheckSales->fetchColumn();

    $stmtCheckPurchases = $pdo->prepare("SELECT COUNT(*) FROM purchase_items WHERE product_id = ?");
    $stmtCheckPurchases->execute([$id]);
    $purchasesCount = (int)$stmtCheckPurchases->fetchColumn();

    if ($salesCount > 0 || $purchasesCount > 0) {
        // Soft delete / archive to preserve historical sales invoices and supplier bills
        $stmtArchive = $pdo->prepare("UPDATE products SET status = 'inactive' WHERE id = ? AND business_id = ?");
        $stmtArchive->execute([$id, $businessId]);
        setFlash('info', 'Product "' . htmlspecialchars($product['name']) . '" is linked to past transactions and has been safely archived from the active catalog.');
    } else {
        // Safe hard delete
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM stock_movements WHERE product_id = ? AND business_id = ?")->execute([$id, $businessId]);
        $pdo->prepare("DELETE FROM products WHERE id = ? AND business_id = ?")->execute([$id, $businessId]);
        $pdo->commit();
        setFlash('success', 'Product "' . htmlspecialchars($product['name']) . '" has been permanently removed.');
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    setFlash('danger', 'Error deleting product: ' . $e->getMessage());
}

redirect('products.php');

