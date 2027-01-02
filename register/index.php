<?php
require_once '../config/session.php';

if (is_logged_in()) {
    $u = get_session_user();
    role_redirect($u['role']);
}

$error = $_GET['error'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Create Account — PAILA</title>
<link rel="shortcut icon" href="../assets/images/logos/paila.png" type="image/png" />
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
<link rel="stylesheet" href="register.css?v=20261229" />
</head>
<body>

  <div class="login-page">

    <div class="mobile-nav">
      <button class="hamburger" aria-label="Menu">&#9776;</button>
      <div class="brand">
        <img src="../assets/images/logos/paila.png" alt="PAILA" />
        <span class="brand-name">PAILA</span>
      </div>
      <div class="mobile-right">
        <button class="lang-m">EN &#9662;</button>
        <div class="cart-icon">&#128722;<span class="cart-badge">0</span></div>
      </div>
    </div>

    <div class="login-left">
      <img src="../assets/images/misc/signup-promo.png" alt="PAILA — Join PAILA, Start Your Shopping Journey." class="login-promo-full" />
    </div>

    <div class="login-right">
      <div class="login-top-bar">
        <button class="lang-select" type="button">
          EN
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6" /></svg>
        </button>
      </div>

      <div class="login-form-wrap register-wrap">
        <h2>Create <span class="accent">Account</span></h2>
        <p class="subtitle">Join PAILA and start shopping today</p>

        <?php if ($error): ?>
          <div class="alert error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form id="registerForm" action="../auth/register.php" method="POST" novalidate><input type="hidden" name="csrf" value="<?= paila_csrf_token() ?>">

          <div class="field" id="nameField">
            <label for="full_name">Full Name</label>
            <div class="input-wrap">
              <span class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" />
                </svg>
              </span>
              <input type="text" id="full_name" name="full_name" placeholder="Enter your full name" autocomplete="name" />
            </div>
            <div class="field-error">Please enter your full name.</div>
          </div>

          <div class="field" id="emailField">
            <label for="email">Email</label>
            <div class="input-wrap">
              <span class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="2" y="4" width="20" height="16" rx="2" /><path d="m22 6-10 7L2 6" />
                </svg>
              </span>
              <input type="email" id="email" name="email" placeholder="Enter your email" autocomplete="email" />
            </div>
            <div class="field-error">Please enter a valid email address.</div>
          </div>

          <div class="field" id="phoneField">
            <label for="phone">Phone <span style="color:var(--gray-400);font-weight:400;">(optional)</span></label>
            <div class="input-wrap">
              <span class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.68 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.32 1.85.55 2.81.68A2 2 0 0 1 22 16.92z" />
                </svg>
              </span>
              <input type="tel" id="phone" name="phone" placeholder="Enter your phone number" autocomplete="tel" />
            </div>
          </div>

          <div class="field" id="passwordField">
            <label for="password">Password</label>
            <div class="input-wrap">
              <span class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="3" y="11" width="18" height="11" rx="2" /><path d="M7 11V7a5 5 0 0 1 10 0v4" />
                </svg>
              </span>
              <input type="password" id="password" name="password" placeholder="Create a password (min. 8 characters)" autocomplete="new-password" />
              <button type="button" class="toggle-pw" data-target="password" aria-label="Show password">
                <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" /><circle cx="12" cy="12" r="3" />
                </svg>
                <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none">
                  <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" /><path d="M1 1l22 22" />
                </svg>
              </button>
            </div>
            <div class="pw-strength" id="pwStrength" data-level="0" aria-live="polite">
              <div class="pw-bars"><span></span><span></span><span></span></div>
              <div class="pw-meta"><span class="pw-label" id="pwLabel"></span><span class="pw-hint" id="pwHint"></span></div>
            </div>
            <div class="field-error">Use 8+ characters with an uppercase letter, a number and a special character.</div>
          </div>

          <div class="field" id="confirmField">
            <label for="confirm">Confirm Password</label>
            <div class="input-wrap">
              <span class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="3" y="11" width="18" height="11" rx="2" /><path d="M7 11V7a5 5 0 0 1 10 0v4" />
                </svg>
              </span>
              <input type="password" id="confirm" name="confirm" placeholder="Re-enter your password" autocomplete="new-password" />
              <button type="button" class="toggle-pw" data-target="confirm" aria-label="Show password">
                <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" /><circle cx="12" cy="12" r="3" />
                </svg>
                <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none">
                  <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" /><path d="M1 1l22 22" />
                </svg>
              </button>
            </div>
            <div class="field-error">Passwords do not match.</div>
          </div>

          <label class="terms-row">
            <input type="checkbox" id="terms" required />
            <span>I agree to PAILA's <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a></span>
          </label>

          <button type="submit" class="login-btn" id="registerSubmitBtn">Create Account</button>

          <p class="create-account">
            Already have an account?
            <a href="../login/index.php">Login</a>
          </p>
        </form>
      </div>
    </div>

  </div>

  <script src="../assets/js/paila-email-check.js"></script>
  <script src="register.js"></script>
</body>
</html>
