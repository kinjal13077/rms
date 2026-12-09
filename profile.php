<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';
requireLogin();

$page_title = "My Profile";
$user_id = $_SESSION['user_id'];
$errors = [];
$success = '';

$stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Update profile details
if (isset($_POST['update_profile'])) {
    $full_name = trim($_POST['full_name']);
    $phone = trim($_POST['phone']);
    $address = trim($_POST['address']);

    if (empty($full_name) || empty($phone)) {
        $errors[] = "Name and phone are required.";
    } else {
        $stmt = $conn->prepare("UPDATE users SET full_name=?, phone=?, address=? WHERE user_id=?");
        $stmt->bind_param("sssi", $full_name, $phone, $address, $user_id);
        $stmt->execute();
        $stmt->close();
        $_SESSION['full_name'] = $full_name;
        $success = "Profile updated successfully.";
        $user['full_name'] = $full_name;
        $user['phone'] = $phone;
        $user['address'] = $address;
    }
}

// Change password
if (isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (!password_verify($current_password, $user['password'])) {
        $errors[] = "Current password is incorrect.";
    } elseif (strlen($new_password) < 6) {
        $errors[] = "New password must be at least 6 characters.";
    } elseif ($new_password !== $confirm_password) {
        $errors[] = "New password and confirm password do not match.";
    } else {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE users SET password=? WHERE user_id=?");
        $stmt->bind_param("si", $hashed, $user_id);
        $stmt->execute();
        $stmt->close();
        $success = "Password changed successfully.";
    }
}

// Quick account stats
$order_stats = $conn->query("SELECT COUNT(*) AS c, COALESCE(SUM(CASE WHEN payment_status='paid' THEN total_amount ELSE 0 END),0) AS s FROM orders WHERE user_id = $user_id")->fetch_assoc();
$reservation_count = $conn->query("SELECT COUNT(*) AS c FROM reservations WHERE user_id = $user_id")->fetch_assoc()['c'];
$review_count = $conn->query("SELECT COUNT(*) AS c FROM reviews WHERE user_id = $user_id")->fetch_assoc()['c'];

include 'includes/header.php';
?>

<section class="section">
    <div class="container">
        <h2 class="section-title"><i class="fa-solid fa-user-circle"></i> My Profile</h2>
        <p class="section-subtitle">Manage your account details and view your activity</p>

        <?php foreach ($errors as $e): ?><div class="alert alert-error" style="max-width:700px; margin:0 auto 18px;"><i class="fa-solid fa-circle-exclamation"></i> <?php echo $e; ?></div><?php endforeach; ?>
        <?php if ($success): ?><div class="alert alert-success" style="max-width:700px; margin:0 auto 18px;"><i class="fa-solid fa-circle-check"></i> <?php echo $success; ?></div><?php endif; ?>

        <!-- Profile summary + quick actions -->
        <div class="profile-card reveal">
            <div class="profile-avatar"><i class="fa-solid fa-user"></i></div>
            <div class="profile-info">
                <h3><?php echo htmlspecialchars($user['full_name']); ?></h3>
                <p><i class="fa-solid fa-envelope"></i> <?php echo htmlspecialchars($user['email']); ?></p>
                <p><i class="fa-solid fa-phone"></i> <?php echo htmlspecialchars($user['phone']); ?></p>
                <p><i class="fa-solid fa-calendar"></i> Member since <?php echo date('d M Y', strtotime($user['created_at'])); ?></p>
            </div>
            <div class="profile-actions">
                <a href="my_orders.php" class="btn btn-sm"><i class="fa-solid fa-receipt"></i> My Orders</a>
                <?php if (isAdmin()): ?>
                    <a href="admin/dashboard.php" class="btn btn-sm"><i class="fa-solid fa-gauge"></i> Admin Panel</a>
                <?php endif; ?>
                <a href="logout.php" class="btn btn-sm btn-danger confirm-logout"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
            </div>
        </div>

        <!-- Account stats -->
        <div class="stat-cards">
            <div class="stat-card reveal">
                <i class="fa-solid fa-receipt"></i><h2><?php echo $order_stats['c']; ?></h2><p>Total Orders</p>
            </div>
            <div class="stat-card reveal">
                <i class="fa-solid fa-indian-rupee-sign"></i><h2>₹<?php echo number_format($order_stats['s'], 2); ?></h2><p>Total Spent</p>
            </div>
            <div class="stat-card reveal">
                <i class="fa-solid fa-calendar-check"></i><h2><?php echo $reservation_count; ?></h2><p>Reservations Made</p>
            </div>
            <div class="stat-card reveal">
                <i class="fa-solid fa-star"></i><h2><?php echo $review_count; ?></h2><p>Reviews Given</p>
            </div>
        </div>

        <!-- Edit profile + change password -->
        <div class="profile-grid">
            <div class="form-wrapper reveal" style="margin:0;">
                <h2><i class="fa-solid fa-pen"></i> Edit Profile</h2>
                <form method="POST">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" disabled>
                    </div>
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Address</label>
                        <textarea name="address" rows="2"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                    </div>
                    <button type="submit" name="update_profile" class="btn"><i class="fa-solid fa-floppy-disk"></i> Save Changes</button>
                </form>
            </div>

            <div class="form-wrapper reveal" style="margin:0;">
                <h2><i class="fa-solid fa-lock"></i> Change Password</h2>
                <form method="POST">
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="password" name="current_password" required>
                    </div>
                    <div class="form-group">
                        <label>New Password</label>
                        <input type="password" name="new_password" required minlength="6">
                    </div>
                    <div class="form-group">
                        <label>Confirm New Password</label>
                        <input type="password" name="confirm_password" required minlength="6">
                    </div>
                    <button type="submit" name="change_password" class="btn"><i class="fa-solid fa-key"></i> Update Password</button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
