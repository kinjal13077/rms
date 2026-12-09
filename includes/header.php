<?php
require_once __DIR__ . '/session.php';
$cart_count = isset($_SESSION['cart']) ? array_sum(array_column($_SESSION['cart'], 'quantity')) : 0;
$base = isset($base) ? $base : '';
$current = basename($_SERVER['PHP_SELF']);
function navActive($file, $current) { return $current === $file ? 'active' : ''; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo isset($page_title) ? $page_title . ' - Tasty Bites' : 'Tasty Bites Restaurant'; ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="icon" type="image/svg+xml" href="<?php echo $base; ?>assets/img/favicon.svg">
<link rel="stylesheet" href="<?php echo $base; ?>assets/css/style.css<?php echo asset_v('assets/css/style.css'); ?>">
<link rel="stylesheet" href="<?php echo $base; ?>assets/css/theme.css<?php echo asset_v('assets/css/theme.css'); ?>">
<link rel="stylesheet" href="<?php echo $base; ?>assets/css/pages.css<?php echo asset_v('assets/css/pages.css'); ?>">
<link rel="stylesheet" href="<?php echo $base; ?>assets/css/assistant.css<?php echo asset_v('assets/css/assistant.css'); ?>">
<script src="<?php echo $base; ?>assets/js/logout-modal.js<?php echo asset_v('assets/js/logout-modal.js'); ?>" defer></script>
<script src="<?php echo $base; ?>assets/js/pages.js<?php echo asset_v('assets/js/pages.js'); ?>" defer></script>
<script src="<?php echo $base; ?>assets/js/favicon-animate.js<?php echo asset_v('assets/js/favicon-animate.js'); ?>" defer></script>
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
<div class="site-wrap">
<nav class="navbar">
  <div class="container nav-inner">
    <a href="<?php echo $base; ?>index.php" class="logo"><i class="fa-solid fa-utensils"></i> Tasty Bites</a>
    <button class="nav-toggle" aria-label="Toggle navigation"><span></span><span></span><span></span></button>
    <ul class="nav-links">
      <li><a href="<?php echo $base; ?>index.php" class="<?php echo navActive('index.php', $current); ?>"><i class="fa-solid fa-house"></i> Home</a></li>
      <li><a href="<?php echo $base; ?>menu.php" class="<?php echo navActive('menu.php', $current); ?>"><i class="fa-solid fa-bowl-food"></i> Menu</a></li>
      <li><a href="<?php echo $base; ?>reservation.php" class="<?php echo navActive('reservation.php', $current); ?>"><i class="fa-solid fa-calendar-check"></i> Reservation</a></li>
      <?php if (isLoggedIn()): ?>
        <li><a href="<?php echo $base; ?>cart.php" class="<?php echo navActive('cart.php', $current); ?>"><i class="fa-solid fa-cart-shopping"></i> Cart <span class="badge" id="navCartCount"><?php echo $cart_count; ?></span></a></li>
        <li><a href="<?php echo $base; ?>my_orders.php" class="<?php echo navActive('my_orders.php', $current); ?>"><i class="fa-solid fa-receipt"></i> My Orders</a></li>
        <?php if (isAdmin()): ?>
          <li><a href="<?php echo $base; ?>admin/dashboard.php"><i class="fa-solid fa-gauge"></i> Admin Panel</a></li>
        <?php endif; ?>
        <li><a href="<?php echo $base; ?>profile.php" class="<?php echo navActive('profile.php', $current); ?>"><i class="fa-solid fa-user"></i> <?php echo htmlspecialchars($_SESSION['full_name']); ?></a></li>
        <li><a href="<?php echo $base; ?>logout.php" class="confirm-logout"><i class="fa-solid fa-right-from-bracket"></i> Logout</a></li>
      <?php else: ?>
        <li><a href="<?php echo $base; ?>login.php" class="<?php echo navActive('login.php', $current); ?>"><i class="fa-solid fa-right-to-bracket"></i> Login</a></li>
        <li><a href="<?php echo $base; ?>register.php" class="<?php echo navActive('register.php', $current); ?>"><i class="fa-solid fa-user-plus"></i> Register</a></li>
      <?php endif; ?>
    </ul>
  </div>
</nav>
