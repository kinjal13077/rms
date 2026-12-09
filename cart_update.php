<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';
header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit();
}

$item_id = isset($_POST['item_id']) ? (int) $_POST['item_id'] : 0;
$qty = isset($_POST['quantity']) ? (int) $_POST['quantity'] : 0;

if ($qty < 1) {
    $qty = 1;
}
if ($qty > CART_MAX_QTY) {
    $qty = CART_MAX_QTY;
}

if ($item_id > 0 && isset($_SESSION['cart'][$item_id])) {
    $_SESSION['cart'][$item_id]['quantity'] = $qty;
}

$total = 0;
$total_qty = 0;
foreach ($_SESSION['cart'] ?? [] as $item) {
    $total += $item['price'] * $item['quantity'];
    $total_qty += $item['quantity'];
}
$delivery_fee = $total > 0 && $total < 300 ? 40 : 0;
$grand_total = $total + $delivery_fee;

echo json_encode([
    'success' => true,
    'quantity' => $qty,
    'max_qty' => CART_MAX_QTY,
    'subtotal' => number_format($total, 2),
    'total_qty' => $total_qty,
    'delivery_fee' => $delivery_fee,
    'grand_total' => number_format($grand_total, 2),
    'free_delivery_remaining' => $delivery_fee > 0 ? number_format(300 - $total, 2) : null,
]);
