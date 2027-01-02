<?php
/**
 * PAILA — Google OAuth 2.0 Login Handler
 *
 * Flow:
 *   1. No `code` in URL  → redirect user to Google's consent screen
 *   2. `code` present    → exchange it for an access token, fetch the
 *                          user's Google profile, find-or-create the
 *                          matching PAILA account, create a session,
 *                          and redirect based on role.
 *
 * Requires GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET to be set in
 * config/google-oauth.php. Until then, this safely falls back to a
 * clear "not configured" message instead of pretending to work.
 */
require_once '../config/db.php';
require_once '../config/session.php';
require_once '../config/google-oauth.php';

// Admin mode (?admin=1 from the admin login page): sign-in only, never creates an
// account, only existing role='admin' users get through, errors go back to the admin page.
// The flag rides in the session so the SAME redirect URI (already registered in Google
// Cloud) keeps working — no second callback to configure.
$adminMode = isset($_GET['admin']);
$verifyMode = isset($_GET['verify']); // a signed-in customer proving who they are again

function google_fail(string $msg): never {
    global $adminMode;
    header('Location: ' . ($adminMode ? '../admin/login.php' : '../login/index.php') . '?error=' . urlencode($msg));
    exit;
}

// ── 0. Guard: refuse to run without real credentials ────────────
if (!google_oauth_configured()) {
    google_fail('Google login is not configured yet. Please use email & password.');
}

// ── 0b. Guard: refuse to run without the curl extension. XAMPP ships
//       with it disabled by default (;extension=curl in php.ini) — without
//       this check, a missing curl_init() is an uncaught fatal error that
//       shows a raw server error page instead of a real message.
if (!function_exists('curl_init')) {
    error_log('PAILA Google OAuth: PHP curl extension is not enabled.');
    google_fail('Google login is temporarily unavailable (server misconfigured). Please use email & password.');
}

// ── STEP 1: No authorization code yet → send user to Google ─────
if (!isset($_GET['code'])) {
    // CSRF protection: random state, verified on callback
    $state = bin2hex(random_bytes(16));
    paila_session_start();
    $_SESSION['google_oauth_state'] = $state;
    $_SESSION['google_oauth_admin'] = $adminMode ? 1 : 0;
    $_SESSION['google_oauth_verify'] = $verifyMode && is_logged_in() ? (int) $_SESSION['user_id'] : 0;

    $params = http_build_query([
        'client_id'     => GOOGLE_CLIENT_ID,
        'redirect_uri'  => GOOGLE_REDIRECT_URI,
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
    ]);

    header('Location: ' . GOOGLE_AUTH_URL . '?' . $params);
    exit;
}

// ── STEP 2: Google redirected back with a code ───────────────────
paila_session_start();
$adminMode = !empty($_SESSION['google_oauth_admin']);
unset($_SESSION['google_oauth_admin']);

// Verify CSRF state
$state = $_GET['state'] ?? '';
if (empty($_SESSION['google_oauth_state']) || $state !== $_SESSION['google_oauth_state']) {
    google_fail('Google login failed (invalid state). Please try again.');
}
unset($_SESSION['google_oauth_state']);

// Exchange the authorization code for an access token
$tokenResponse = curl_post(GOOGLE_TOKEN_URL, [
    'code'          => $_GET['code'],
    'client_id'     => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'grant_type'    => 'authorization_code',
]);

$tokenData = json_decode($tokenResponse, true);
if (empty($tokenData['access_token'])) {
    error_log('PAILA Google OAuth: token exchange failed — ' . $tokenResponse);
    google_fail('Google login failed. Please try again or use email & password.');
}

// Fetch the user's Google profile
$profileJson = curl_get(GOOGLE_USERINFO_URL, $tokenData['access_token']);
$profile = json_decode($profileJson, true);

if (empty($profile['sub']) || empty($profile['email'])) {
    error_log('PAILA Google OAuth: profile fetch failed — ' . $profileJson);
    google_fail('Could not retrieve your Google profile. Please try again.');
}

if ($adminMode && empty($profile['email_verified'])) {
    google_fail('Your Google email address is not verified.');
}

