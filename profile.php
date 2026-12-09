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

$initials = '';
foreach (preg_split('/\s+/', trim($user['full_name'])) as $w) { if ($w !== '' && strlen($initials) < 2) $initials .= strtoupper($w[0]); }
?>

<section class="page-hero">
    <div class="container">
        <div class="crumbs"><a href="index.php">Home</a> <i class="fa-solid fa-chevron-right" style="font-size:.6rem;"></i> My Profile</div>
        <h1><span class="hero-ic"><i class="fa-solid fa-user"></i></span> My Profile</h1>
        <p>Manage your account details and keep track of your activity.</p>
    </div>
</section>

<section class="page-body">
    <div class="container">
        <?php foreach ($errors as $e): ?><div class="alert alert-error form-alert"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($e); ?></div><?php endforeach; ?>
        <?php if ($success): ?><div class="alert alert-success form-alert"><i class="fa-solid fa-circle-check"></i> <?php echo htmlspecialchars($success); ?></div><?php endif; ?>

        <div class="glass-card profile-hero">
            <div class="profile-cover"></div>
            <div class="profile-main">
                <div class="avatar-xl"><?php echo htmlspecialchars($initials ?: 'U'); ?></div>
                <div class="profile-id">
                    <h2><?php echo htmlspecialchars($user['full_name']); ?> <span class="role-chip"><?php echo $user['role'] === 'admin' ? 'Admin' : 'Member'; ?></span></h2>
                    <div class="details">
                        <span><i class="fa-solid fa-envelope"></i><?php echo htmlspecialchars($user['email']); ?></span>
                        <span><i class="fa-solid fa-phone"></i><?php echo htmlspecialchars($user['phone']); ?></span>
                        <span><i class="fa-solid fa-calendar"></i>Member since <?php echo date('M Y', strtotime($user['created_at'])); ?></span>
                    </div>
                </div>
                <div class="profile-cta">
                    <a href="my_orders.php" class="btn btn-sm pill-btn"><i class="fa-solid fa-receipt"></i> My Orders</a>
                    <?php if (isAdmin()): ?>
                        <a href="admin/dashboard.php" class="btn-ghost"><i class="fa-solid fa-gauge"></i> Admin Panel</a>
                    <?php endif; ?>
                    <a href="logout.php" class="btn-ghost confirm-logout"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
                </div>
            </div>
        </div>

        <div class="stat-row">
            <a href="my_orders.php" class="glass-card stat-tile" style="color:var(--primary);"><div class="ic ic-orange"><i class="fa-solid fa-receipt"></i></div><strong><?php echo (int)$order_stats['c']; ?></strong><span>Total Orders</span></a>
            <div class="glass-card stat-tile" style="color:var(--success);"><div class="ic ic-green"><i class="fa-solid fa-indian-rupee-sign"></i></div><strong>₹<?php echo number_format($order_stats['s'], 0); ?></strong><span>Total Spent (paid)</span></div>
            <a href="reservation.php" class="glass-card stat-tile" style="color:#2563eb;"><div class="ic ic-blue"><i class="fa-solid fa-calendar-check"></i></div><strong><?php echo (int)$reservation_count; ?></strong><span>Reservations</span></a>
            <div class="glass-card stat-tile" style="color:#b7791f;"><div class="ic ic-yellow"><i class="fa-solid fa-star"></i></div><strong><?php echo (int)$review_count; ?></strong><span>Reviews Given</span></div>
        </div>

        <div class="settings-grid">
            <div class="glass-card settings-card">
                <h3><i class="fa-solid fa-pen ic-orange"></i> Personal Details</h3>
                <p class="sub">Update your name, phone and delivery address.</p>
                <form method="POST">
                    <div class="field"><label>Full Name</label><div class="ctrl"><i class="fa-solid fa-user"></i><input type="text" name="full_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" required></div></div>
                    <div class="field"><label>Email</label><div class="ctrl"><i class="fa-solid fa-envelope"></i><input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" disabled></div><div class="hint">Email can't be changed.</div></div>
                    <div class="field"><label>Phone</label><div class="ctrl"><i class="fa-solid fa-phone"></i><input type="tel" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>" pattern="[0-9]{10}" maxlength="10" title="10-digit phone number" required></div></div>
                    <div class="field"><label>Delivery Address</label><div class="ctrl top"><i class="fa-solid fa-location-dot"></i><textarea name="address" rows="3"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea></div></div>
                    <button type="submit" name="update_profile" class="btn pill-btn"><i class="fa-solid fa-floppy-disk"></i> Save Changes</button>
                </form>
            </div>

            <div class="glass-card settings-card">
                <h3><i class="fa-solid fa-shield-halved ic-purple"></i> Security</h3>
                <p class="sub">Choose a strong password you don't use elsewhere.</p>
                <form method="POST">
                    <div class="field"><label>Current Password</label><div class="ctrl"><i class="fa-solid fa-lock"></i><input type="password" name="current_password" id="pw_cur" required><button type="button" class="eye" data-t="pw_cur" aria-label="Show password"><i class="fa-solid fa-eye"></i></button></div></div>
                    <div class="field"><label>New Password</label><div class="ctrl"><i class="fa-solid fa-key"></i><input type="password" name="new_password" id="pw_new" required minlength="6"><button type="button" class="eye" data-t="pw_new" aria-label="Show password"><i class="fa-solid fa-eye"></i></button></div>
                        <div class="strength"><span id="pwBar"></span></div><div class="hint" id="pwHint">At least 6 characters.</div></div>
                    <div class="field"><label>Confirm New Password</label><div class="ctrl"><i class="fa-solid fa-key"></i><input type="password" name="confirm_password" id="pw_conf" required minlength="6"><button type="button" class="eye" data-t="pw_conf" aria-label="Show password"><i class="fa-solid fa-eye"></i></button></div></div>
                    <button type="submit" name="change_password" class="btn pill-btn"><i class="fa-solid fa-key"></i> Update Password</button>
                </form>
            </div>
        </div>
    </div>
</section>

<script>
document.querySelectorAll('.field .eye').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.dataset.t), show = i.type === 'password';
        i.type = show ? 'text' : 'password';
        b.querySelector('i').className = 'fa-solid ' + (show ? 'fa-eye-slash' : 'fa-eye');
    });
});
(function () {
    var pw = document.getElementById('pw_new'), bar = document.getElementById('pwBar'), hint = document.getElementById('pwHint');
    pw.addEventListener('input', function () {
        var v = pw.value, s = 0;
        if (v.length >= 6) s++; if (v.length >= 10) s++;
        if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++; if (/\d/.test(v)) s++; if (/[^A-Za-z0-9]/.test(v)) s++;
        var lv = [['0%', '#e5e1dc', 'At least 6 characters.'], ['25%', '#d9342b', 'Weak'], ['50%', '#e8a317', 'Fair'], ['75%', '#3b82f6', 'Good'], ['100%', '#1f9d55', 'Strong']][Math.min(s, 4)];
        if (!v) lv = ['0%', '#e5e1dc', 'At least 6 characters.'];
        bar.style.width = lv[0]; bar.style.background = lv[1]; hint.textContent = lv[2];
    });
})();
</script>

<?php include 'includes/footer.php'; ?>
