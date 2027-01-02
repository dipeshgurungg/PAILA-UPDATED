<?php
require_once __DIR__ . '/auth.php';

// Only an active rider skips the form; anyone else can sign in as a rider here.
if (current_rider()) {
    header('Location: index.php');
    exit;
}

$error   = $_GET['error'] ?? '';
$message = '';
// Forgotten passwords are reset by the Admin (Riders > Edit).
if (($_GET['msg'] ?? '') === 'logged_out') {
    $message = 'You have been logged out successfully.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Rider Login — PAILA</title>
<link rel="shortcut icon" href="../assets/images/logos/paila.png" type="image/png" />
<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
<link rel="stylesheet" href="login.css" />
</head>
<body>

  <div class="login-page">

    <!-- Mobile top bar (shown ≤640px only) -->
    <div class="mobile-nav">
            <div class="brand">
        <img src="../assets/images/logos/paila.png" alt="PAILA" />
        <span class="brand-name">PAILA</span>
      </div>
          </div>

    <!-- LEFT PANEL — promo image contains the full PAILA branding -->
    <div class="login-left">
      <img src="../assets/images/misc/admin-login-promo.png" alt="PAILA — Shop More, Worry Less." class="login-promo-full" />
    </div>

    <!-- RIGHT PANEL -->
    <div class="login-right">
      <div class="login-form-wrap">
        <h2>Welcome <span class="accent">Rider!</span></h2>
        <p class="subtitle">Login to your PAILA account</p>

        <?php if ($error): ?>
          <div class="alert error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($message): ?>
          <div class="alert success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form id="loginForm" action="../auth/login.php" method="POST" novalidate><input type="hidden" name="csrf" value="<?= paila_csrf_token() ?>">
          <input type="hidden" name="from" value="rider" />

          <div class="field" id="identifierField">
            <label for="identifier">Email or Phone</label>
            <div class="input-wrap">
              <span class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                  <circle cx="12" cy="7" r="4" />
                </svg>
              </span>
              <input type="text" id="identifier" name="identifier"
                     placeholder="Enter your email or phone" autocomplete="username" />
            </div>
            <div class="field-error">Please enter your email or phone number.</div>
          </div>

          <div class="field" id="passwordField">
            <label for="password">Password</label>
            <div class="input-wrap">
              <span class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="3" y="11" width="18" height="11" rx="2" />
                  <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                </svg>
              </span>
              <input type="password" id="password" name="password"
                     placeholder="Enter your password" autocomplete="current-password" />
              <button type="button" class="toggle-pw" aria-label="Show password">
                <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                  <circle cx="12" cy="12" r="3" />
                </svg>
                <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none">
                  <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.5 18.5 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24" />
                  <path d="M1 1l22 22" />
                </svg>
              </button>
            </div>
            <div class="field-error">Please enter your password.</div>
          </div>

          <div class="form-row">
            <label class="remember-label">
              <input type="checkbox" name="remember_me" checked />
              Remember me
            </label>
          </div>

          <button type="submit" class="login-btn" id="loginSubmitBtn">Login</button>

          <p class="create-account">Forgot your password? Ask the PAILA Admin to set a new one.</p>

          <p class="create-account">
            Not a rider?
            <a href="../login/index.php">Customer login</a>
          </p>
        </form>
      </div>
    </div>

  </div>

  <script src="login.js"></script>
</body>
</html>