$googleId = $profile['sub'];
$email    = strtolower(trim($profile['email']));
$name     = $profile['name'] ?? explode('@', $email)[0];
$picture  = $profile['picture'] ?? null;

$verify = (int) ($_SESSION['google_oauth_verify'] ?? 0);
unset($_SESSION['google_oauth_verify']);
if ($verify) {
    $same = is_logged_in() && (int) $_SESSION['user_id'] === $verify
        && db_val('SELECT google_id FROM users WHERE user_id = ?', [$verify]) === $googleId;
    if ($same) $_SESSION['google_verified'] = ['user' => $verify, 'at' => time()];
    header('Location: ../user/dashboard.php' . ($same ? '?google=verified' : '?google=failed') . '#settings');
    exit;
}

// ── STEP 3: Find or create the matching PAILA user ───────────────
if ($adminMode) {
    // Admin: must already exist with role = admin (matched by Google id or verified email).
    $user = db_row(
        "SELECT user_id, full_name, email, role, status, google_id FROM users
         WHERE role = 'admin' AND (google_id = ? OR email = ?) LIMIT 1",
        [$googleId, $email]
    );
    if (!$user) {
        google_fail('This Google account is not authorized for the admin panel.');
    }
    if (empty($user['google_id'])) {
        db_exec('UPDATE users SET google_id = ? WHERE user_id = ?', [$googleId, $user['user_id']]);
    }
} else {
    // a) Already linked by google_id?
    $user = db_row('SELECT user_id, full_name, email, role, status FROM users WHERE google_id = ? LIMIT 1', [$googleId]);

    if (!$user) {
        // b) Existing account with the same email? Link it.
        $user = db_row('SELECT user_id, full_name, email, role, status FROM users WHERE email = ? LIMIT 1', [$email]);

        if ($user) {
            if (empty($profile['email_verified'])) google_fail('Your Google email address is not verified.');
            // Sign-up never proved who owned this email, so a password set earlier may be someone else's.
            db_exec('UPDATE users SET password_hash = ?, remember_token = NULL, remember_token_expires = NULL WHERE user_id = ?',
                    [password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT), $user['user_id']]);
            db_exec('UPDATE users SET google_id = ?, profile_image = COALESCE(profile_image, ?) WHERE user_id = ?',
                    [$googleId, $picture, $user['user_id']]);
        } else {
            // c) Brand new user — create as "customer"
            $randomPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost' => 12]);
            db_exec(
                'INSERT INTO users (full_name, email, password_hash, role, status, google_id, profile_image)
                 VALUES (?, ?, ?, "customer", "active", ?, ?)',
                [$name, $email, $randomPassword, $googleId, $picture]
            );
            $newId = db_insert_id();
            db_exec('INSERT INTO carts (user_id) VALUES (?)', [$newId]);
            db_exec('INSERT INTO wishlists (user_id) VALUES (?)', [$newId]);

            $user = ['user_id' => $newId, 'full_name' => $name, 'email' => $email, 'role' => 'customer', 'status' => 'active'];
        }
    }
}

if ($user['status'] !== 'active') {
    google_fail('Your account has been deactivated. Please contact support.');
}

if (!$adminMode && $user['role'] === 'admin') google_fail('Please use the admin login page.');
if (!$adminMode && $user['role'] === 'rider') google_fail('Rider accounts cannot sign in here. Use the Rider login page.');

// ── STEP 4: Create session & redirect ─────────────────────────────
if ($adminMode) switch_to_admin_session();
create_session($user);
db_exec('UPDATE users SET last_login = NOW() WHERE user_id = ?', [$user['user_id']]);
if ($adminMode) {
    header('Location: ../admin/index.php');
    exit;
}
role_redirect($user['role']);

// ─────────────────────────────────────────────────────────────────
// Small cURL helpers (no external dependencies required)
// ─────────────────────────────────────────────────────────────────
function curl_post(string $url, array $fields): string
{
    $ch = curl_init($url);
    if ($ch === false) return '';
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $result = curl_exec($ch);
    curl_close($ch);
    return $result ?: '';
}

function curl_get(string $url, string $bearerToken): string
{
    $ch = curl_init($url);
    if ($ch === false) return '';
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $bearerToken],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $result = curl_exec($ch);
    curl_close($ch);
    return $result ?: '';
}
