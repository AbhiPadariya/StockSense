<?php
// config/config.php - Global configuration and utility helpers for StockSense

if (session_status() === PHP_SESSION_NONE) {
    // Session security configuration
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    session_start();
}

// Application Constants
if (!defined('APP_NAME')) define('APP_NAME', 'StockSense');
if (!defined('APP_TAGLINE')) define('APP_TAGLINE', 'Inventory & Stock Management System');
if (!defined('APP_VERSION')) define('APP_VERSION', '1.0.0');

// Base URL detection
function baseUrl($path = '') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? 80) == 443)
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $protocol = $isHttps ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    
    // Find StockSense root relative to scriptDir
    // If scriptDir ends with /api, /includes, etc., traverse up
    $parts = explode('/', trim($scriptDir, '/'));
    $baseParts = [];
    foreach ($parts as $part) {
        $baseParts[] = $part;
        if (strtolower($part) === 'stocksense') {
            break;
        }
    }
    $basePath = !empty($baseParts) ? '/' . implode('/', $baseParts) : '/StockSense';
    
    $cleanPath = ltrim($path, '/');
    return rtrim($protocol . $host . $basePath, '/') . ($cleanPath ? '/' . $cleanPath : '');
}

// Redirect Helper
function redirect($url) {
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        $url = baseUrl($url);
    }
    header("Location: $url");
    exit;
}

// CSRF Protection
function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField() {
    $token = csrfToken();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

function validateCsrf() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            die("Invalid or expired security token (CSRF). Please refresh the page and try again.");
        }
    }
}

// Flash Messages
function setFlash($type, $message) {
    $_SESSION['flashes'][] = [
        'type' => $type, // success, danger, warning, info
        'message' => $message
    ];
}

function getFlashes() {
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}

// Number & Currency Formatting
function formatCurrency($amount, $symbol = null) {
    global $currentBusiness;
    $sym = $symbol ?? ($currentBusiness['currency_symbol'] ?? '₹');
    $val = (float)($amount ?? 0);
    return $sym . number_format($val, 2, '.', ',');
}

function formatQty($qty, $unit = '') {
    $val = (float)($qty ?? 0);
    // Remove trailing zeros for clean display (e.g. 10 instead of 10.00, but 10.5 if fractional)
    $formatted = (fmod($val, 1.0) == 0.0) ? number_format($val, 0) : number_format($val, 2);
    return $unit ? $formatted . ' ' . $unit : $formatted;
}

function formatDate($dateStr, $withTime = false) {
    if (empty($dateStr)) return '-';
    $time = strtotime($dateStr);
    if (!$time) return htmlspecialchars($dateStr);
    return date($withTime ? 'd M Y, h:i A' : 'd M Y', $time);
}

function sanitize($input) {
    return htmlspecialchars(trim((string)$input), ENT_QUOTES, 'UTF-8');
}

// Supported Units
function getSupportedUnits() {
    return ['Piece', 'KG', 'Gram', 'Litre', 'ML', 'Box', 'Pack', 'Plate', 'Item'];
}

// Standard Retail & Store Categories
function getStandardProductCategories() {
    return [
        'Groceries & Staples',
        'Grains, Rice & Flour',
        'Edible Oils & Ghee',
        'Spices, Salt & Masalas',
        'Pulses & Dals',
        'Dairy, Milk & Butter',
        'Beverages, Tea & Coffee',
        'Cold Drinks & Juices',
        'Snacks, Namkeen & Chips',
        'Biscuits & Cookies',
        'Bakery & Breads',
        'Sweets & Chocolates',
        'Instant & Packaged Food',
        'Fruits & Vegetables',
        'Personal Care & Hygiene',
        'Soaps, Shampoos & Haircare',
        'Household & Cleaning Supplies',
        'Detergents & Dishwash',
        'Kitchenware & Utensils',
        'Electronics & Mobile Accessories',
        'Electrical & Lighting',
        'Hardware & Tools',
        'Stationery & Office Supplies',
        'Clothing & Apparel',
        'Pharmacy & Health',
        'Baby Care & Kids',
        'Pet Food & Supplies',
        'General Store & Miscellaneous'
    ];
}

// Supported Payment Methods
function getSupportedPaymentMethods() {
    return ['Cash', 'UPI', 'Card', 'Other'];
}

// Supported Expense Categories
function getExpenseCategories() {
    return ['Rent', 'Electricity', 'Salaries', 'Transport', 'Maintenance', 'Other'];
}

// Authentication Helpers
function isLoggedIn() {
    return !empty($_SESSION['user_id']);
}

function currentUserId() {
    return $_SESSION['user_id'] ?? null;
}

function currentBusinessId() {
    return $_SESSION['business_id'] ?? null;
}

