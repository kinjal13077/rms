<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';
requireLogin();

// Remove item
if (isset($_GET['remove'])) {
    $remove_id = (int) $_GET['remove'];
    unset($_SESSION['cart'][$remove_id]);
    header("Location: cart.php?removed=1");
    exit();
}

$page_title = "Your Cart";
include 'includes/header.php';

$cart = $_SESSION['cart'] ?? [];
$total = 0;
$total_qty = 0;
foreach ($cart as $item) {
    $total += $item['price'] * $item['quantity'];
    $total_qty += $item['quantity'];
}
$delivery_fee = $total > 0 && $total < 300 ? 40 : 0;
$grand_total = $total + $delivery_fee;
?>

<section class="section">
    <div class="container">
        <h2 class="section-title"><i class="fa-solid fa-cart-shopping"></i> Your Cart</h2>
        <p class="section-subtitle"><?php echo $total_qty; ?> item(s) in your cart</p>

        <?php if (empty($cart)): ?>
            <div class="empty-state reveal">
                <i class="fa-solid fa-cart-shopping"></i>
                <h3>Your cart is empty</h3>
                <p>Looks like you haven't added anything yet. Explore our menu and find something tasty!</p>
                <a href="menu.php" class="btn"><i class="fa-solid fa-bowl-food"></i> Browse Menu</a>
            </div>
        <?php else: ?>
            <div class="cart-layout">
                <div class="cart-items-col">
                    <?php foreach ($cart as $item): ?>
                        <?php $subtotal = $item['price'] * $item['quantity']; ?>
                        <div class="cart-item reveal" data-item-id="<?php echo $item['item_id']; ?>" data-price="<?php echo $item['price']; ?>">
                            <img loading="lazy" decoding="async" src="<?php echo htmlspecialchars(itemImageUrl($item['image'])); ?>" alt="<?php echo htmlspecialchars($item['item_name']); ?>" onerror="this.onerror=null;this.src='assets/img/placeholder.svg'">
                            <div class="cart-item-info">
                                <strong><?php echo htmlspecialchars($item['item_name']); ?></strong>
                                <span class="cart-item-price">₹<?php echo number_format($item['price'], 2); ?> each</span>
                            </div>
                            <div>
                                <div class="qty-stepper">
                                    <button type="button" class="qty-btn qty-minus"><i class="fa-solid fa-minus"></i></button>
                                    <input type="number" class="qty-input" value="<?php echo $item['quantity']; ?>" min="1" max="<?php echo CART_MAX_QTY; ?>">
                                    <button type="button" class="qty-btn qty-plus"><i class="fa-solid fa-plus"></i></button>
                                </div>
                                <span class="qty-limit-note"<?php echo $item['quantity'] >= CART_MAX_QTY ? '' : ' style="visibility:hidden;"'; ?>>Max <?php echo CART_MAX_QTY; ?> per item</span>
                            </div>
                            <div class="cart-item-subtotal">₹<?php echo number_format($subtotal, 2); ?></div>
                            <a href="cart.php?remove=<?php echo $item['item_id']; ?>" class="cart-remove confirm-delete" title="Remove item"><i class="fa-solid fa-trash"></i></a>
                        </div>
                    <?php endforeach; ?>
                </div>

                <aside class="order-summary reveal">
                    <h3><i class="fa-solid fa-receipt"></i> Order Summary</h3>
                    <div class="summary-row"><span>Subtotal (<span id="summaryItemCount"><?php echo $total_qty; ?></span> items)</span><span>₹<span id="summarySubtotal"><?php echo number_format($total, 2); ?></span></span></div>
                    <div class="summary-row">
                        <span>Delivery Fee</span>
                        <span id="summaryDelivery"><?php echo $delivery_fee > 0 ? '₹' . number_format($delivery_fee, 2) : 'FREE'; ?></span>
                    </div>
                    <p class="summary-hint" id="summaryHint" style="<?php echo $delivery_fee > 0 ? '' : 'color:var(--success);'; ?>">
                        <?php if ($delivery_fee > 0): ?>
                            <i class="fa-solid fa-circle-info"></i> Add ₹<span id="freeDeliveryRemaining"><?php echo number_format(300 - $total, 2); ?></span> more for free delivery
                        <?php else: ?>
                            <i class="fa-solid fa-circle-check"></i> You've unlocked free delivery!
                        <?php endif; ?>
                    </p>
                    <div class="summary-row summary-total"><span>Total</span><span>₹<span id="summaryTotal"><?php echo number_format($grand_total, 2); ?></span></span></div>
                    <a href="checkout.php" class="btn btn-success" style="width:100%; justify-content:center; margin-top:14px;"><i class="fa-solid fa-lock"></i> Proceed to Checkout</a>
                    <a href="menu.php" class="btn btn-outline" style="width:100%; justify-content:center; margin-top:10px; background:transparent; border-color:var(--border); color:var(--dark);"><i class="fa-solid fa-arrow-left"></i> Continue Shopping</a>
                    <div class="summary-badges">
                        <span><i class="fa-solid fa-shield-halved"></i> Secure Checkout</span>
                        <span><i class="fa-solid fa-truck-fast"></i> Fast Delivery</span>
                    </div>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if (isset($_GET['removed'])): ?>
    <div data-toast="Item removed from cart."></div>
