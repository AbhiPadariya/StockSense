<?php
// includes/header.php - Global Header for authenticated pages

if (!defined('APP_NAME')) {
    require_once __DIR__ . '/../config/config.php';
}

$title = isset($pageTitle) ? htmlspecialchars($pageTitle) . ' - ' . APP_NAME : APP_NAME . ' - ' . APP_TAGLINE;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $title ?></title>
  <link rel="stylesheet" href="<?= baseUrl('assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= baseUrl('assets/css/print.css') ?>" media="print">
  <!-- Preload system font stack -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<div class="app-wrapper">
  <?php require_once __DIR__ . '/sidebar.php'; ?>

  <div class="app-main">
    <header class="app-topbar">
      <div class="topbar-left">
        <button class="hamburger-btn" id="hamburgerBtn" aria-label="Toggle Navigation">
          <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <h1 class="page-title"><?= isset($pageTitle) ? htmlspecialchars($pageTitle) : 'Dashboard' ?></h1>
      </div>

      <div class="topbar-right">
        <?php if (!empty($currentUser['is_demo'])): ?>
          <span class="badge badge-warning" title="Running in Demo Mode with isolated sample data">Demo Store</span>
        <?php endif; ?>

        <a href="<?= baseUrl('sale_new.php') ?>" class="btn btn-primary btn-sm">
          <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
          <span>New Sale</span>
        </a>
      </div>
    </header>

    <main class="content-body">
      <!-- Flash Alert Messages -->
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

