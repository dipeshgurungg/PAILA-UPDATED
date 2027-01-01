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

function fail(string $msg): never {
    // Send riders back to the rider sign-in page, everyone else to the customer one.
    $page = ($_POST['from'] ?? '') === 'rider' ? '../rider/login.php' : '../login/index.php';
    header('Location: ' . $page . '?error=' . urlencode($msg));
    exit;
}

// 1. Collect & sanitise input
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

// Five wrong passwords lock that email/phone for 15 minutes.
$failKey = 'login_fail_' . sha1(strtolower($identifier));
try { $tries = json_decode((string)db_val('SELECT setting_value FROM app_settings WHERE setting_key=?', [$failKey]), true) ?: ['n'=>0, 'at'=>0]; } catch (mysqli_sql_exception) { $tries = null; }
if ($tries && time() - $tries['at'] > 900) $tries = ['n'=>0, 'at'=>0];
if ($tries && $tries['n'] >= 5) fail('Too many wrong tries. Wait 15 minutes and try again.');

// 3. Verify password
if (!$user || !password_verify($password, $user['password_hash'])) {
    if ($tries) db_exec('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$failKey, json_encode(['n'=>$tries['n'] + 1, 'at'=>time()])]);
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
if ($isRider) define('PAILA_RIDER', true); // rider gets the paila_rider cookie, not the customer one

// 4. Check account status
if ($user['status'] !== 'active') {
    fail('Your account has been deactivated. Please contact support.');
}

// 5. Create session
if ($tries && $tries['n']) db_exec('DELETE FROM app_settings WHERE setting_key=?', [$failKey]);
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
