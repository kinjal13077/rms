<?php
require_once __DIR__ . '/admin_init.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_review'])) {
    if (!admin_csrf_valid()) {
        admin_flash('error', 'Your session expired. Please try again.');
        admin_redirect('reviews.php');
    }
    $id = (int) $_POST['delete_review'];
    $stmt = $conn->prepare("DELETE FROM reviews WHERE review_id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $deleted = $stmt->affected_rows > 0;
    $stmt->close();
    admin_flash($deleted ? 'success' : 'error', $deleted ? 'Review deleted.' : 'That review was already deleted.');
    admin_redirect('reviews.php');
}

$page_title = "Reviews";
include 'admin_header.php';

$rating_filter = isset($_GET['rating']) ? (int) $_GET['rating'] : 0;
$where = $rating_filter > 0 ? " WHERE rv.rating = ?" : "";

if ($rating_filter > 0) {
    $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM reviews rv" . $where);
    $stmt->bind_param("i", $rating_filter);
    $stmt->execute();
    $total_rows = (int) $stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
} else {
    $total_rows = (int) $conn->query("SELECT COUNT(*) AS c FROM reviews")->fetch_assoc()['c'];
}
list($page, $perPage, $offset, $totalPages) = paginate($total_rows);

$sql = "SELECT rv.*, u.full_name, u.email FROM reviews rv JOIN users u ON rv.user_id = u.user_id" . $where . " ORDER BY rv.created_at DESC LIMIT ? OFFSET ?";
if ($rating_filter > 0) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $rating_filter, $perPage, $offset);
} else {
    $stmt = $conn->prepare("SELECT rv.*, u.full_name, u.email FROM reviews rv JOIN users u ON rv.user_id = u.user_id ORDER BY rv.created_at DESC LIMIT ? OFFSET ?");
    $stmt->bind_param("ii", $perPage, $offset);
}
$stmt->execute();
$reviews = $stmt->get_result();
$review_count = $total_rows;

$summary = $conn->query("SELECT COUNT(*) AS c, COALESCE(AVG(rating),0) AS avg_r FROM reviews")->fetch_assoc();
$dist = $conn->query("SELECT rating, COUNT(*) AS c FROM reviews GROUP BY rating");
$distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
while ($d = $dist->fetch_assoc()) { $distribution[(int)$d['rating']] = (int)$d['c']; }
?>

<h2 class="section-title" style="text-align:left;"><i class="fa-solid fa-star"></i> Manage Reviews</h2>

<div class="stat-cards">
    <div class="stat-card"><i class="fa-solid fa-comment-dots"></i><h2><?php echo $summary['c']; ?></h2><p>Total Reviews</p></div>
    <div class="stat-card"><i class="fa-solid fa-star-half-stroke"></i><h2><?php echo number_format($summary['avg_r'], 1); ?></h2><p>Average Rating</p></div>
    <div class="stat-card"><i class="fa-solid fa-thumbs-up"></i><h2><?php echo $distribution[5] + $distribution[4]; ?></h2><p>4-5 Star Reviews</p></div>
    <div class="stat-card"><i class="fa-solid fa-thumbs-down"></i><h2><?php echo $distribution[1] + $distribution[2]; ?></h2><p>1-2 Star Reviews</p></div>
</div>

<div style="background:#fff; border-radius:var(--radius); box-shadow:var(--shadow); padding:20px; margin-bottom:24px;">
    <?php for ($i = 5; $i >= 1; $i--):
        $count = $distribution[$i];
        $pct = $summary['c'] > 0 ? round(($count / $summary['c']) * 100) : 0;
    ?>
    <div style="display:flex; align-items:center; gap:12px; margin-bottom:10px;">
        <span style="width:60px; font-size:.85rem;"><?php echo $i; ?> <i class="fa-solid fa-star" style="color:var(--accent);"></i></span>
        <div style="flex:1; background:var(--border); border-radius:20px; height:10px; overflow:hidden;">
            <div style="width:<?php echo $pct; ?>%; background:var(--accent); height:100%;"></div>
        </div>
        <span style="width:40px; font-size:.85rem; color:var(--muted);"><?php echo $count; ?></span>
    </div>
    <?php endfor; ?>
</div>

<div class="category-filter" style="justify-content:flex-start;">
    <a href="reviews.php" class="<?php echo $rating_filter === 0 ? 'active' : ''; ?>">All</a>
    <?php for ($i = 5; $i >= 1; $i--): ?>
        <a href="reviews.php?rating=<?php echo $i; ?>" class="<?php echo $rating_filter === $i ? 'active' : ''; ?>"><?php echo $i; ?> <i class="fa-solid fa-star"></i></a>
    <?php endfor; ?>
</div>

<p style="color:var(--muted); margin-bottom:16px;"><?php echo $review_count; ?> review(s) found</p>

<div class="table-wrapper">
    <table>
        <tr><th>Customer</th><th>Rating</th><th>Review</th><th>Order</th><th>Date</th><th>Action</th></tr>
        <?php if ($review_count === 0): ?>
        <tr><td colspan="6" style="text-align:center; color:var(--muted);">No reviews found.</td></tr>
        <?php endif; ?>
        <?php while ($r = $reviews->fetch_assoc()): ?>
        <tr>
            <td>
                <?php echo htmlspecialchars($r['full_name']); ?><br>
                <span style="font-size:.8rem; color:var(--muted);"><?php echo htmlspecialchars($r['email']); ?></span>
            </td>
            <td class="review-stars"><?php echo str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']); ?></td>
            <td style="max-width:320px;"><?php echo htmlspecialchars($r['comment']); ?></td>
            <td>#<?php echo $r['order_id']; ?></td>
            <td><?php echo date('d M Y', strtotime($r['created_at'])); ?></td>
            <td>
                <form method="POST" class="inline-form">
                    <?php echo admin_csrf_field(); ?>
                    <input type="hidden" name="delete_review" value="<?php echo $r['review_id']; ?>">
                    <button type="submit" class="btn btn-sm btn-danger confirm-delete" data-confirm="Delete this <?php echo (int) $r['rating']; ?>-star review by <?php echo htmlspecialchars($r['full_name']); ?>?"><i class="fa-solid fa-trash"></i> Delete</button>
                </form>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
</div>

<?php renderPagination($page, $totalPages); ?>

<?php include 'admin_footer.php'; ?>
