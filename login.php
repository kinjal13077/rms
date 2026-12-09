<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';

$errors = [];
$success = $_SESSION['flash_success'] ?? '';
$prefill_email = $_SESSION['flash_email'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_email']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $errors[] = "Please fill in all fields.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format.";
    } else {
        $stmt = $conn->prepare("SELECT user_id, full_name, email, password, role FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];

                if ($user['role'] === 'admin') {
                    header("Location: admin/dashboard.php");
                } else {
                    header("Location: index.php");
                }
                exit();
            } else {
                $errors[] = "Incorrect password.";
            }
        } else {
            $errors[] = "No account found with this email.";
        }
        $stmt->close();
    }
}

$page_title = "Login";
include 'includes/header.php';
?>

<div class="auth-page">
  <div class="auth-visual">
    <i class="fa-solid fa-utensils auth-visual-icon"></i>
    <h1>Welcome back to <span>Tasty Bites</span></h1>
    <p>Log in to pick up right where you left off — your cart, your orders, and your favourite table.</p>
    <ul class="auth-visual-list">
      <li><i class="fa-solid fa-cart-shopping"></i> Pick up your saved cart</li>
      <li><i class="fa-solid fa-receipt"></i> View your past orders</li>
      <li><i class="fa-solid fa-calendar-check"></i> Manage your reservations</li>
    </ul>
    <div class="auth-stats">
      <div><strong>40+</strong><span>Dishes</span></div>
      <div><strong>4.8 <i class="fa-solid fa-star"></i></strong><span>Rating</span></div>
      <div><strong>7</strong><span>Days open</span></div>
    </div>
  </div>

  <div class="auth-panel">
    <div class="form-wrapper">
        <div class="auth-badge-wrap"><span class="auth-badge"><i class="fa-solid fa-hand-sparkles"></i> Welcome back</span></div>
        <h2>Login to Your Account</h2>
        <p class="auth-subtitle">Enter your details to continue.</p>

        <?php if ($success): ?>
            <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>

        <?php foreach ($errors as $error): ?>
            <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($error); ?></div>
        <?php endforeach; ?>

        <form method="POST" action="login.php" autocomplete="off">
            <div class="form-group">
                <label>Email Address</label>
                <div class="input-wrap">
                    <i class="fa-solid fa-envelope field-icon"></i>
                    <input type="email" name="email" placeholder="you@example.com" required value="<?php echo htmlspecialchars($_POST['email'] ?? $prefill_email); ?>">
                </div>
            </div>
            <div class="form-group">
                <label>Password</label>
                <div class="input-wrap">
                    <i class="fa-solid fa-lock field-icon"></i>
                    <input type="password" name="password" id="password" placeholder="Enter your password" required>
                    <button type="button" class="toggle-pass" data-target="password" aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>
            <button type="submit" class="btn" style="width:100%;"><i class="fa-solid fa-right-to-bracket"></i> Login</button>
        </form>
        <div class="form-footer">
            Don't have an account? <a href="register.php">Register here</a>
        </div>
    </div>
  </div>
</div>

<script>
(function(){
  var form = document.querySelector('.form-wrapper form');
  form.addEventListener('submit', function(e){
    var errors = [];
    var email = form.email.value.trim();
    var password = form.password.value;

    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.push("Please enter a valid email address.");
    if (!password) errors.push("Password is required.");

    if (errors.length) {
      e.preventDefault();
      alert(errors.join('\n'));
    }
  });
})();

document.querySelectorAll('.toggle-pass').forEach(function(btn){
  btn.addEventListener('click', function(){
    var input = document.getElementById(btn.dataset.target);
    var icon = btn.querySelector('i');
    var isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    icon.classList.toggle('fa-eye', !isHidden);
    icon.classList.toggle('fa-eye-slash', isHidden);
  });
});
</script>

<?php $hide_footer = true; include 'includes/footer.php'; ?>
