<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';
requireLogin();

$cart = $_SESSION['cart'] ?? [];
if (empty($cart)) {
    header("Location: cart.php");
    exit();
}

$total = 0;
foreach ($cart as $item) {
    $total += $item['price'] * $item['quantity'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $payment_method = $_POST['payment_method'];
    $user_id = $_SESSION['user_id'];

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("INSERT INTO orders (user_id, total_amount, payment_method) VALUES (?, ?, ?)");
        $stmt->bind_param("ids", $user_id, $total, $payment_method);
        $stmt->execute();
        $order_id = $conn->insert_id;
        $stmt->close();

        $stmt2 = $conn->prepare("INSERT INTO order_items (order_id, item_id, quantity, price) VALUES (?, ?, ?, ?)");
        foreach ($cart as $item) {
            $stmt2->bind_param("iiid", $order_id, $item['item_id'], $item['quantity'], $item['price']);
            $stmt2->execute();
        }
        $stmt2->close();

        $conn->commit();
        unset($_SESSION['cart']);
        header("Location: order_success.php?order_id=" . $order_id);
        exit();
    } catch (Exception $e) {
        $conn->rollback();
        $error = "Failed to place order. Please try again.";
    }
}

$page_title = "Checkout";
include 'includes/header.php';
?>

<section class="section">
    <div class="container">
        <h2 class="section-title">Checkout</h2>

        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="form-wrapper">
            <h3 style="margin-bottom:16px;">Order Summary</h3>
            <?php foreach ($cart as $item): ?>
                <div class="cart-item">
                    <span><?php echo htmlspecialchars($item['item_name']); ?> x <?php echo $item['quantity']; ?></span>
                    <span>₹<?php echo number_format($item['price'] * $item['quantity'], 2); ?></span>
                </div>
            <?php endforeach; ?>
            <div class="cart-total">Total: ₹<?php echo number_format($total, 2); ?></div>

            <form method="POST" style="margin-top:20px;">
                <div class="form-group">
                    <label>Payment Method</label>
                    <select name="payment_method" required>
                        <option value="cash">Cash on Delivery</option>
                        <option value="card">Card</option>
                        <option value="online">Online Payment (UPI)</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-success" style="width:100%;">Place Order</button>
            </form>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
