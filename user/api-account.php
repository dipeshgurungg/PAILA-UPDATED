<?php
// Account Settings: profile details of the signed-in customer.
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/account_rules.php';

function account_fail(string $error, string $field = 'form', int $code = 422): never
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $error, 'field' => $field]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') account_fail('Method not allowed.', 'form', 405);
$b = json_body();
$text = fn(string $k): string => is_string($b[$k] ?? null) ? trim($b[$k]) : '';

try {
    if ($text('action') !== 'profile') account_fail('Unknown request.');

    $user  = db_row('SELECT email, phone, password_hash, google_id FROM users WHERE user_id=?', [$userId]);
    $name  = $text('name');
    $email = strtolower($text('email'));
    $phone = preg_replace('/^(\+?977)(?=9\d{9}$)/', '', preg_replace('/[\s-]/', '', $text('phone')));
    $street = $text('street');
    $city   = $text('city');

    if (mb_strlen($name) < 2 || mb_strlen($name) > 100 || preg_match('/[<>]/', $name)) account_fail('Enter your full name.', 'name');
    if ($bad = name_problem($name)) account_fail($bad, 'name');
    if (strlen($email) > 150) account_fail('Enter a valid email address.', 'email');
    if ($email !== strtolower((string) $user['email']) && ($bad = email_problem($email))) account_fail($bad, 'email');
    if ($phone !== '' && !preg_match('/^9[78]\d{8}$/D', $phone)) account_fail('Enter a 10-digit number starting with 98 or 97.', 'phone');
    if (mb_strlen($street) > 255 || preg_match('/[<>]/', $street)) account_fail('Enter a shorter, plain address.', 'street');

    $emailChanged = $email !== strtolower((string) $user['email']);
    $phoneChanged = $phone !== (string) $user['phone'];
    if ($emailChanged && $user['google_id']) account_fail('This email comes from your Google account and can’t be changed here.', 'email');
    // Changing how you sign in needs your password. Google accounts have no known password.
    if (($emailChanged || $phoneChanged) && !google_verified($userId)) {
        if (password_locked("account:$userId")) account_fail(PAILA_LOCKED, 'password', 429);
        if (!password_verify($text('password'), $user['password_hash'])) {
            if ($text('password') !== '') password_failed("account:$userId");
            account_fail('Enter your current password to change your email or phone.', 'password', 403);
        }
        password_passed("account:$userId");
    }
    if ($emailChanged && db_val('SELECT 1 FROM users WHERE email=? AND user_id<>?', [$email, $userId])) account_fail('Another account already uses this email.', 'email', 409);
    if ($phoneChanged && $phone !== '' && db_val('SELECT 1 FROM users WHERE phone=? AND user_id<>?', [$phone, $userId])) account_fail('Another account already uses this number.', 'phone', 409);

    $address = db_row('SELECT address_id, street_address, city FROM addresses WHERE user_id=? AND COALESCE(label,\'\') <> \'~deleted~\' ORDER BY is_default DESC, address_id DESC LIMIT 1', [$userId]);
    $area = null;
    if ($city === '' && $address && $street === $address['street_address']) $city = $address['city']; // address left as it was
    if ($street !== '' || $address) {
        if ($street === '') account_fail('Enter your address.', 'street');
        $area = db_val("SELECT service_area_id FROM service_areas WHERE city_name=? AND status='active'", [$city]);
        // An unchanged city stays valid even if delivery there is now switched off.
        if (!$area && (!$address || $city !== $address['city'])) account_fail('Choose a city we deliver to.', 'city');
    }

    getDB()->begin_transaction();
    db_exec('UPDATE users SET full_name=?, email=?, phone=? WHERE user_id=?', [$name, $email, $phone ?: null, $userId]);
    if ($address && ($street !== $address['street_address'] || $city !== $address['city'])) {
        // The old map pin no longer matches the new address.
        db_exec('UPDATE addresses SET street_address=?, city=?, service_area_id=?, latitude=NULL, longitude=NULL WHERE address_id=? AND user_id=?',
            [$street, $city, $area, $address['address_id'], $userId]);
    } elseif (!$address && $street !== '') {
        db_exec("INSERT INTO addresses (user_id, service_area_id, label, recipient_name, recipient_phone, street_address, city, is_default) VALUES (?,?,'Home',?,?,?,?,1)",
            [$userId, $area, $name, $phone ?: null, $street, $city]);
        $address = ['address_id' => db_insert_id()];
    }
    getDB()->commit();

    $_SESSION['full_name'] = $name;
    $_SESSION['email'] = $email;
    echo json_encode(['ok' => true, 'profile' => ['name' => $name, 'email' => $email, 'phone' => $phone,
        'street' => $street, 'city' => $street === '' ? '' : $city, 'address_id' => (int) ($address['address_id'] ?? 0)]]);
} catch (mysqli_sql_exception $e) {
    try { getDB()->rollback(); } catch (Throwable) {}
    db_log('api-account', $e);
    account_fail('We couldn’t save that. Please try again.', 'form', 500);
}
