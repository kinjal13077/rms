<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';

$page_title = "Home";
include 'includes/header.php';

$result = $conn->query("SELECT * FROM menu_items WHERE availability='available' ORDER BY created_at DESC LIMIT 6");
$categories = $conn->query("SELECT c.*, COUNT(mi.item_id) AS item_count FROM categories c LEFT JOIN menu_items mi ON mi.category_id = c.category_id GROUP BY c.category_id ORDER BY c.category_name");
$total_dishes = $conn->query("SELECT COUNT(*) AS c FROM menu_items WHERE availability='available'")->fetch_assoc()['c'];
$total_customers = $conn->query("SELECT COUNT(*) AS c FROM users WHERE role='customer'")->fetch_assoc()['c'];
$total_orders = $conn->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()['c'];
$total_tables = $conn->query("SELECT COUNT(*) AS c FROM restaurant_tables")->fetch_assoc()['c'];

$category_icons = [
    'Starters' => 'fa-pepper-hot', 'Main Course' => 'fa-drumstick-bite', 'Desserts' => 'fa-ice-cream',
    'Beverages' => 'fa-mug-hot', 'Soups' => 'fa-bowl-rice', 'Breads' => 'fa-bread-slice',
    'South Indian' => 'fa-utensils', 'Pizza & Pasta' => 'fa-pizza-slice',
];

$reviews = $conn->query("SELECT rv.*, u.full_name FROM reviews rv JOIN users u ON rv.user_id = u.user_id ORDER BY rv.created_at DESC LIMIT 6");
$avg_rating = $conn->query("SELECT AVG(rating) AS avg_r, COUNT(*) AS c FROM reviews")->fetch_assoc();
$display_rating = $avg_rating['c'] > 0 ? number_format($avg_rating['avg_r'], 1) : '4.8';
?>

<section class="hero">
    <div class="hero-icons">
        <i class="fa-solid fa-pepper-hot"></i>
        <i class="fa-solid fa-mug-hot"></i>
        <i class="fa-solid fa-pizza-slice"></i>
        <i class="fa-solid fa-ice-cream"></i>
        <i class="fa-solid fa-bowl-rice"></i>
        <i class="fa-solid fa-drumstick-bite"></i>
    </div>
    <span class="hero-badge"><i class="fa-solid fa-star"></i> Rated <?php echo $display_rating; ?>/5 by our guests</span>
    <h1>Welcome to <span>Tasty Bites</span> Restaurant</h1>
    <p>Delicious food, cozy ambience, and online table reservation &mdash; all in one place.</p>
    <a href="menu.php" class="btn"><i class="fa-solid fa-bowl-food"></i> View Menu</a>
    <a href="reservation.php" class="btn btn-outline"><i class="fa-solid fa-calendar-check"></i> Book a Table</a>

    <div class="hero-stats">
        <div><strong><?php echo $total_dishes; ?>+</strong><span>Dishes</span></div>
        <div><strong><?php echo $total_customers; ?>+</strong><span>Customers</span></div>
        <div><strong><?php echo $total_orders; ?>+</strong><span>Orders Served</span></div>
        <div><strong><?php echo $display_rating; ?></strong><span>Average Rating</span></div>
    </div>
    <i class="fa-solid fa-chevron-down scroll-indicator"></i>
</section>

<!-- Stats strip -->
<section class="section" style="padding:40px 0; background:var(--dark); color:#fff;">
    <div class="container stat-cards" style="margin-bottom:0;">
        <div class="stat-card reveal" style="background:var(--dark-soft); box-shadow:none;">
            <i class="fa-solid fa-bowl-food"></i><h2 style="color:#fff;"><?php echo $total_dishes; ?>+</h2><p style="color:#aaa;">Dishes on Menu</p>
        </div>
        <div class="stat-card reveal" style="background:var(--dark-soft); box-shadow:none;">
            <i class="fa-solid fa-users"></i><h2 style="color:#fff;"><?php echo $total_customers; ?>+</h2><p style="color:#aaa;">Happy Customers</p>
        </div>
        <div class="stat-card reveal" style="background:var(--dark-soft); box-shadow:none;">
            <i class="fa-solid fa-receipt"></i><h2 style="color:#fff;"><?php echo $total_orders; ?>+</h2><p style="color:#aaa;">Orders Served</p>
        </div>
        <div class="stat-card reveal" style="background:var(--dark-soft); box-shadow:none;">
            <i class="fa-solid fa-chair"></i><h2 style="color:#fff;"><?php echo $total_tables; ?></h2><p style="color:#aaa;">Tables Available</p>
        </div>
    </div>
</section>

<!-- Why choose us -->
<section class="section">
    <div class="container">
        <h2 class="section-title">Why Choose Us</h2>
        <p class="section-subtitle">What makes Tasty Bites your favorite dining spot</p>
        <div class="stat-cards">
            <div class="stat-card reveal">
                <i class="fa-solid fa-truck-fast"></i><h3>Fast Delivery</h3><p>Hot, fresh food delivered to your door in record time.</p>
            </div>
            <div class="stat-card reveal">
                <i class="fa-solid fa-leaf"></i><h3>Fresh Ingredients</h3><p>Sourced daily for the best taste and quality in every dish.</p>
            </div>
            <div class="stat-card reveal">
                <i class="fa-solid fa-chair"></i><h3>Easy Reservations</h3><p>Book your table online in seconds, no waiting on calls.</p>
            </div>
            <div class="stat-card reveal">
                <i class="fa-solid fa-star"></i><h3>Top Rated</h3><p>Loved by our community of returning, happy customers.</p>
            </div>
        </div>
    </div>
