<?php
require_once __DIR__ . '/admin_init.php';
$base = '../';
$current = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo isset($page_title) ? $page_title . ' - Admin Panel' : 'Admin Panel'; ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
<link rel="stylesheet" href="../assets/css/style.css<?php echo asset_v('assets/css/style.css'); ?>">
<link rel="stylesheet" href="../assets/css/theme.css<?php echo asset_v('assets/css/theme.css'); ?>">
<link rel="stylesheet" href="../assets/css/admin.css<?php echo asset_v('assets/css/admin.css'); ?>">
<script src="../assets/js/logout-modal.js<?php echo asset_v('assets/js/logout-modal.js'); ?>" defer></script>
<script src="../assets/js/admin.js<?php echo asset_v('assets/js/admin.js'); ?>" defer></script>
<script src="../assets/js/favicon-animate.js<?php echo asset_v('assets/js/favicon-animate.js'); ?>" defer></script>
</head>
<body>
<div id="page-loader" class="page-loader">
  <div class="loader-logo">
    <div class="loader-ring"></div>
    <i class="fa-solid fa-utensils loader-icon"></i>
  </div>
  <div class="loader-text">
    <span>T</span><span>a</span><span>s</span><span>t</span><span>y</span>&nbsp;<span>B</span><span>i</span><span>t</span><span>e</span><span>s</span>
  </div>
</div>
<div class="dashboard-layout">
  <aside class="sidebar">
    <h3><i class="fa-solid fa-utensils"></i> Tasty Bites Admin</h3>
    <a href="dashboard.php" class="<?php echo $current === 'dashboard.php' ? 'active' : ''; ?>"><i class="fa-solid fa-gauge"></i> Dashboard</a>
    <a href="categories.php" class="<?php echo $current === 'categories.php' ? 'active' : ''; ?>"><i class="fa-solid fa-tags"></i> Categories</a>
    <a href="menu_items.php" class="<?php echo $current === 'menu_items.php' ? 'active' : ''; ?>"><i class="fa-solid fa-bowl-food"></i> Menu Items</a>
    <a href="orders.php" class="<?php echo $current === 'orders.php' ? 'active' : ''; ?>"><i class="fa-solid fa-receipt"></i> Orders</a>
    <a href="reservations.php" class="<?php echo $current === 'reservations.php' ? 'active' : ''; ?>"><i class="fa-solid fa-calendar-check"></i> Reservations</a>
    <a href="users.php" class="<?php echo $current === 'users.php' ? 'active' : ''; ?>"><i class="fa-solid fa-users"></i> Users</a>
    <a href="reviews.php" class="<?php echo $current === 'reviews.php' ? 'active' : ''; ?>"><i class="fa-solid fa-star"></i> Reviews</a>
    <a href="../index.php"><i class="fa-solid fa-arrow-up-right-from-square"></i> View Site</a>
    <a href="../logout.php" class="confirm-logout"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
  </aside>
  <main class="main-content">
<?php $admin_flash = admin_take_flash(); if ($admin_flash): ?>
    <div class="alert alert-<?php echo $admin_flash['type']; ?> admin-flash" role="status">
        <i class="fa-solid <?php echo $admin_flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation'; ?>"></i>
        <span><?php echo htmlspecialchars($admin_flash['message']); ?></span>
        <button type="button" class="admin-flash-x" aria-label="Dismiss"><i class="fa-solid fa-xmark"></i></button>
    </div>
<?php endif; ?>
