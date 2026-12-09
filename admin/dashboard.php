<?php
$page_title = "Dashboard";
include 'admin_header.php';

$total_orders = $conn->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()['c'];
$total_revenue = $conn->query("SELECT SUM(total_amount) AS s FROM orders WHERE payment_status='paid'")->fetch_assoc()['s'] ?? 0;
$total_users = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role='customer'")->fetch_assoc()['c'];
$total_items = $conn->query("SELECT COUNT(*) AS c FROM menu_items")->fetch_assoc()['c'];
$pending_orders = $conn->query("SELECT COUNT(*) AS c FROM orders WHERE order_status='pending'")->fetch_assoc()['c'];
$pending_reservations = $conn->query("SELECT COUNT(*) AS c FROM reservations WHERE status='pending'")->fetch_assoc()['c'];
$review_summary = $conn->query("SELECT COUNT(*) AS c, COALESCE(AVG(rating),0) AS avg_r FROM reviews")->fetch_assoc();
?>

<h2 class="section-title" style="text-align:left;">Admin Dashboard</h2>

<div class="stat-cards">
    <div class="stat-card"><i class="fa-solid fa-receipt"></i><h2><?php echo $total_orders; ?></h2><p>Total Orders</p></div>
    <div class="stat-card"><i class="fa-solid fa-indian-rupee-sign"></i><h2>₹<?php echo number_format($total_revenue, 2); ?></h2><p>Total Revenue</p></div>
    <div class="stat-card"><i class="fa-solid fa-users"></i><h2><?php echo $total_users; ?></h2><p>Registered Customers</p></div>
    <div class="stat-card"><i class="fa-solid fa-bowl-food"></i><h2><?php echo $total_items; ?></h2><p>Menu Items</p></div>
    <div class="stat-card"><i class="fa-solid fa-clock"></i><h2><?php echo $pending_orders; ?></h2><p>Pending Orders</p></div>
    <div class="stat-card"><i class="fa-solid fa-calendar-check"></i><h2><?php echo $pending_reservations; ?></h2><p>Pending Reservations</p></div>
    <a href="reviews.php" class="stat-card" style="text-decoration:none; color:inherit;">
        <i class="fa-solid fa-star"></i><h2><?php echo number_format($review_summary['avg_r'], 1); ?></h2><p><?php echo $review_summary['c']; ?> Reviews &middot; View All</p>
    </a>
</div>

<h3 style="margin-bottom:14px;">Recent Orders</h3>
<div class="table-wrapper">
    <table>
        <tr><th>Order ID</th><th>Customer</th><th>Total</th><th>Status</th><th>Date</th></tr>
        <?php
        $recent = $conn->query("SELECT o.*, u.full_name FROM orders o JOIN users u ON o.user_id = u.user_id ORDER BY o.order_date DESC LIMIT 8");
        while ($r = $recent->fetch_assoc()):
        ?>
        <tr>
            <td>#<?php echo $r['order_id']; ?></td>
            <td><?php echo htmlspecialchars($r['full_name']); ?></td>
            <td>₹<?php echo number_format($r['total_amount'], 2); ?></td>
            <td><span class="status-pill status-<?php echo $r['order_status']; ?>"><?php echo ucfirst($r['order_status']); ?></span></td>
            <td><?php echo date('d M Y', strtotime($r['order_date'])); ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php include 'admin_footer.php'; ?>