</section>

<!-- Categories showcase -->
<section class="section" style="background:#fff;">
    <div class="container">
        <h2 class="section-title">Explore Our Menu</h2>
        <p class="section-subtitle">Pick a category and discover your next favorite dish</p>
        <div class="category-filter" style="margin-bottom:0;">
            <?php while ($cat = $categories->fetch_assoc()):
                $icon = $category_icons[$cat['category_name']] ?? 'fa-utensils';
            ?>
                <a href="menu.php?category=<?php echo $cat['category_id']; ?>" class="reveal" style="display:flex; align-items:center; gap:8px;">
                    <i class="fa-solid <?php echo $icon; ?>"></i> <?php echo htmlspecialchars($cat['category_name']); ?>
                    <span class="badge" style="background:var(--dark);"><?php echo $cat['item_count']; ?></span>
                </a>
            <?php endwhile; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <h2 class="section-title">Popular Dishes</h2>
        <p class="section-subtitle">Our customers' most loved picks, fresh from the kitchen</p>
        <div class="menu-grid">
            <?php while ($item = $result->fetch_assoc()): ?>
                <div class="card">
                    <div class="img-wrap">
                        <img class="lazy-img" loading="lazy" decoding="async" width="480" height="300" src="<?php echo htmlspecialchars(itemImageUrl($item['image'])); ?>" alt="<?php echo htmlspecialchars($item['item_name']); ?>" onerror="this.onerror=null;this.src='assets/img/placeholder.svg'">
                    </div>
                    <div class="card-body">
                        <h3><?php echo htmlspecialchars($item['item_name']); ?></h3>
                        <p><?php echo htmlspecialchars($item['description']); ?></p>
                        <div class="price">₹<?php echo number_format($item['price'], 2); ?></div>
                        <a href="menu.php" class="btn btn-sm"><i class="fa-solid fa-utensils"></i> Order Now</a>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>
    </div>
</section>

<!-- Testimonials -->
<section class="section" style="background:#fff;">
    <div class="container">
        <h2 class="section-title">What Our Guests Say</h2>
        <p class="section-subtitle">Real feedback from real food lovers</p>
        <div class="menu-grid">
            <?php if ($reviews->num_rows > 0): ?>
                <?php while ($rv = $reviews->fetch_assoc()): ?>
                    <div class="card reveal" style="padding:24px;">
                        <div class="card-body" style="padding:0;">
                            <p style="color:var(--dark); font-style:italic;">"<?php echo htmlspecialchars($rv['comment']); ?>"</p>
                            <h3 style="margin-top:16px;"><i class="fa-solid fa-circle-user"></i> <?php echo htmlspecialchars($rv['full_name']); ?></h3>
                            <div class="review-stars"><?php echo str_repeat('★', (int)$rv['rating']) . str_repeat('☆', 5 - (int)$rv['rating']); ?></div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="card reveal" style="padding:24px;">
                    <div class="card-body" style="padding:0;">
                        <p style="color:var(--dark); font-style:italic;">"The butter chicken here is absolutely incredible. Fast delivery and the food arrives piping hot every time."</p>
                        <h3 style="margin-top:16px;"><i class="fa-solid fa-circle-user"></i> Rohan Mehta</h3>
                        <div class="review-stars">★★★★★</div>
                    </div>
                </div>
                <div class="card reveal" style="padding:24px;">
                    <div class="card-body" style="padding:0;">
                        <p style="color:var(--dark); font-style:italic;">"Booked a table for my anniversary dinner — the reservation system was so smooth and the ambience was perfect."</p>
                        <h3 style="margin-top:16px;"><i class="fa-solid fa-circle-user"></i> Priya Sharma</h3>
                        <div class="review-stars">★★★★★</div>
                    </div>
                </div>
                <div class="card reveal" style="padding:24px;">
                    <div class="card-body" style="padding:0;">
                        <p style="color:var(--dark); font-style:italic;">"Great variety on the menu, from South Indian to pizza. There's something for everyone in my family."</p>
                        <h3 style="margin-top:16px;"><i class="fa-solid fa-circle-user"></i> Aman Verma</h3>
                        <div class="review-stars">★★★★★</div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- CTA banner -->
<section class="hero" style="padding:70px 20px;">
    <h1 style="font-size:2rem;">Hungry Already?</h1>
    <p>Order online now or reserve a table for a memorable dining experience.</p>
    <a href="menu.php" class="btn"><i class="fa-solid fa-cart-shopping"></i> Order Now</a>
    <a href="reservation.php" class="btn btn-outline"><i class="fa-solid fa-calendar-check"></i> Reserve a Table</a>
</section>

<?php include 'includes/footer.php'; ?>
