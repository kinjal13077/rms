<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';
requireLogin();

$page_title = "My Orders";
include 'includes/header.php';

$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY order_date DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$orders = $stmt->get_result();

$reviewed_orders = [];
$rev_res = $conn->query("SELECT order_id FROM reviews WHERE user_id = " . (int)$user_id);
while ($rr = $rev_res->fetch_assoc()) { $reviewed_orders[$rr['order_id']] = true; }
?>

<section class="section">
    <div class="container">
        <h2 class="section-title">My Orders</h2>

        <?php if ($orders->num_rows === 0): ?>
            <p style="text-align:center;">You haven't placed any orders yet. <a href="menu.php">Order Now</a></p>
        <?php else: ?>
            <div class="table-wrapper">
                <table>
                    <tr>
                        <th>Order ID</th>
                        <th>Date</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Items</th>
                        <th>Review</th>
                    </tr>
                    <?php while ($order = $orders->fetch_assoc()): ?>
                        <tr>
                            <td>#<?php echo $order['order_id']; ?></td>
                            <td><?php echo date('d M Y, h:i A', strtotime($order['order_date'])); ?></td>
                            <td>₹<?php echo number_format($order['total_amount'], 2); ?></td>
                            <td><span class="status-pill status-<?php echo $order['payment_method']; ?>"><?php echo ucfirst($order['payment_method']); ?></span> <span class="status-pill status-<?php echo $order['payment_status']; ?>"><?php echo ucfirst($order['payment_status']); ?></span></td>
                            <td><span class="status-pill status-<?php echo $order['order_status']; ?>"><?php echo ucfirst($order['order_status']); ?></span></td>
                            <td>
                                <?php
                                $item_stmt = $conn->prepare("SELECT mi.item_name, oi.quantity FROM order_items oi JOIN menu_items mi ON oi.item_id = mi.item_id WHERE oi.order_id = ?");
                                $item_stmt->bind_param("i", $order['order_id']);
                                $item_stmt->execute();
                                $items_res = $item_stmt->get_result();
                                $names = [];
                                while ($it = $items_res->fetch_assoc()) {
                                    $names[] = htmlspecialchars($it['item_name']) . ' x' . $it['quantity'];
                                }
                                echo implode(', ', $names);
                                $item_stmt->close();
                                ?>
                            </td>
                            <td>
                                <?php if (isset($reviewed_orders[$order['order_id']])): ?>
                                    <a href="order_success.php?order_id=<?php echo $order['order_id']; ?>" class="btn btn-sm"><i class="fa-solid fa-pen"></i> Edit Review</a>
                                <?php else: ?>
                                    <a href="order_success.php?order_id=<?php echo $order['order_id']; ?>" class="btn btn-sm btn-success"><i class="fa-solid fa-star"></i> Leave Review</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
