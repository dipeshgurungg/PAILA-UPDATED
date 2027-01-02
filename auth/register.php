<?php
/**
 * PAILA — Registration POST Handler
 * Public registration always creates a "customer" role account.
 */
require_once '../config/db.php';
require_once '../config/session.php';
require_once '../config/account_rules.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../register/index.php');
    exit;
}

function fail_reg(string $msg): never {
    header('Location: ../register/index.php?error=' . urlencode($msg));
    exit;
}

if (!paila_csrf_ok()) fail_reg('Your session expired. Reload the page and try again.');
foreach (['full_name','email','phone','password','confirm'] as $k) if (!is_string($_POST[$k] ?? '')) fail_reg('Invalid input.');

// 1. Collect input
$full_name = trim($_POST['full_name'] ?? '');
$email     = trim(strtolower($_POST['email'] ?? ''));
$phone     = trim($_POST['phone'] ?? '') ?: null;
$password  = $_POST['password']  ?? '';
$confirm   = $_POST['confirm']   ?? '';

// 2. Validate
if ($full_name === '' || $email === '' || $password === '') {
    fail_reg('All required fields must be filled.');
}
if (mb_strlen($full_name) < 2 || mb_strlen($full_name) > 100 || preg_match('/[<>]/', $full_name)) {
    fail_reg('Please enter your name (2 to 100 characters).');
}
if ($bad = name_problem($full_name)) {
    fail_reg($bad);
}
if ($phone !== null && !preg_match('/^9[78][0-9]{8}$/D', $phone)) {
    fail_reg('Enter a valid phone number: 10 digits, starting with 98 or 97.');
}
if ($bad = email_problem($email)) {
    fail_reg($bad);
}
if ($bad = password_problem($password)) {
    fail_reg($bad);
}
if ($password !== $confirm) {
    fail_reg('Passwords do not match.');
}

// 3. Check uniqueness
if (db_row('SELECT user_id FROM users WHERE email = ? LIMIT 1', [$email])) { fail_reg('An account with this email already exists.'); }

if ($phone !== null && db_row('SELECT user_id FROM users WHERE phone = ? LIMIT 1', [$phone])) {
    fail_reg('An account with this phone number already exists.');
}

// 4. Hash password & insert (role is ALWAYS "customer" for public registration)
$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
db_exec(
    'INSERT INTO users (full_name, email, phone, password_hash, role, status)
     VALUES (?, ?, ?, ?, "customer", "active")',
    [$full_name, $email, $phone, $hash]
);

$new_user_id = (int)db_insert_id();

// 5. Auto-create cart & wishlist for the new customer
db_exec('INSERT INTO carts (user_id) VALUES (?)', [$new_user_id]);
db_exec('INSERT INTO wishlists (user_id) VALUES (?)', [$new_user_id]);

// 6. Create session & redirect straight to the homepage
create_session([
    'user_id'   => $new_user_id,
    'full_name' => $full_name,
    'email'     => $email,
    'role'      => 'customer',
]);
header('Location: ../index.html?welcome=1');
exit;
