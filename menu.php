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
    // AJAX add (no page reload): reply with JSON for the quick-add buttons
    if (($_POST['ajax'] ?? '') === '1') {
        header('Content-Type: application/json');
        $qty = 0; $sum = 0;
        foreach ($_SESSION['cart'] ?? [] as $c) { $qty += $c['quantity']; $sum += $c['quantity'] * $c['price']; }
        echo json_encode([
            'success'   => (bool) $item,
            'limit_hit' => $limit_hit,
            'name'      => $item['item_name'] ?? '',
            'total_qty' => $qty,
            'total'     => round($sum, 2),
            'max'       => CART_MAX_QTY,
        ]);
        exit();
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
    if (($_POST['return'] ?? '') === 'home') { $redirect = "index.php"; unset($params['category']); }
    if (!empty($params)) { $redirect .= '?' . http_build_query($params); }
    header("Location: " . $redirect);
    exit();
}

$page_title = "Menu";
include 'includes/header.php';

$category_icons = [
    'Starters' => 'fa-pepper-hot', 'Main Course' => 'fa-drumstick-bite', 'Desserts' => 'fa-ice-cream',
    'Beverages' => 'fa-mug-hot', 'Soups' => 'fa-bowl-rice', 'Breads' => 'fa-bread-slice',
    'South Indian' => 'fa-utensils', 'Pizza & Pasta' => 'fa-pizza-slice',
];

