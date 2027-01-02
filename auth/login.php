<?php
/**
 * PAILA — Login POST Handler
 * Accepts: email/phone + password
 * Returns: role-based redirect on success, or back to login with error
 */
require_once '../config/db.php';
require_once '../config/session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../login/index.php');
    exit;
}

// The rider page keeps its security token in the rider session, so the check below must read that same session.
if (($_POST['from'] ?? '') === 'rider') define('PAILA_RIDER', true);

function fail(string $msg): never {
    // Send riders back to the rider sign-in page, everyone else to the customer one.
    $page = ($_POST['from'] ?? '') === 'rider' ? '../rider/login.php' : '../login/index.php';
    header('Location: ' . $page . '?error=' . urlencode($msg));
    exit;
}

require_once __DIR__ . '/../config/account_rules.php';

// 1. Collect & sanitise input
if (!paila_csrf_ok()) fail('Your session expired. Reload the page and try again.');
foreach (['identifier','password'] as $k) if (!is_string($_POST[$k] ?? '')) fail('Invalid input.');
$identifier  = trim($_POST['identifier'] ?? '');
$password    = $_POST['password']        ?? '';
$remember_me = !empty($_POST['remember_me']);

if ($identifier === '' || $password === '') {
    fail('Please fill in all fields.');
}

// 2. Look up user by email OR phone
$user = db_row(
    'SELECT user_id, full_name, email, password_hash, role, status
     FROM   users
     WHERE  (email = ? OR phone = ?)
     LIMIT  1',
    [$identifier, $identifier]
);

// 3. Verify password (five wrong tries lock the account for 15 minutes)
$lockKey = $user ? 'login:' . $user['user_id'] : 'login:' . strtolower($identifier);
if (login_locked($lockKey)) fail(PAILA_LOCKED);
if (!$user || !password_verify($password, $user['password_hash'])) {
    login_failed($lockKey);
    fail('Invalid email/phone or password.');
}

if ($user['role'] === 'admin') {
    fail('Admin accounts cannot sign in here. Use the Admin login page.');
}

// Each sign-in page takes only its own role: riders use the rider page, customers the customer page.
$isRider = ($_POST['from'] ?? '') === 'rider';
if ($isRider && $user['role'] !== 'rider') {
    fail('This is not a rider account. Customers must use the customer login page.');
}
if (!$isRider && $user['role'] !== 'customer') {
    fail('Rider accounts cannot sign in here. Use the Rider login page.');
}
// (PAILA_RIDER was already set at the top, so the rider gets the paila_rider cookie, not the customer one)

// 4. Check account status
if ($user['status'] !== 'active') {
    fail('Your account has been deactivated. Please contact support.');
}

// 5. Create session
login_passed($lockKey);
create_session($user);

// 6. Handle "Remember me"
if ($remember_me) {
    $token   = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+' . REMEMBER_DAYS . ' days'));

    db_exec(
        'UPDATE users SET remember_token = ?, remember_token_expires = ? WHERE user_id = ?',
        [hash('sha256', $token), $expires, $user['user_id']]
    );

    setcookie(remember_cookie(), $token,
              strtotime('+' . REMEMBER_DAYS . ' days'),
              '/', '', isset($_SERVER['HTTPS']), true);
}

// 7. Update last_login
db_exec('UPDATE users SET last_login = NOW() WHERE user_id = ?', [$user['user_id']]);

// 8. Redirect based on role
role_redirect($user['role']);