<?php endif; ?>

<script>
function recalcCartTotals() {
    let subtotal = 0;
    let totalQty = 0;
    document.querySelectorAll('.cart-item').forEach(function (row) {
        const price = parseFloat(row.dataset.price);
        const qty = parseInt(row.querySelector('.qty-input').value, 10) || 1;
        const rowSubtotal = price * qty;
        row.querySelector('.cart-item-subtotal').textContent = '₹' + rowSubtotal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        subtotal += rowSubtotal;
        totalQty += qty;
    });

    const deliveryFee = (subtotal > 0 && subtotal < 300) ? 40 : 0;
    const grandTotal = subtotal + deliveryFee;

    const navCartCount = document.getElementById('navCartCount');
    if (navCartCount) navCartCount.textContent = totalQty;

    document.getElementById('summaryItemCount').textContent = totalQty;
    document.getElementById('summarySubtotal').textContent = subtotal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    document.getElementById('summaryDelivery').textContent = deliveryFee > 0 ? '₹' + deliveryFee.toFixed(2) : 'FREE';
    document.getElementById('summaryTotal').textContent = grandTotal.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const hint = document.getElementById('summaryHint');
    if (deliveryFee > 0) {
        const remaining = (300 - subtotal).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        hint.style.color = '';
        hint.innerHTML = '<i class="fa-solid fa-circle-info"></i> Add ₹' + remaining + ' more for free delivery';
    } else {
        hint.style.color = 'var(--success)';
        hint.innerHTML = '<i class="fa-solid fa-circle-check"></i> You\'ve unlocked free delivery!';
    }
}

let syncTimers = {};
function syncQuantity(itemId, qty) {
    clearTimeout(syncTimers[itemId]);
    syncTimers[itemId] = setTimeout(function () {
        const formData = new URLSearchParams();
        formData.set('item_id', itemId);
        formData.set('quantity', qty);
        fetch('cart_update.php', { method: 'POST', body: formData })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data && data.success) {
                    const navCartCount = document.getElementById('navCartCount');
                    if (navCartCount) navCartCount.textContent = data.total_qty;
                }
            });
    }, 400);
}

const CART_MAX_QTY = <?php echo CART_MAX_QTY; ?>;

document.querySelectorAll('.cart-item').forEach(function (row) {
    const itemId = row.dataset.itemId;
    const input = row.querySelector('.qty-input');
    const limitNote = row.querySelector('.qty-limit-note');

    function updateQty(newQty, showLimitToast) {
        let capped = false;
        if (newQty > CART_MAX_QTY) {
            newQty = CART_MAX_QTY;
            capped = true;
        }
        newQty = Math.max(1, newQty);
        input.value = newQty;
        if (limitNote) {
            limitNote.style.visibility = newQty >= CART_MAX_QTY ? 'visible' : 'hidden';
        }
        recalcCartTotals();
        syncQuantity(itemId, newQty);
        if (capped && showLimitToast) {
            showToast('Maximum quantity (' + CART_MAX_QTY + ') reached for this item.', 'warn');
        }
    }

    row.querySelector('.qty-minus').addEventListener('click', function () {
        updateQty((parseInt(input.value, 10) || 1) - 1, false);
    });
    row.querySelector('.qty-plus').addEventListener('click', function () {
        updateQty((parseInt(input.value, 10) || 1) + 1, true);
    });
    input.addEventListener('input', function () {
        updateQty(parseInt(input.value, 10) || 1, true);
    });
});
</script>

<?php include 'includes/footer.php'; ?>
