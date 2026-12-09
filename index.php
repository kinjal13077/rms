<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';

$page_title = "Home";
include 'includes/header.php';

$category_icons = [
    'Starters' => 'fa-pepper-hot', 'Main Course' => 'fa-drumstick-bite', 'Desserts' => 'fa-ice-cream',
    'Beverages' => 'fa-mug-hot', 'Soups' => 'fa-bowl-rice', 'Breads' => 'fa-bread-slice',
    'South Indian' => 'fa-utensils', 'Pizza & Pasta' => 'fa-pizza-slice',
];

// Bestsellers by quantity ordered (falls back to newest when there are no orders yet)
$bestsellers = $conn->query("SELECT mi.*, c.category_name, COALESCE(s.sold, 0) AS sold
    FROM menu_items mi
    JOIN categories c ON c.category_id = mi.category_id
    LEFT JOIN (SELECT item_id, SUM(quantity) AS sold FROM order_items GROUP BY item_id) s ON s.item_id = mi.item_id
    WHERE mi.availability = 'available'
    ORDER BY sold DESC, mi.created_at DESC LIMIT 8")->fetch_all(MYSQLI_ASSOC);
$hero_dishes = array_slice($bestsellers, 0, 3);

// Categories with item count and a cover photo
$categories = $conn->query("SELECT c.category_id, c.category_name, COUNT(mi.item_id) AS item_count,
        (SELECT m2.image FROM menu_items m2 WHERE m2.category_id = c.category_id AND m2.availability = 'available' ORDER BY m2.item_id LIMIT 1) AS cover
    FROM categories c LEFT JOIN menu_items mi ON mi.category_id = c.category_id AND mi.availability = 'available'
    GROUP BY c.category_id ORDER BY c.category_name")->fetch_all(MYSQLI_ASSOC);

$total_dishes = $conn->query("SELECT COUNT(*) AS c FROM menu_items WHERE availability='available'")->fetch_assoc()['c'];
$total_customers = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role='customer'")->fetch_assoc()['c'];
$total_orders = $conn->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()['c'];
$total_tables = $conn->query("SELECT COUNT(*) AS c FROM restaurant_tables")->fetch_assoc()['c'];

$reviews = $conn->query("SELECT rv.*, u.full_name FROM reviews rv JOIN users u ON rv.user_id = u.user_id ORDER BY rv.rating DESC, rv.created_at DESC LIMIT 6")->fetch_all(MYSQLI_ASSOC);
$avg_rating = $conn->query("SELECT AVG(rating) AS avg_r, COUNT(*) AS c FROM reviews")->fetch_assoc();
$review_total = (int) $avg_rating['c'];
$display_rating = $review_total > 0 ? number_format($avg_rating['avg_r'], 1) : '4.8';

if (!$reviews) {
    $reviews = [
        ['full_name' => 'Rohan Mehta', 'rating' => 5, 'comment' => 'The butter chicken here is absolutely incredible. Fast delivery and the food arrives piping hot every time.', 'created_at' => null],
        ['full_name' => 'Priya Sharma', 'rating' => 5, 'comment' => 'Booked a table for my anniversary dinner. The reservation was so smooth and the ambience was perfect.', 'created_at' => null],
        ['full_name' => 'Aman Verma', 'rating' => 5, 'comment' => "Great variety on the menu, from South Indian to pizza. There's something for everyone in my family.", 'created_at' => null],
    ];
}

function initials($name) {
    $out = '';
    foreach (preg_split('/\s+/', trim($name)) as $w) { if ($w !== '' && strlen($out) < 2) $out .= strtoupper($w[0]); }
    return $out ?: 'G';
}
?>

<!-- Hero -->
<section class="home-hero">
    <div class="container home-hero-grid">
        <div class="hh-copy">
            <span class="hh-badge"><i class="fa-solid fa-star"></i> Rated <?php echo $display_rating; ?>/5 by <?php echo $review_total > 0 ? $review_total . '+' : 'our'; ?> guests</span>
            <h1>Authentic flavours,<br><span>served hot</span> to your table.</h1>
            <p>From smoky tandoori starters to creamy curries and fresh dosas. Order online in a few taps or book your favourite table in seconds.</p>
            <div class="hh-cta">
                <a href="menu.php" class="btn pill-btn hh-primary"><i class="fa-solid fa-bowl-food"></i> Order Now</a>
                <a href="reservation.php" class="hh-secondary"><i class="fa-solid fa-calendar-check"></i> Book a Table</a>
            </div>
            <div class="hh-trust">
                <div class="avatars">
                    <?php foreach (array_slice($reviews, 0, 4) as $rv): ?><span><?php echo htmlspecialchars(initials($rv['full_name'])); ?></span><?php endforeach; ?>
                </div>
                <div>
                    <div class="stars">★★★★★</div>
                    <small><?php echo (int)$total_customers; ?>+ happy customers</small>
                </div>
                <div class="hh-sep"></div>
                <div class="hh-time"><i class="fa-solid fa-motorcycle"></i><div><strong>30 min</strong><small>avg. delivery</small></div></div>
            </div>
        </div>

        <div class="hh-art">
            <div class="hh-ring"></div>
            <?php foreach ($hero_dishes as $k => $d): ?>
                <div class="hh-plate p<?php echo $k + 1; ?>">
                    <img src="<?php echo htmlspecialchars(itemImageUrl($d['image'])); ?>" alt="<?php echo htmlspecialchars($d['item_name']); ?>" <?php echo $k === 0 ? 'fetchpriority="high"' : 'loading="lazy"'; ?> decoding="async" onerror="this.onerror=null;this.src='assets/img/placeholder.svg'">
                </div>
            <?php endforeach; ?>
            <?php if (!empty($hero_dishes)): ?>
                <div class="hh-float f1"><i class="fa-solid fa-fire"></i><div><small>Bestseller</small><strong><?php echo htmlspecialchars($hero_dishes[0]['item_name']); ?> · ₹<?php echo number_format($hero_dishes[0]['price'], 0); ?></strong></div></div>
            <?php endif; ?>
            <div class="hh-float f2"><i class="fa-solid fa-star"></i><div><small>Guest rating</small><strong><?php echo $display_rating; ?> / 5</strong></div></div>
            <div class="hh-float f3"><i class="fa-solid fa-leaf"></i><div><small>Cooked</small><strong>Fresh daily</strong></div></div>
        </div>
    </div>
</section>

<!-- Stats -->
<section class="home-stats">
    <div class="container">
        <div class="hs-grid">
            <div class="glass-card hs"><div class="ic ic-orange"><i class="fa-solid fa-bowl-food"></i></div><div><strong><?php echo (int)$total_dishes; ?>+</strong><span>Dishes on menu</span></div></div>
            <div class="glass-card hs"><div class="ic ic-green"><i class="fa-solid fa-users"></i></div><div><strong><?php echo (int)$total_customers; ?>+</strong><span>Happy customers</span></div></div>
            <div class="glass-card hs"><div class="ic ic-blue"><i class="fa-solid fa-receipt"></i></div><div><strong><?php echo (int)$total_orders; ?>+</strong><span>Orders served</span></div></div>
            <div class="glass-card hs"><div class="ic ic-yellow"><i class="fa-solid fa-chair"></i></div><div><strong><?php echo (int)$total_tables; ?></strong><span>Tables to book</span></div></div>
        </div>
    </div>
</section>

<!-- Categories -->
<section class="home-section">
    <div class="container">
        <div class="hs-head">
            <div><span class="eyebrow">Explore</span><h2>Browse by category</h2></div>
            <a href="menu.php" class="btn-ghost">Full menu <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="cat-cards">
            <?php foreach ($categories as $cat): ?>
                <a href="menu.php?category=<?php echo (int)$cat['category_id']; ?>" class="cat-card">
                    <?php if ($cat['cover']): ?><img loading="lazy" decoding="async" src="<?php echo htmlspecialchars(itemImageUrl($cat['cover'])); ?>" alt="" onerror="this.remove()"><?php endif; ?>
                    <span class="cc-shade"></span>
                    <span class="cc-ic"><i class="fa-solid <?php echo $category_icons[$cat['category_name']] ?? 'fa-utensils'; ?>"></i></span>
                    <span class="cc-txt"><strong><?php echo htmlspecialchars($cat['category_name']); ?></strong><small><?php echo (int)$cat['item_count']; ?> dishes</small></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Bestsellers -->
<section class="home-section alt">
    <div class="container">
        <div class="hs-head">
            <div><span class="eyebrow">Most loved</span><h2>Bestsellers this week</h2></div>
            <a href="menu.php" class="btn-ghost">See all dishes <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="dish-grid">
            <?php foreach ($bestsellers as $i => $item): ?>
                <article class="dish-card">
                    <div class="dish-img">
                        <img class="lazy-img" loading="lazy" decoding="async" width="480" height="300" src="<?php echo htmlspecialchars(itemImageUrl($item['image'])); ?>" alt="<?php echo htmlspecialchars($item['item_name']); ?>" onerror="this.onerror=null;this.src='assets/img/placeholder.svg'">
                        <span class="dish-tag"><i class="fa-solid <?php echo $category_icons[$item['category_name']] ?? 'fa-utensils'; ?>"></i> <?php echo htmlspecialchars($item['category_name']); ?></span>
                        <?php if ($i < 3 && $item['sold'] > 0): ?><span class="best-tag"><i class="fa-solid fa-trophy"></i> #<?php echo $i + 1; ?></span><?php endif; ?>
                    </div>
                    <div class="dish-body">
                        <h3><?php echo htmlspecialchars($item['item_name']); ?></h3>
                        <p><?php echo htmlspecialchars($item['description']); ?></p>
                        <div class="dish-foot">
                            <span class="dish-price">₹<?php echo number_format($item['price'], 0); ?></span>
                            <form method="POST" action="menu.php" class="quick-add-form">
                                <input type="hidden" name="item_id" value="<?php echo (int)$item['item_id']; ?>">
                                <input type="hidden" name="add_to_cart" value="1">
                                <input type="hidden" name="return" value="home">
                                <button type="submit" class="add-btn"><i class="fa-solid fa-plus"></i><span>Add</span></button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- How it works -->
<section class="home-section">
    <div class="container">
        <div class="hs-head center"><div><span class="eyebrow">Simple &amp; quick</span><h2>How it works</h2></div></div>
        <div class="steps">
            <div class="glass-card step-card"><span class="step-n">01</span><div class="ic ic-orange"><i class="fa-solid fa-magnifying-glass"></i></div><h3>Pick your dishes</h3><p>Browse <?php echo (int)$total_dishes; ?>+ dishes and add favourites to your cart in one tap.</p></div>
            <div class="glass-card step-card"><span class="step-n">02</span><div class="ic ic-blue"><i class="fa-solid fa-credit-card"></i></div><h3>Checkout securely</h3><p>Pay by cash, card or online. Free delivery on orders above ₹300.</p></div>
            <div class="glass-card step-card"><span class="step-n">03</span><div class="ic ic-green"><i class="fa-solid fa-face-smile-beam"></i></div><h3>Enjoy it hot</h3><p>Track your order live from the kitchen to your door, then tell us how it was.</p></div>
        </div>
    </div>
</section>

<!-- Reviews -->
<section class="home-section alt">
    <div class="container">
        <div class="hs-head">
            <div><span class="eyebrow">Testimonials</span><h2>What our guests say</h2></div>
            <div class="rating-pill"><strong><?php echo $display_rating; ?></strong><div><div class="stars">★★★★★</div><small><?php echo $review_total > 0 ? $review_total . ' reviews' : 'Guest favourites'; ?></small></div></div>
        </div>
        <div class="review-grid">
            <?php foreach ($reviews as $rv): $rt = max(0, min(5, (int)$rv['rating'])); ?>
                <figure class="glass-card review-card">
                    <i class="fa-solid fa-quote-left rq"></i>
                    <div class="stars"><?php echo str_repeat('★', $rt); ?><span><?php echo str_repeat('★', 5 - $rt); ?></span></div>
                    <blockquote><?php echo htmlspecialchars($rv['comment']); ?></blockquote>
                    <figcaption>
                        <span class="rv-av"><?php echo htmlspecialchars(initials($rv['full_name'])); ?></span>
                        <div><strong><?php echo htmlspecialchars($rv['full_name']); ?></strong><small><?php echo $rv['created_at'] ? 'Verified order · ' . date('M Y', strtotime($rv['created_at'])) : 'Guest'; ?></small></div>
                    </figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Reservation CTA -->
<section class="home-section">
    <div class="container">
        <div class="cta-band">
            <div class="cta-copy">
                <span class="eyebrow light">Dine with us</span>
                <h2>Planning a dinner out?<br>Your table is one tap away.</h2>
                <p>Lunch 12–3 PM · Dinner 7–11 PM. Pick a date, time and table, and we'll have it ready.</p>
                <div class="hh-cta">
                    <a href="reservation.php" class="btn pill-btn hh-primary"><i class="fa-solid fa-calendar-check"></i> Reserve a Table</a>
                    <a href="menu.php" class="hh-secondary"><i class="fa-solid fa-cart-shopping"></i> Order Online</a>
                </div>
            </div>
            <div class="cta-art">
                <?php foreach (array_slice($bestsellers, 3, 2) as $d): ?>
                    <img loading="lazy" decoding="async" src="<?php echo htmlspecialchars(itemImageUrl($d['image'])); ?>" alt="" onerror="this.remove()">
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<?php if (isset($_GET['added'])): ?>
    <div data-toast="<?php echo htmlspecialchars($_GET['added']); ?> added to cart!"></div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
