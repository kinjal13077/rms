<?php
require_once 'includes/db_connect.php';
require_once 'includes/session.php';

if (isLoggedIn()) {
    header("Location: index.php");
    exit();
}

$errors = [];
$error_step = 1; // wizard step (1 personal, 2 address, 3 password) to reopen on error

// Records an error and remembers the earliest wizard step that needs fixing.
function addError(&$errors, &$error_step, $message, $step) {
    if (empty($errors) || $step < $error_step) {
        $error_step = $step;
    }
    $errors[] = $message;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $street = trim($_POST['street'] ?? '');
    $area = trim($_POST['area'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');

    // Step 1: personal details
    if ($full_name === '') {
        addError($errors, $error_step, "Full name is required.", 1);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        addError($errors, $error_step, "Please enter a valid email address.", 1);
    }
    if (!preg_match('/^[0-9]{10}$/', $phone)) {
        addError($errors, $error_step, "Please enter a valid 10-digit phone number.", 1);
    }
    // Step 2: address
    if ($street === '' || $city === '' || $state === '' || $country === '' || $pincode === '') {
        addError($errors, $error_step, "Please fill in the complete delivery address.", 2);
    }
    if ($pincode !== '' && !preg_match('/^[0-9]{4,10}$/', $pincode)) {
        addError($errors, $error_step, "Please enter a valid pincode.", 2);
    }
    // Step 3: password
    if (strlen($password) < 6) {
        addError($errors, $error_step, "Password must be at least 6 characters.", 3);
    }
    if ($password !== $confirm_password) {
        addError($errors, $error_step, "Passwords do not match.", 3);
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
            addError($errors, $error_step, "This email is already registered. Please login instead.", 1);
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
                addError($errors, $error_step, "Something went wrong. Please try again.", 3);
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
        <p class="auth-subtitle">Three quick steps and you're in.</p>

        <?php foreach ($errors as $error): ?>
            <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?php echo htmlspecialchars($error); ?></div>
        <?php endforeach; ?>

        <?php $old = function ($key, $default = '') { return htmlspecialchars($_POST[$key] ?? $default); }; ?>

        <form method="POST" action="register.php" autocomplete="off" class="reg-form" data-start-step="<?php echo (int) $error_step; ?>" novalidate>

            <div class="reg-steps" role="list" aria-label="Registration progress">
                <div class="reg-step" role="listitem" data-step="1">
                    <span class="reg-step-dot"><i class="fa-solid fa-user"></i><i class="fa-solid fa-check reg-step-done"></i></span>
                    <span class="reg-step-label">Personal</span>
                </div>
                <div class="reg-step" role="listitem" data-step="2">
                    <span class="reg-step-dot"><i class="fa-solid fa-location-dot"></i><i class="fa-solid fa-check reg-step-done"></i></span>
                    <span class="reg-step-label">Address</span>
                </div>
                <div class="reg-step" role="listitem" data-step="3">
                    <span class="reg-step-dot"><i class="fa-solid fa-lock"></i><i class="fa-solid fa-check reg-step-done"></i></span>
                    <span class="reg-step-label">Security</span>
                </div>
                <span class="reg-steps-track"><span class="reg-steps-fill"></span></span>
            </div>

            <!-- Step 1: personal details -->
            <section class="reg-panel" data-step="1">
                <div class="reg-panel-head">
                    <span class="reg-panel-kicker">Step 1 of 3</span>
                    <h3>Tell us about you</h3>
                </div>
                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-user field-icon"></i>
                        <input type="text" id="full_name" name="full_name" placeholder="e.g. Priya Sharma" required value="<?php echo $old('full_name'); ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-envelope field-icon"></i>
                        <input type="email" id="email" name="email" placeholder="you@example.com" required value="<?php echo $old('email'); ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label for="phone">Phone Number</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-phone field-icon"></i>
                        <input type="tel" id="phone" name="phone" placeholder="98765 43210" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" required value="<?php echo $old('phone'); ?>">
                    </div>
                </div>
            </section>

            <!-- Step 2: address -->
            <section class="reg-panel" data-step="2">
                <div class="reg-panel-head">
                    <span class="reg-panel-kicker">Step 2 of 3</span>
                    <h3>Where should we deliver?</h3>
                </div>
                <div class="form-group">
                    <label for="street">Street Address</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-road field-icon"></i>
                        <input type="text" id="street" name="street" placeholder="House no., building, street" required value="<?php echo $old('street'); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="area">Area / Locality <span class="optional">(optional)</span></label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-map field-icon"></i>
                            <input type="text" id="area" name="area" placeholder="e.g. Satellite" value="<?php echo $old('area'); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="city">City</label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-city field-icon"></i>
                            <input type="text" id="city" name="city" placeholder="e.g. Ahmedabad" required value="<?php echo $old('city'); ?>">
                        </div>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="state">State</label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-map-location-dot field-icon"></i>
                            <input type="text" id="state" name="state" placeholder="e.g. Gujarat" required value="<?php echo $old('state'); ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="country">Country</label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-earth-asia field-icon"></i>
                            <input type="text" id="country" name="country" placeholder="e.g. India" required value="<?php echo $old('country', 'India'); ?>">
                        </div>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="pincode">Pincode</label>
                        <div class="input-wrap">
                            <i class="fa-solid fa-hashtag field-icon"></i>
                            <input type="text" id="pincode" name="pincode" placeholder="e.g. 380015" inputmode="numeric" pattern="[0-9]{4,10}" maxlength="10" required value="<?php echo $old('pincode'); ?>">
                        </div>
                    </div>
                    <div class="form-group spacer" aria-hidden="true"></div>
                </div>
            </section>

            <!-- Step 3: password -->
            <section class="reg-panel" data-step="3">
                <div class="reg-panel-head">
                    <span class="reg-panel-kicker">Step 3 of 3</span>
                    <h3>Secure your account</h3>
                </div>
                <div class="reg-summary" aria-live="polite">
                    <div class="reg-summary-avatar" id="regAvatar">?</div>
                    <div class="reg-summary-text">
                        <strong id="regSumName">—</strong>
                        <span id="regSumEmail">—</span>
                        <span id="regSumAddr">—</span>
                    </div>
                    <button type="button" class="reg-summary-edit" data-goto="1" aria-label="Edit details"><i class="fa-solid fa-pen"></i></button>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-lock field-icon"></i>
                        <input type="password" name="password" id="password" placeholder="Min. 6 characters" minlength="6" required>
                        <button type="button" class="toggle-pass" data-target="password" aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
                    </div>
                    <div class="pw-meter" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                    <small class="pw-meter-label" id="pwLabel">Use 6+ characters with a mix of letters &amp; numbers</small>
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <div class="input-wrap">
                        <i class="fa-solid fa-lock field-icon"></i>
                        <input type="password" name="confirm_password" id="confirm_password" placeholder="Re-enter password" minlength="6" required>
                        <button type="button" class="toggle-pass" data-target="confirm_password" aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
                    </div>
                </div>
            </section>

            <div class="reg-nav">
                <button type="button" class="reg-back"><i class="fa-solid fa-arrow-left"></i> Back</button>
                <button type="button" class="btn reg-next">Continue <i class="fa-solid fa-arrow-right"></i></button>
                <button type="submit" class="btn reg-submit"><i class="fa-solid fa-user-plus"></i> Create Account</button>
            </div>
        </form>
        <div class="form-footer">
            Already have an account? <a href="login.php">Login here</a>
        </div>
    </div>
  </div>
</div>

<script>
(function(){
  var form = document.querySelector('.reg-form');
  if (!form) return;
  form.classList.add('js-steps');

  var panels = form.querySelectorAll('.reg-panel');
  var steps = form.querySelectorAll('.reg-step');
  var fill = form.querySelector('.reg-steps-fill');
  var btnBack = form.querySelector('.reg-back');
  var btnNext = form.querySelector('.reg-next');
  var btnSubmit = form.querySelector('.reg-submit');
  var total = panels.length;
  var current = 1;

  var rules = {
    full_name: function(v){ return v.trim() ? '' : 'Please enter your full name.'; },
    email: function(v){ return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.trim()) ? '' : 'Please enter a valid email address.'; },
    phone: function(v){ return /^[0-9]{10}$/.test(v.trim()) ? '' : 'Enter a valid 10-digit phone number.'; },
    street: function(v){ return v.trim() ? '' : 'Street address is required.'; },
    city: function(v){ return v.trim() ? '' : 'City is required.'; },
    state: function(v){ return v.trim() ? '' : 'State is required.'; },
    country: function(v){ return v.trim() ? '' : 'Country is required.'; },
    pincode: function(v){ return /^[0-9]{4,10}$/.test(v.trim()) ? '' : 'Enter a valid pincode.'; },
    password: function(v){ return v.length >= 6 ? '' : 'Password must be at least 6 characters.'; },
    confirm_password: function(v){ return v === form.password.value ? '' : 'Passwords do not match.'; }
  };

  function setError(input, msg){
    var group = input.closest('.form-group');
    var err = group.querySelector('.field-error');
    group.classList.toggle('has-error', !!msg);
    if (msg) {
      if (!err) {
        err = document.createElement('small');
        err.className = 'field-error';
        group.appendChild(err);
      }
      err.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + msg;
    } else if (err) {
      err.remove();
    }
  }

  function validateField(input){
    var rule = rules[input.name];
    if (!rule) return true;
    var msg = rule(input.value);
    setError(input, msg);
    return !msg;
  }

  function validateStep(n){
    var ok = true, firstBad = null;
    panels[n - 1].querySelectorAll('input').forEach(function(input){
      if (!validateField(input)) { ok = false; if (!firstBad) firstBad = input; }
    });
    if (firstBad) {
      firstBad.focus();
      var card = panels[n - 1];
      card.classList.remove('shake'); void card.offsetWidth; card.classList.add('shake');
    }
    return ok;
  }

  function fillSummary(){
    var name = form.full_name.value.trim();
    document.getElementById('regAvatar').textContent = name ? name.charAt(0).toUpperCase() : '?';
    document.getElementById('regSumName').textContent = name || '—';
    document.getElementById('regSumEmail').textContent = form.email.value.trim() + ' · ' + form.phone.value.trim();
    var addr = [form.city.value.trim(), form.state.value.trim(), form.pincode.value.trim()].filter(Boolean).join(', ');
    document.getElementById('regSumAddr').textContent = addr || '—';
  }

  function show(n, focus){
    current = n;
    panels.forEach(function(p, i){ p.classList.toggle('is-active', i + 1 === n); });
    steps.forEach(function(s, i){
      s.classList.toggle('is-active', i + 1 === n);
      s.classList.toggle('is-done', i + 1 < n);
    });
    fill.style.width = ((n - 1) / (total - 1) * 100) + '%';
    btnBack.style.display = n > 1 ? '' : 'none';
    btnNext.style.display = n < total ? '' : 'none';
    btnSubmit.style.display = n === total ? '' : 'none';
    if (n === total) fillSummary();
    if (focus !== false) {
      var first = panels[n - 1].querySelector('input');
      if (first) setTimeout(function(){ first.focus({ preventScroll: true }); }, 50);
    }
  }

  btnNext.addEventListener('click', function(){
    if (validateStep(current)) show(current + 1);
  });
  btnBack.addEventListener('click', function(){ if (current > 1) show(current - 1); });

  // Clicking a completed step (or the summary edit button) jumps back to it
  steps.forEach(function(s){
    s.addEventListener('click', function(){
      var n = +s.dataset.step;
      if (n < current) show(n);
    });
  });
  form.querySelector('.reg-summary-edit').addEventListener('click', function(){ show(1); });

  // Enter key moves to the next step instead of submitting early
  form.addEventListener('keydown', function(e){
    if (e.key === 'Enter' && e.target.tagName === 'INPUT' && current < total) {
      e.preventDefault();
      btnNext.click();
    }
  });

  // Live re-validation once a field has shown an error
  form.addEventListener('input', function(e){
    var group = e.target.closest('.form-group');
    if (group && group.classList.contains('has-error')) validateField(e.target);
    if (e.target.name === 'password') updateMeter(e.target.value);
  });

  form.addEventListener('submit', function(e){
    for (var n = 1; n <= total; n++) {
      if (!validateStep(n)) { e.preventDefault(); show(n, false); return; }
    }
    btnSubmit.classList.add('is-loading');
    btnSubmit.innerHTML = '<i class="fa-solid fa-circle-notch"></i> Creating account…';
  });

  // Password strength meter
  var meter = form.querySelectorAll('.pw-meter span');
  var pwLabel = document.getElementById('pwLabel');
  function updateMeter(v){
    var score = 0;
    if (v.length >= 6) score++;
    if (v.length >= 10) score++;
    if (/[A-Z]/.test(v) && /[a-z]/.test(v)) score++;
    if (/[0-9]/.test(v) && /[^A-Za-z0-9]/.test(v)) score++;
    var labels = ['Too short', 'Weak', 'Fair', 'Good', 'Strong'];
    var cls = ['', 'weak', 'fair', 'good', 'strong'];
    meter.forEach(function(bar, i){ bar.className = i < score ? cls[score] : ''; });
    pwLabel.textContent = v ? 'Strength: ' + labels[score] : 'Use 6+ characters with a mix of letters & numbers';
    pwLabel.className = 'pw-meter-label ' + (v ? cls[score] || 'weak' : '');
  }

  var start = parseInt(form.dataset.startStep, 10) || 1;
  show(Math.min(Math.max(start, 1), total), false);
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
