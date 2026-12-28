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
    header('Location: ../login/index.php?error=' . urlencode($msg));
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

// 3. Verify password
if (!$user || !password_verify($password, $user['password_hash'])) {
    fail('Invalid email/phone or password.');
}

if ($user['role'] === 'admin') {
    fail('Admin accounts cannot sign in here. Use the Admin login page.');
}

// 4. Check account status
if ($user['status'] !== 'active') {
    fail('Your account has been deactivated. Please contact support.');
}

// 5. Create session
create_session($user);

// 6. Handle "Remember me"
if ($remember_me) {
    $token   = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+' . REMEMBER_DAYS . ' days'));

    db_exec(
        'UPDATE users SET remember_token = ?, remember_token_expires = ? WHERE user_id = ?',
        [hash('sha256', $token), $expires, $user['user_id']]
    );

    setcookie(REMEMBER_COOKIE, $token,
              strtotime('+' . REMEMBER_DAYS . ' days'),
              '/', '', isset($_SERVER['HTTPS']), true);
}

// 7. Update last_login
db_exec('UPDATE users SET last_login = NOW() WHERE user_id = ?', [$user['user_id']]);

// 8. Redirect based on role
role_redirect($user['role']);
