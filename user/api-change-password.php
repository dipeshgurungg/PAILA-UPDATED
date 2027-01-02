<?php
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/account_rules.php';

function password_fail(string $error, string $field, int $code = 422): never
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $error, 'field' => $field]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') password_fail('Method not allowed.', 'form', 405);
if (empty($_SESSION['account_csrf']) || !hash_equals($_SESSION['account_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    password_fail('Your session expired. Reload the page and try again.', 'form', 403);
}

$b = json_body();
$current = is_string($b['current_password'] ?? null) ? $b['current_password'] : '';
$new     = is_string($b['new_password'] ?? null) ? $b['new_password'] : '';
$confirm = is_string($b['confirm_password'] ?? null) ? $b['confirm_password'] : '';

if ($current === '') password_fail('Enter your current password.', 'current');
if ($bad = password_problem($new)) password_fail($bad, 'new');
if ($new !== $confirm) password_fail('Passwords do not match.', 'confirm');

try {
    $old = (string) db_val('SELECT password_hash FROM users WHERE user_id = ?', [$userId]);
    if (password_locked("account:$userId")) password_fail(PAILA_LOCKED, 'current', 429);
    if (!password_verify($current, $old)) {
        password_failed("account:$userId");
        password_fail('Current password is incorrect.', 'current', 403);
    }
    password_passed("account:$userId");
    if (password_verify($new, $old)) password_fail('Use a password different from your current one.', 'new');

    $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);
    db_exec('UPDATE users SET password_hash = ?, remember_token = NULL, remember_token_expires = NULL WHERE user_id = ?', [$hash, $userId]);
    session_regenerate_id(true);
    $_SESSION['pw'] = sha1($hash); // keep this device signed in
    echo json_encode(['ok' => true]);
} catch (mysqli_sql_exception $e) {
    db_log('api-change-password', $e);
    password_fail('We couldn’t update your password. Please try again.', 'form', 500);
}
