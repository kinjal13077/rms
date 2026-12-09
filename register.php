<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';

if (isLoggedIn()) {
    header("Location: index.php");
    exit();
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    $street = trim($_POST['street'] ?? '');
    $area = trim($_POST['area'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');

    if (empty($full_name) || empty($email) || empty($phone) || empty($password)) {
        $errors[] = "All fields are required.";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format.";
    }
    if (!preg_match('/^[0-9]{10}$/', $phone)) {
        $errors[] = "Please enter a valid 10-digit phone number.";
    }
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match.";
    }
    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters.";
    }
    if (empty($street) || empty($city) || empty($state) || empty($country) || empty($pincode)) {
        $errors[] = "Please fill in the complete delivery address.";
    }
    if (!empty($pincode) && !preg_match('/^[0-9]{4,10}$/', $pincode)) {
        $errors[] = "Please enter a valid pincode.";
    }

    $address = $street;
    if ($area !== '') $address .= ', ' . $area;
    $address .= ', ' . $city . ', ' . $state . ', ' . $country . ' - ' . $pincode;

    if (empty($errors)) {
        // Check duplicate email using prepared statement
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $errors[] = "Email already registered. Please login.";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt2 = $conn->prepare("INSERT INTO users (full_name, email, phone, password, address, role) VALUES (?, ?, ?, ?, ?, 'customer')");
            $stmt2->bind_param("sssss", $full_name, $email, $phone, $hashed_password, $address);
            if ($stmt2->execute()) {
                $stmt2->close();
                $stmt->close();
                $_SESSION['flash_success'] = "Registration successful! Please login with your new account.";
                $_SESSION['flash_email'] = $email;
                header("Location: login.php");
                exit();
            } else {
                $errors[] = "Something went wrong. Please try again.";
            }
            $stmt2->close();
        }
        $stmt->close();
    }
}

$page_title = "Register";
include 'includes/header.php';
?>

<div class="auth-page">
  <div class="auth-visual">
    <i class="fa-solid fa-utensils auth-visual-icon"></i>
    <h1>Join the <span>Tasty Bites</span> family</h1>
    <p>Create your free account to order your favourite dishes online, track every order, and reserve a table in seconds.</p>
    <ul class="auth-visual-list">
      <li><i class="fa-solid fa-bowl-food"></i> Browse our full menu &amp; order online</li>
      <li><i class="fa-solid fa-calendar-check"></i> Reserve a table instantly</li>
      <li><i class="fa-solid fa-receipt"></i> Track your order history anytime</li>
    </ul>
    <div class="auth-stats">
      <div><strong>40+</strong><span>Dishes</span></div>
      <div><strong>4.8 <i class="fa-solid fa-star"></i></strong><span>Rating</span></div>
      <div><strong>7</strong><span>Days open</span></div>
    </div>
  </div>

  <div class="auth-panel">
    <div class="form-wrapper">
        <div class="auth-badge-wrap"><span class="auth-badge"><i class="fa-solid fa-wand-magic-sparkles"></i> New here? Join free</span></div>
        <h2>Create an Account</h2>
        <p class="auth-subtitle">It's quick, free, and only takes a minute.</p>

        <?php foreach ($errors as $error): ?>
            <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($error); ?></div>
        <?php endforeach; ?>

        <form method="POST" action="register.php" autocomplete="off">
            <div class="form-group">
                <label>Full Name</label>
                <div class="input-wrap">
                    <i class="fa-solid fa-user field-icon"></i>
                    <input type="text" name="full_name" placeholder="e.g. Priya Sharma" required value="<?php echo isset($_POST['full_name']) ? htmlspecialchars($_POST['full_name']) : ''; ?>">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Email Address</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-envelope field-icon"></i>
                        <input type="email" name="email" placeholder="you@example.com" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Phone Number</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-phone field-icon"></i>
                        <input type="tel" name="phone" placeholder="98765 43210" pattern="[0-9]{10}" maxlength="10" title="Enter a 10-digit phone number" required value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>">
                    </div>
                </div>
            </div>
            <div class="address-section">
                <label class="section-label"><i class="fa-solid fa-location-dot"></i> Delivery Address</label>

                <div class="form-group">
                    <label>Street Address</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-road field-icon"></i>
                        <input type="text" name="street" placeholder="House no., building, street" required value="<?php echo isset($_POST['street']) ? htmlspecialchars($_POST['street']) : ''; ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Area / Locality</label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-map field-icon"></i>
                            <input type="text" name="area" placeholder="e.g. Satellite" value="<?php echo isset($_POST['area']) ? htmlspecialchars($_POST['area']) : ''; ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>City</label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-city field-icon"></i>
                            <input type="text" name="city" placeholder="e.g. Ahmedabad" required value="<?php echo isset($_POST['city']) ? htmlspecialchars($_POST['city']) : ''; ?>">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>State</label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-map-location-dot field-icon"></i>
                            <input type="text" name="state" placeholder="e.g. Gujarat" required value="<?php echo isset($_POST['state']) ? htmlspecialchars($_POST['state']) : ''; ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Country</label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-earth-asia field-icon"></i>
                            <input type="text" name="country" placeholder="e.g. India" required value="<?php echo isset($_POST['country']) ? htmlspecialchars($_POST['country']) : 'India'; ?>">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>Pincode</label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-hashtag field-icon"></i>
                            <input type="text" name="pincode" placeholder="e.g. 380015" inputmode="numeric" pattern="[0-9]{4,10}" maxlength="10" required value="<?php echo isset($_POST['pincode']) ? htmlspecialchars($_POST['pincode']) : ''; ?>">
                        </div>
                    </div>
                    <div class="form-group spacer" aria-hidden="true"></div>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Password</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-lock field-icon"></i>
                        <input type="password" name="password" id="password" placeholder="Min. 6 characters" minlength="6" required>
                        <button type="button" class="toggle-pass" data-target="password" aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
                    </div>
                </div>
                <div class="form-group">
                    <label>Confirm Password</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-lock field-icon"></i>
                        <input type="password" name="confirm_password" id="confirm_password" placeholder="Re-enter password" minlength="6" required>
                        <button type="button" class="toggle-pass" data-target="confirm_password" aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
                    </div>
                </div>
            </div>
            <button type="submit" class="btn" style="width:100%;"><i class="fa-solid fa-user-plus"></i> Create Account</button>
        </form>
        <div class="form-footer">
            Already have an account? <a href="login.php">Login here</a>
        </div>
    </div>
  </div>
</div>

<script>
(function(){
  var form = document.querySelector('.form-wrapper form');
  form.addEventListener('submit', function(e){
    var errors = [];
    var fullName = form.full_name.value.trim();
    var email = form.email.value.trim();
    var phone = form.phone.value.trim();
    var password = form.password.value;
    var confirmPassword = form.confirm_password.value;
    var street = form.street.value.trim();
    var city = form.city.value.trim();
    var state = form.state.value.trim();
    var country = form.country.value.trim();
    var pincode = form.pincode.value.trim();

    if (!fullName) errors.push("Full name is required.");
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.push("Please enter a valid email address.");
    if (!/^[0-9]{10}$/.test(phone)) errors.push("Please enter a valid 10-digit phone number.");
    if (!street || !city || !state || !country || !pincode) errors.push("Please fill in the complete delivery address.");
    if (!/^[0-9]{4,10}$/.test(pincode)) errors.push("Please enter a valid pincode.");
    if (password.length < 6) errors.push("Password must be at least 6 characters.");
    if (password !== confirmPassword) errors.push("Passwords do not match.");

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