$categories = $conn->query("SELECT c.category_id, c.category_name, COUNT(mi.item_id) AS n
                            FROM categories c LEFT JOIN menu_items mi ON mi.category_id = c.category_id AND mi.availability = 'available'
                            GROUP BY c.category_id ORDER BY c.category_name")->fetch_all(MYSQLI_ASSOC);
$selected_category = isset($_GET['category']) ? (int) $_GET['category'] : 0;

$sql = "SELECT mi.*, c.category_name, COALESCE(s.sold, 0) AS sold
        FROM menu_items mi
        JOIN categories c ON c.category_id = mi.category_id
        LEFT JOIN (SELECT item_id, SUM(quantity) AS sold FROM order_items GROUP BY item_id) s ON s.item_id = mi.item_id
        WHERE mi.availability = 'available'" . ($selected_category > 0 ? " AND mi.category_id = ?" : "") . "
        ORDER BY sold DESC, mi.item_name";
$stmt = $conn->prepare($sql);
if ($selected_category > 0) $stmt->bind_param("i", $selected_category);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Top 5 sellers across the whole menu get a "Bestseller" badge
$best = [];
$r = $conn->query("SELECT item_id FROM order_items GROUP BY item_id ORDER BY SUM(quantity) DESC LIMIT 5");
while ($row = $r->fetch_assoc()) $best[(int)$row['item_id']] = true;

$total_count = array_sum(array_column($categories, 'n'));
$active_name = 'All dishes';
foreach ($categories as $c) if ((int)$c['category_id'] === $selected_category) $active_name = $c['category_name'];

$cart_total = 0;
foreach ($_SESSION['cart'] ?? [] as $c) $cart_total += $c['quantity'] * $c['price'];
?>

<section class="page-hero menu-hero">
    <div class="container">
        <div class="crumbs"><a href="index.php">Home</a> <i class="fa-solid fa-chevron-right" style="font-size:.6rem;"></i> Menu</div>
        <h1><span class="hero-ic"><i class="fa-solid fa-bowl-food"></i></span> Our Menu</h1>
        <p>Freshly prepared every day. <?php echo $total_count; ?> dishes across <?php echo count($categories); ?> categories.</p>
        <div class="hero-search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="search" id="menuSearch" placeholder="Search dishes, e.g. Paneer, Biryani, Coffee…" autocomplete="off" aria-label="Search dishes">
            <kbd>/</kbd>
        </div>
    </div>
</section>

<div class="cat-bar">
    <div class="container">
        <div class="cat-scroll">
            <a href="menu.php" class="cat-chip <?php echo $selected_category === 0 ? 'active' : ''; ?>"><i class="fa-solid fa-border-all"></i> All <span><?php echo $total_count; ?></span></a>
            <?php foreach ($categories as $cat): ?>
                <a href="menu.php?category=<?php echo (int)$cat['category_id']; ?>" class="cat-chip <?php echo $selected_category === (int)$cat['category_id'] ? 'active' : ''; ?>">
                    <i class="fa-solid <?php echo $category_icons[$cat['category_name']] ?? 'fa-utensils'; ?>"></i>
                    <?php echo htmlspecialchars($cat['category_name']); ?> <span><?php echo (int)$cat['n']; ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<section class="menu-body">
    <div class="container">
        <div class="menu-toolbar">
            <div>
                <h2><?php echo htmlspecialchars($active_name); ?></h2>
                <span id="resultCount"><?php echo count($items); ?> dishes</span>
            </div>
            <label class="sort-select">
                <i class="fa-solid fa-arrow-down-wide-short"></i>
                <select id="menuSort" aria-label="Sort dishes">
                    <option value="popular">Most popular</option>
                    <option value="price-asc">Price: low to high</option>
                    <option value="price-desc">Price: high to low</option>
                    <option value="name">Name: A to Z</option>
                </select>
            </label>
        </div>

        <div class="dish-grid" id="dishGrid">
            <?php foreach ($items as $i => $item): ?>
                <article class="dish-card" data-name="<?php echo htmlspecialchars(strtolower($item['item_name'] . ' ' . $item['description'] . ' ' . $item['category_name'])); ?>" data-price="<?php echo (float)$item['price']; ?>" data-pop="<?php echo $i; ?>" data-title="<?php echo htmlspecialchars(strtolower($item['item_name'])); ?>">
                    <div class="dish-img">
                        <img class="lazy-img" loading="<?php echo $i < 8 ? 'eager' : 'lazy'; ?>" decoding="async" width="480" height="300" src="<?php echo htmlspecialchars(itemImageUrl($item['image'])); ?>" alt="<?php echo htmlspecialchars($item['item_name']); ?>" onerror="this.onerror=null;this.src='assets/img/placeholder.svg'">
                        <span class="dish-tag"><i class="fa-solid <?php echo $category_icons[$item['category_name']] ?? 'fa-utensils'; ?>"></i> <?php echo htmlspecialchars($item['category_name']); ?></span>
                        <?php if (isset($best[(int)$item['item_id']])): ?><span class="best-tag"><i class="fa-solid fa-fire"></i> Bestseller</span><?php endif; ?>
                    </div>
                    <div class="dish-body">
                        <h3><?php echo htmlspecialchars($item['item_name']); ?></h3>
                        <p><?php echo htmlspecialchars($item['description']); ?></p>
                        <div class="dish-foot">
                            <span class="dish-price">₹<?php echo number_format($item['price'], 0); ?></span>
                            <form method="POST" class="quick-add-form">
                                <input type="hidden" name="item_id" value="<?php echo (int)$item['item_id']; ?>">
                                <input type="hidden" name="add_to_cart" value="1">
                                <button type="submit" class="add-btn"><i class="fa-solid fa-plus"></i><span>Add</span></button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <div class="glass-card empty-modern no-match" id="noMatch">
            <div class="empty-art"><i class="fa-solid fa-magnifying-glass"></i></div>
            <h3>No dishes found</h3>
            <p>Try a different word, or browse all categories.</p>
            <button type="button" class="btn pill-btn" id="clearSearch"><i class="fa-solid fa-rotate-left"></i> Clear search</button>
        </div>
    </div>
</section>

<?php if (isLoggedIn()): ?>
<a href="cart.php" class="cart-float <?php echo $cart_count > 0 ? 'show' : ''; ?>" id="cartFloat">
    <span class="cf-ic"><i class="fa-solid fa-bag-shopping"></i><b id="cfCount"><?php echo (int)$cart_count; ?></b></span>
    <span class="cf-txt"><small>Your cart</small><strong>₹<span id="cfTotal"><?php echo number_format($cart_total, 0); ?></span></strong></span>
    <span class="cf-go">View cart <i class="fa-solid fa-arrow-right"></i></span>
</a>
<?php endif; ?>

<?php if (isset($_GET['added'])): ?>
    <div data-toast="<?php echo htmlspecialchars($_GET['added']); ?> added to cart!"></div>
<?php elseif (isset($_GET['limit'])): ?>
    <div data-toast="Maximum quantity (<?php echo CART_MAX_QTY; ?>) reached for <?php echo htmlspecialchars($_GET['limit']); ?>." data-toast-type="warn"></div>
<?php endif; ?>

<script>
(function () {
    var grid = document.getElementById('dishGrid'), search = document.getElementById('menuSearch');
    var cards = Array.prototype.slice.call(grid.querySelectorAll('.dish-card'));
    var count = document.getElementById('resultCount'), noMatch = document.getElementById('noMatch');

    function filter() {
        var q = search.value.trim().toLowerCase(), shown = 0;
        cards.forEach(function (c) { var m = !q || c.dataset.name.indexOf(q) !== -1; c.style.display = m ? '' : 'none'; if (m) shown++; });
        count.textContent = shown + (shown === 1 ? ' dish' : ' dishes');
        noMatch.style.display = shown ? 'none' : 'block';
    }
    function sort() {
        var v = document.getElementById('menuSort').value;
        cards.sort(function (a, b) {
            if (v === 'price-asc') return a.dataset.price - b.dataset.price;
            if (v === 'price-desc') return b.dataset.price - a.dataset.price;
            if (v === 'name') return a.dataset.title.localeCompare(b.dataset.title);
            return a.dataset.pop - b.dataset.pop;
        }).forEach(function (c) { grid.appendChild(c); });
    }
    search.addEventListener('input', filter);
    document.getElementById('menuSort').addEventListener('change', sort);
    document.getElementById('clearSearch').addEventListener('click', function () { search.value = ''; filter(); search.focus(); });
    document.addEventListener('keydown', function (e) {
        if (e.key === '/' && document.activeElement !== search && !/input|textarea|select/i.test(document.activeElement.tagName)) { e.preventDefault(); search.focus(); }
    });
})();
</script>

<?php include 'includes/footer.php'; ?>
