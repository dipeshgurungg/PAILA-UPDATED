<?php
/**
 * PAILA — Admin Login POST Handler
 * Same checks as auth/login.php, but only accounts with role = 'admin' get in,
 * and every failure goes back to the admin login page (not the customer one).
 */
define('PAILA_ADMIN', true);
require_once '../config/db.php';
require_once '../config/session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../admin/login.php');
    exit;
}

function fail(string $msg): never {
    header('Location: ../admin/login.php?error=' . urlencode($msg));
    exit;
}

if (!paila_csrf_ok()) fail('Your session expired. Reload the page and try again.');
foreach (['identifier','password'] as $k) if (!is_string($_POST[$k] ?? '')) fail('Invalid input.');
$identifier  = trim($_POST['identifier'] ?? '');
$password    = $_POST['password']        ?? '';
$remember_me = !empty($_POST['remember_me']);

if ($identifier === '' || $password === '') {
    fail('Please fill in all fields.');
}

$user = db_row(
    'SELECT user_id, full_name, email, password_hash, role, status
     FROM   users
     WHERE  email = ?
     LIMIT  1',
    [$identifier]
);

// Five wrong tries lock this email for 15 minutes (counter file outside the web folder).
$lock = sys_get_temp_dir() . '/paila_admin_lock_' . hash('sha256', strtolower($identifier) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
$fh = fopen($lock, 'c+');
if (!$fh || !flock($fh, LOCK_EX)) fail('Login is temporarily unavailable.');
[$tries, $until] = array_map('intval', explode(' ', stream_get_contents($fh) . ' 0 0'));
if ($until > time()) fail('Too many attempts. Try again in 15 minutes.');
if (!$user || !password_verify($password, $user['password_hash']) || $user['role'] !== 'admin') {
    $tries = ($until ? 0 : $tries) + 1;
    ftruncate($fh, 0); rewind($fh);
    fwrite($fh, $tries . ' ' . ($tries >= 5 ? time() + 900 : 0));
    fail('Invalid email or password.');
}
ftruncate($fh, 0); fclose($fh);
if ($user['status'] !== 'active') {
    fail('This admin account has been deactivated.');
}

create_session($user);

// No remember cookie for admins: it would bypass the idle sign-out and overwrite a customer's cookie.

db_exec('UPDATE users SET last_login = NOW() WHERE user_id = ?', [$user['user_id']]);

header('Location: ../admin/index.php');
exit;
