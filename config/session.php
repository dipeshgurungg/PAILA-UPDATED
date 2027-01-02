<?php
/**
 * PAILA — Session Management Helpers
 * Include at the top of every page that needs to know login state.
 */

require_once __DIR__ . '/db.php';

define('SESSION_NAME',    'paila_sess');
define('REMEMBER_DAYS',   30);
define('REMEMBER_COOKIE', 'paila_remember');

/** Admin, rider and customer sign-ins live in separate cookies, chosen by route (riders: /rider/ or PAILA_RIDER). */
function is_admin_request(): bool
{
    return defined('PAILA_ADMIN') || str_contains(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/admin/');
}

function session_area(): string
{
    if (is_admin_request()) return 'admin';
    return defined('PAILA_RIDER') || str_contains(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/rider/') ? 'rider' : 'customer';
}

function role_area(string $role): string
{
    return $role === 'admin' || $role === 'rider' ? $role : 'customer';
}

function role_matches_area(): bool
{
    return role_area((string) ($_SESSION['role'] ?? '')) === session_area();
}

function remember_cookie(): string
{
    return session_area() === 'rider' ? REMEMBER_COOKIE . '_rider' : REMEMBER_COOKIE;
}

function paila_session_start(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_name(['admin' => 'paila_admin', 'rider' => 'paila_rider', 'customer' => SESSION_NAME][session_area()]);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.gc_maxlifetime', '1800'); // XAMPP's 24 minutes would cut the admin idle limit short
        session_start();
        paila_csrf_cookie();
        if (($_SESSION['role'] ?? '') === 'admin') {   // 30-minute idle sign-out
            if (time() - ($_SESSION['seen'] ?? time()) > 1800) $_SESSION = [];
            elseif (!defined('PAILA_BACKGROUND')) $_SESSION['seen'] = time(); // polling is not activity
        }
    }
}

/** One token per session. Scripts read it from a cookie and send it back in X-CSRF-Token; forms post it. */
function paila_csrf_cookie(): void
{
    $_SESSION['form_csrf'] ??= bin2hex(random_bytes(32));
    $name = session_area() === 'customer' ? 'paila_csrf' : 'paila_csrf_' . session_area();
    if (($_COOKIE[$name] ?? '') === $_SESSION['form_csrf'] || headers_sent()) return;
    setcookie($name, $_SESSION['form_csrf'], ['path' => '/', 'secure' => isset($_SERVER['HTTPS']), 'samesite' => 'Strict']);
}
function paila_csrf_token(): string { paila_session_start(); paila_csrf_cookie(); return $_SESSION['form_csrf']; }
function paila_csrf_ok(): bool
{
    paila_session_start();
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    return is_string($sent) && !empty($_SESSION['form_csrf']) && hash_equals($_SESSION['form_csrf'], $sent);
}

/** Google has one callback URL for both areas: switch cookies before writing an admin sign-in. */
function switch_to_admin_session(): void
{
    session_write_close();
    define('PAILA_ADMIN', true);
    session_id(session_create_id());
    paila_session_start();
}

/** Signs this session out when the account's password was changed somewhere else. */
function password_unchanged(): void
{
    if (empty($_SESSION['user_id'])) return;
    try { $hash = (string) db_val('SELECT password_hash FROM users WHERE user_id = ?', [$_SESSION['user_id']]); }
    catch (Throwable $e) { db_log('session', $e); return; }
    $_SESSION['pw'] ??= sha1($hash); // sessions opened before this check stay signed in
    if ($_SESSION['pw'] !== sha1($hash)) $_SESSION = [];
}

function is_logged_in(): bool
{
    paila_session_start();
    password_unchanged();
    if (empty($_SESSION['user_id']) && !is_admin_request()) restore_remembered_session();
    return !empty($_SESSION['user_id']) && role_matches_area();
}

/** "Remember me": re-create the session from a valid, unexpired cookie token (stored hashed). */
function restore_remembered_session(): void
{
    $token = $_COOKIE[remember_cookie()] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) return;
    try {
        $user = db_row(
            "SELECT user_id, full_name, email, role FROM users
             WHERE remember_token = ? AND remember_token_expires > NOW() AND status = 'active' LIMIT 1",
            [hash('sha256', $token)]
        );
    } catch (Throwable $e) {
        db_log('remember-me', $e);
        return;
    }
    if ($user && $user['role'] !== 'admin' && role_area($user['role']) === session_area()) create_session($user);
}

function get_session_user(): ?array
{
    paila_session_start();
    password_unchanged();
    if (empty($_SESSION['user_id']) || !role_matches_area()) return null;
    return [
        'user_id'   => $_SESSION['user_id'],
        'full_name' => $_SESSION['full_name'] ?? '',
        'email'     => $_SESSION['email']     ?? '',
        'role'      => $_SESSION['role']      ?? 'customer',
    ];
}

function create_session(array $user): void
{
    paila_session_start();
    session_regenerate_id(true);       // prevent session fixation
    $_SESSION['user_id']   = $user['user_id'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['email']     = $user['email'];
    $_SESSION['role']      = $user['role'];
    unset($_SESSION['form_csrf']);     // new token for the signed-in session
    paila_csrf_cookie();
    // Lets a later password change sign out other devices.
    $_SESSION['pw']        = sha1((string) db_val('SELECT password_hash FROM users WHERE user_id = ?', [$user['user_id']]));
}

function destroy_session(): void
{
    paila_session_start();
    if (!empty($_SESSION['user_id'])) {
        try { db_exec('UPDATE users SET remember_token = NULL, remember_token_expires = NULL WHERE user_id = ?', [$_SESSION['user_id']]); }
        catch (Throwable $e) { db_log('logout', $e); }
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600,
                  $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    if (!is_admin_request()) setcookie(remember_cookie(), '', time() - 3600, '/'); // this area's cookie only
}

function role_redirect(string $role): void
{
    switch ($role) {
        case 'admin':  header('Location: ../admin/index.php');  break;
        case 'rider':  header('Location: ../rider/index.php');  break;
        default:       header('Location: ../index.html');       break;
    }
    exit;
}
