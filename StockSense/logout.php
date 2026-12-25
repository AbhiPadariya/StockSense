<?php
// logout.php - Terminate StockSense session safely

require_once __DIR__ . '/config/config.php';

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

session_destroy();

// Start a fresh session just to hold the logout flash message
session_start();
setFlash('info', 'You have been securely logged out.');
redirect('login.php');

