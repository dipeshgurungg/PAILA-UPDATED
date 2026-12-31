<?php
/* The header is sent already filled in (name, city, badges), so it never shows the guest defaults first.
   Require this before any output: it starts the session. */
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
is_logged_in();

function nav_city(): string
{
    try {
        $city = db_val('SELECT city_name FROM service_areas WHERE service_area_id=?', [paila_area_id()]);
    } catch (Throwable $e) { db_log('nav-state', $e); $city = null; }
    return htmlspecialchars((string) ($city ?: 'Kathmandu'), ENT_QUOTES, 'UTF-8');
}

/** The rest of a badge's opening tag and its number. */
function nav_badge(string $kind): string
{
    $n = 0;
    if (is_logged_in()) {
        $sql = $kind === 'cart'
            ? 'SELECT COALESCE(SUM(ci.quantity),0) FROM cart_items ci JOIN carts c ON c.cart_id=ci.cart_id WHERE c.user_id=?'
            : 'SELECT COUNT(*) FROM wishlist_items wi JOIN wishlists w ON w.wishlist_id=wi.wishlist_id WHERE w.user_id=?';
        try { $n = (int) db_val($sql, [get_session_user()['user_id']]); }
        catch (Throwable $e) { db_log('nav-state', $e); }
    }
    return $n > 0 ? '>' . ($n > 99 ? '99+' : $n) : ' hidden>0';
}

function nav_account(): void
{
    $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    if (!is_logged_in()) {
        echo '<a href="login/index.php" class="nav-right-link w-inline-block" id="paila-account-link"><div class="nav-icon">'
           . '<img src="assets/icons/user.png" alt="" style="filter:brightness(0) invert(1);" /></div><div>Account</div></a>';
        return;
    }
    $u = get_session_user();
    try { $row = db_row('SELECT full_name, profile_image FROM users WHERE user_id=? LIMIT 1', [$u['user_id']]); }
    catch (Throwable $x) { db_log('nav-state', $x); $row = null; }
    $name = trim((string) ($row['full_name'] ?? $u['full_name']));
    // Same look as the script's button, which replaces this and adds the dropdown; a plain link where no script runs.
    echo '<a class="paila-account-trigger" href="user/dashboard.php" style="text-decoration:none">'
       . '<img class="paila-account-avatar" src="' . $e(($row['profile_image'] ?? '') ?: 'assets/icons/user.png') . '" alt="" />'
       . '<span title="' . $e($name) . '">Hi, ' . $e(explode(' ', $name)[0] ?: 'there') . '</span>'
       . '<svg class="paila-account-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M6 9l6 6 6-6"/></svg></a>';
}
