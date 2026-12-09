<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';
requireLogin();

$page_title = "Order Confirmed";

$order_id = isset($_GET['order_id']) ? (int) $_GET['order_id'] : 0;
$user_id = $_SESSION['user_id'];
$errors = [];
$success = '';

// Make sure this order belongs to the logged-in user
$stmt = $conn->prepare("SELECT * FROM orders WHERE order_id = ? AND user_id = ?");
$stmt->bind_param("ii", $order_id, $user_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (isset($_POST['submit_review']) && $order) {
    $rating = (int) $_POST['rating'];
    $comment = trim($_POST['comment']);

    if ($rating < 1 || $rating > 5) {
        $errors[] = "Please select a rating between 1 and 5 stars.";
    } elseif (empty($comment)) {
        $errors[] = "Please write a short review before submitting.";
    } else {
        $stmt = $conn->prepare("INSERT INTO reviews (user_id, order_id, rating, comment) VALUES (?, ?, ?, ?)
                                 ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)");
        $stmt->bind_param("iiis", $user_id, $order_id, $rating, $comment);
        $stmt->execute();
        $stmt->close();
        $success = "Thank you! Your review has been submitted.";
    }
}

$existing_review = null;
if ($order) {
    $stmt = $conn->prepare("SELECT * FROM reviews WHERE order_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $order_id, $user_id);
    $stmt->execute();
    $existing_review = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

include 'includes/header.php';
?>

<section class="section">
    <div class="container" style="text-align:center;">
        <h2 class="section-title"><i class="fa-solid fa-circle-check" style="color:var(--success);"></i> Order Placed Successfully!</h2>
        <p style="font-size:1.1rem;">Your order #<?php echo $order_id; ?> has been placed and is being processed.</p>
        <a href="my_orders.php" class="btn" style="margin-top:20px;"><i class="fa-solid fa-receipt"></i> View My Orders</a>
        <a href="menu.php" class="btn btn-outline" style="margin-top:20px; background:var(--primary); color:#fff;"><i class="fa-solid fa-utensils"></i> Order More</a>
    </div>
</section>

<?php if ($order): ?>
<section class="section" style="padding-top:0;">
    <div class="form-wrapper">
        <h2><i class="fa-solid fa-star" style="color:var(--accent);"></i> <?php echo $existing_review ? 'Update Your Review' : 'Rate Your Experience'; ?></h2>

        <?php foreach ($errors as $e): ?><div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $e; ?></div><?php endforeach; ?>
        <?php if ($success): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?php echo $success; ?></div><?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label>Your Rating</label>
                <div class="star-rating">
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <input type="radio" id="star<?php echo $i; ?>" name="rating" value="<?php echo $i; ?>"
                            <?php echo (isset($existing_review['rating']) && (int)$existing_review['rating'] === $i) ? 'checked' : ''; ?> required>
                        <label for="star<?php echo $i; ?>"><i class="fa-solid fa-star"></i></label>
                    <?php endfor; ?>
                </div>
            </div>
            <div class="form-group">
                <label>Your Review</label>
                <textarea name="comment" rows="3" placeholder="Tell us about the food, service, and your overall experience..." required><?php echo htmlspecialchars($existing_review['comment'] ?? ''); ?></textarea>
            </div>
            <button type="submit" name="submit_review" class="btn"><i class="fa-solid fa-paper-plane"></i> <?php echo $existing_review ? 'Update Review' : 'Submit Review'; ?></button>
        </form>
    </div>
</section>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
