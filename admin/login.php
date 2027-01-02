<?php
require_once '../config/session.php';

// Already signed in as an admin? Straight to the panel. (Anyone else sees the form,
// so an admin can sign in even if a customer session is open in this browser.)
if (is_logged_in()) {
    $u = get_session_user();
    if ($u['role'] === 'admin') {
        header('Location: index.php');
        exit;
    }
}

$error   = $_GET['error'] ?? '';
$message = '';
if (($_GET['msg'] ?? '') === 'logged_out') {
    $message = 'You have been logged out successfully.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>Admin Login — PAILA</title>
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
      <button class="hamburger" aria-label="Menu">&#9776;</button>
      <div class="brand">
        <img src="../assets/images/logos/paila.png" alt="PAILA" />
        <span class="brand-name">PAILA</span>
      </div>
      <div class="mobile-right">
        <button class="lang-m">EN &#9662;</button>
      </div>
    </div>

    <!-- LEFT PANEL — promo image contains the full PAILA branding -->
    <div class="login-left">
      <img src="../assets/images/misc/admin-login-promo.png" alt="PAILA Admin" class="login-promo-full" />
    </div>

    <!-- RIGHT PANEL -->
    <div class="login-right">
      <div class="login-top-bar">
        <button class="lang-select" type="button">
          EN
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M6 9l6 6 6-6" />
          </svg>
        </button>
      </div>

      <div class="login-form-wrap">
        <h2>Welcome <span class="accent">Admin!</span></h2>
        <p class="subtitle">Login to your PAILA admin panel</p>

        <?php if ($error): ?>
          <div class="alert error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($message): ?>
          <div class="alert success"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form id="loginForm" action="../auth/admin-login.php" method="POST" novalidate><input type="hidden" name="csrf" value="<?= paila_csrf_token() ?>">

          <div class="field" id="identifierField">
            <label for="identifier">Email</label>
            <div class="input-wrap">
              <span class="input-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                  <circle cx="12" cy="7" r="4" />
                </svg>
              </span>
              <input type="text" id="identifier" name="identifier"
                     placeholder="Enter your email" autocomplete="username" />
            </div>
            <div class="field-error">Please enter your email.</div>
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
              <input type="checkbox" name="remember_me" />
              Remember me
            </label>
            <a href="#" class="forgot-link" id="forgotLink">Forgot Password?</a>
          </div>

          <button type="submit" class="login-btn" id="loginSubmitBtn">Login</button>

          <div class="or-divider">or continue with</div>

          <button type="button" class="social-btn" onclick="window.location.href='../auth/google-login.php?admin=1'">
            <svg viewBox="0 0 24 24">
              <path fill="#4285F4" d="M23.5 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47a5.54 5.54 0 0 1-2.4 3.63v3h3.87c2.27-2.09 3.56-5.17 3.56-8.87z"/>
              <path fill="#34A853" d="M12 24c3.24 0 5.95-1.07 7.93-2.91l-3.87-3a7.4 7.4 0 0 1-11-3.9H1.08v3.09A12 12 0 0 0 12 24z"/>
              <path fill="#FBBC05" d="M5.07 14.19a7.2 7.2 0 0 1 0-4.38V6.72H1.08a12 12 0 0 0 0 10.56z"/>
              <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42A11.85 11.85 0 0 0 12 0 12 12 0 0 0 1.08 6.72l3.99 3.09A7.16 7.16 0 0 1 12 4.75z"/>
            </svg>
            Continue with Google
          </button>

          <p class="create-account">
            Not an admin?
            <a href="../login/index.php">Customer login</a>
          </p>
        </form>
      </div>
    </div>

  </div>

  <script src="login.js"></script>
</body>
</html>
