<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';
requireLogin();

$page_title = "My Orders";
include 'includes/header.php';

$user_id = (int) $_SESSION['user_id'];

$stmt = $conn->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY order_date DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// All items for this user's orders in one query (no query per order)
$items_by_order = [];
$stmt = $conn->prepare("SELECT oi.order_id, oi.quantity, oi.price, mi.item_name, mi.image
                        FROM order_items oi
                        JOIN orders o ON o.order_id = oi.order_id
                        JOIN menu_items mi ON mi.item_id = oi.item_id
                        WHERE o.user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) { $items_by_order[$row['order_id']][] = $row; }
$stmt->close();

$reviewed_orders = [];
$stmt = $conn->prepare("SELECT order_id FROM reviews WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($rr = $res->fetch_assoc()) { $reviewed_orders[$rr['order_id']] = true; }
$stmt->close();

$active_states = ['pending', 'preparing', 'ready'];
$count = ['all' => count($orders), 'active' => 0, 'delivered' => 0, 'cancelled' => 0];
$spent = 0;
foreach ($orders as $o) {
    if (in_array($o['order_status'], $active_states, true)) $count['active']++;
    if ($o['order_status'] === 'delivered') $count['delivered']++;
    if ($o['order_status'] === 'cancelled') $count['cancelled']++;
    if ($o['order_status'] !== 'cancelled') $spent += $o['total_amount'];
}

$steps = [
    'pending'   => ['Placed', 'fa-receipt'],
    'preparing' => ['Preparing', 'fa-fire-burner'],
    'ready'     => ['Ready', 'fa-bell-concierge'],
    'delivered' => ['Delivered', 'fa-circle-check'],
];
$step_keys = array_keys($steps);
$status_icon = ['pending' => 'fa-clock', 'preparing' => 'fa-fire-burner', 'ready' => 'fa-bell-concierge', 'delivered' => 'fa-circle-check', 'cancelled' => 'fa-circle-xmark'];
?>

<section class="page-hero">
    <div class="container">
        <div class="crumbs"><a href="index.php">Home</a> <i class="fa-solid fa-chevron-right" style="font-size:.6rem;"></i> My Orders</div>
        <h1><span class="hero-ic"><i class="fa-solid fa-receipt"></i></span> My Orders</h1>
        <p>Track live orders, see what you've enjoyed before, and share your feedback.</p>
    </div>
</section>

<section class="page-body">
    <div class="container">
        <?php if (empty($orders)): ?>
            <div class="glass-card empty-modern">
                <div class="empty-art"><i class="fa-solid fa-bowl-food"></i></div>
                <h3>No orders yet</h3>
                <p>Your order history will show up here. Hungry? Our chefs are ready when you are.</p>
                <a href="menu.php" class="btn pill-btn"><i class="fa-solid fa-utensils"></i> Explore the Menu</a>
            </div>
        <?php else: ?>
            <div class="orders-summary">
                <div class="glass-card mini-stat"><div class="ic ic-orange"><i class="fa-solid fa-receipt"></i></div><div><strong><?php echo $count['all']; ?></strong><span>Total orders</span></div></div>
                <div class="glass-card mini-stat"><div class="ic ic-blue"><i class="fa-solid fa-motorcycle"></i></div><div><strong><?php echo $count['active']; ?></strong><span>In progress</span></div></div>
                <div class="glass-card mini-stat"><div class="ic ic-green"><i class="fa-solid fa-circle-check"></i></div><div><strong><?php echo $count['delivered']; ?></strong><span>Delivered</span></div></div>
                <div class="glass-card mini-stat"><div class="ic ic-yellow"><i class="fa-solid fa-indian-rupee-sign"></i></div><div><strong>₹<?php echo number_format($spent, 0); ?></strong><span>Total spent</span></div></div>
            </div>

            <div class="order-tabs" role="tablist">
                <button type="button" class="order-tab active" data-filter="all">All<span class="count"><?php echo $count['all']; ?></span></button>
                <button type="button" class="order-tab" data-filter="active">Active<span class="count"><?php echo $count['active']; ?></span></button>
                <button type="button" class="order-tab" data-filter="delivered">Delivered<span class="count"><?php echo $count['delivered']; ?></span></button>
                <button type="button" class="order-tab" data-filter="cancelled">Cancelled<span class="count"><?php echo $count['cancelled']; ?></span></button>
            </div>

            <div class="order-list">
                <?php foreach ($orders as $order):
                    $st = $order['order_status'];
                    $group = in_array($st, $active_states, true) ? 'active' : $st;
                    $cur = array_search($st, $step_keys, true);
                    $items = $items_by_order[$order['order_id']] ?? [];
                ?>
                <article class="glass-card order-card reveal" data-group="<?php echo $group; ?>">
                    <div class="order-head">
                        <div>
                            <h3>Order #<?php echo $order['order_id']; ?></h3>
                            <div class="meta"><i class="fa-regular fa-calendar"></i><?php echo date('d M Y, h:i A', strtotime($order['order_date'])); ?> · <?php echo count($items); ?> item<?php echo count($items) === 1 ? '' : 's'; ?></div>
                        </div>
                        <span class="status-badge sb-<?php echo $st; ?><?php echo $group === 'active' ? ' live' : ''; ?>">
                            <span class="dot"></span><?php echo ucfirst($st); ?>
                        </span>
                    </div>

                    <?php if ($st === 'cancelled'): ?>
                        <div class="cancel-note"><i class="fa-solid fa-circle-xmark"></i> This order was cancelled. If you were charged, the amount will be refunded.</div>
                    <?php else: ?>
                        <div class="tracker">
                            <?php foreach ($steps as $k => $s):
                                $i = array_search($k, $step_keys, true);
                                $cls = $i <= $cur ? 'done' : '';
                                if ($i === $cur && $st !== 'delivered') $cls .= ' current';
                            ?>
                                <div class="step <?php echo $cls; ?>"><div class="node"><i class="fa-solid <?php echo $s[1]; ?>"></i></div><span><?php echo $s[0]; ?></span></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="order-items">
                        <?php foreach ($items as $it): ?>
                            <div class="oi">
                                <img loading="lazy" decoding="async" src="<?php echo htmlspecialchars(itemImageUrl($it['image'])); ?>" alt="" onerror="this.onerror=null;this.src='assets/img/placeholder.svg'">
                                <div><div class="n"><?php echo htmlspecialchars($it['item_name']); ?></div><div class="q">Qty <?php echo (int)$it['quantity']; ?> · ₹<?php echo number_format($it['price'], 0); ?></div></div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="order-foot">
                        <div class="chips">
                            <span class="chip"><i class="fa-solid <?php echo $order['payment_method'] === 'cash' ? 'fa-money-bill-wave' : ($order['payment_method'] === 'card' ? 'fa-credit-card' : 'fa-mobile-screen'); ?>"></i><?php echo ucfirst($order['payment_method']); ?></span>
                            <span class="chip <?php echo $order['payment_status']; ?>"><i class="fa-solid <?php echo $order['payment_status'] === 'paid' ? 'fa-check' : 'fa-hourglass-half'; ?>"></i><?php echo ucfirst($order['payment_status']); ?></span>
                        </div>
                        <div class="order-actions">
                            <div class="total">Total<strong>₹<?php echo number_format($order['total_amount'], 2); ?></strong></div>
                        </div>
                        <div class="order-actions">
                            <?php if ($st !== 'cancelled'): ?>
                                <?php if (isset($reviewed_orders[$order['order_id']])): ?>
                                    <a href="order_success.php?order_id=<?php echo $order['order_id']; ?>" class="btn-ghost"><i class="fa-solid fa-pen"></i> Edit Review</a>
                                <?php else: ?>
                                    <a href="order_success.php?order_id=<?php echo $order['order_id']; ?>" class="btn btn-sm pill-btn"><i class="fa-solid fa-star"></i> Rate Order</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
                <?php endforeach; ?>
                <div class="glass-card order-empty-filter"><i class="fa-regular fa-folder-open"></i> No orders in this list.</div>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
document.querySelectorAll('.order-tab').forEach(function (tab) {
    tab.addEventListener('click', function () {
        document.querySelectorAll('.order-tab').forEach(function (t) { t.classList.remove('active'); });
        tab.classList.add('active');
        var f = tab.dataset.filter, shown = 0;
        document.querySelectorAll('.order-card').forEach(function (card) {
            var show = f === 'all' || card.dataset.group === f;
            card.style.display = show ? '' : 'none';
            if (show) { shown++; card.classList.add('visible'); }
        });
        document.querySelector('.order-empty-filter').style.display = shown ? 'none' : 'block';
    });
});
</script>

<?php include 'includes/footer.php'; ?>
