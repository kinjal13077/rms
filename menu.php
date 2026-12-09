<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';

// Add to cart
if (isset($_POST['add_to_cart'])) {
    requireLogin();
    $item_id = (int) $_POST['item_id'];

    $stmt = $conn->prepare("SELECT item_id, item_name, price, image FROM menu_items WHERE item_id = ? AND availability='available'");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $item = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $limit_hit = false;
    if ($item) {
        if (!isset($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
        if (isset($_SESSION['cart'][$item_id])) {
            if ($_SESSION['cart'][$item_id]['quantity'] < CART_MAX_QTY) {
                $_SESSION['cart'][$item_id]['quantity'] += 1;
            } else {
                $limit_hit = true;
            }
        } else {
            $_SESSION['cart'][$item_id] = [
                'item_id' => $item['item_id'],
                'item_name' => $item['item_name'],
                'price' => $item['price'],
                'image' => $item['image'],
                'quantity' => 1
            ];
        }
    }
    $redirect = "menu.php";
    $params = [];
    if (isset($_GET['category'])) { $params['category'] = (int) $_GET['category']; }
    if ($item && $limit_hit) {
        $params['limit'] = $item['item_name'];
    } elseif ($item) {
        $params['added'] = $item['item_name'];
    }
    if (($_POST['return'] ?? '') === 'cart') { $redirect = "cart.php"; unset($params['category']); }
    if (!empty($params)) { $redirect .= '?' . http_build_query($params); }
    header("Location: " . $redirect);
    exit();
}

$page_title = "Menu";
include 'includes/header.php';

$categories = $conn->query("SELECT * FROM categories ORDER BY category_name");
$selected_category = isset($_GET['category']) ? (int) $_GET['category'] : 0;

if ($selected_category > 0) {
    $stmt = $conn->prepare("SELECT * FROM menu_items WHERE availability='available' AND category_id = ? ORDER BY item_name");
    $stmt->bind_param("i", $selected_category);
    $stmt->execute();
    $items = $stmt->get_result();
} else {
    $items = $conn->query("SELECT * FROM menu_items WHERE availability='available' ORDER BY category_id, item_name");
}
?>

<section class="section">
    <div class="container">
        <h2 class="section-title">Our Menu</h2>
        <p class="section-subtitle">Freshly prepared dishes, made with love</p>

        <div class="search-box">
            <input type="text" id="menuSearch" placeholder="Search for dishes, e.g. Paneer, Biryani, Coffee...">
            <i class="fa-solid fa-magnifying-glass"></i>
        </div>

        <div class="category-filter">
            <a href="menu.php" class="<?php echo $selected_category === 0 ? 'active' : ''; ?>">All</a>
            <?php while ($cat = $categories->fetch_assoc()): ?>
                <a href="menu.php?category=<?php echo $cat['category_id']; ?>"
                   class="<?php echo $selected_category === (int)$cat['category_id'] ? 'active' : ''; ?>">
                   <?php echo htmlspecialchars($cat['category_name']); ?>
                </a>
            <?php endwhile; ?>
        </div>

        <div class="menu-grid">
            <?php while ($item = $items->fetch_assoc()): ?>
                <div class="card" data-name="<?php echo htmlspecialchars($item['item_name']); ?>">
                    <div class="img-wrap">
                        <img class="lazy-img" loading="lazy" decoding="async" width="480" height="300" src="<?php echo htmlspecialchars(itemImageUrl($item['image'])); ?>" alt="<?php echo htmlspecialchars($item['item_name']); ?>" onerror="this.onerror=null;this.src='assets/img/placeholder.svg'">
                    </div>
                    <div class="card-body">
                        <h3><?php echo htmlspecialchars($item['item_name']); ?></h3>
                        <p><?php echo htmlspecialchars($item['description']); ?></p>
                        <div class="price">₹<?php echo number_format($item['price'], 2); ?></div>
                        <form method="POST">
                            <input type="hidden" name="item_id" value="<?php echo $item['item_id']; ?>">
                            <button type="submit" name="add_to_cart" class="btn btn-sm"><i class="fa-solid fa-cart-plus"></i> Add to Cart</button>
                        </form>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
        <p class="no-results"><i class="fa-solid fa-circle-xmark"></i> No dishes match your search.</p>
    </div>
</section>

<?php if (isset($_GET['added'])): ?>
    <div data-toast="<?php echo htmlspecialchars($_GET['added']); ?> added to cart!"></div>
<?php elseif (isset($_GET['limit'])): ?>
    <div data-toast="Maximum quantity (<?php echo CART_MAX_QTY; ?>) reached for <?php echo htmlspecialchars($_GET['limit']); ?>." data-toast-type="warn"></div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
