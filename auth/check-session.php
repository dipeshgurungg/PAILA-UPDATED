<?php
/**
 * PAILA — Session status + basic profile endpoint.
 * Used by static pages (index.html, product-detail.html, checkout.html)
 * to render the logged-in Account state without becoming PHP files.
 */
require_once __DIR__ . '/../config/session.php';
header('Content-Type: application/json');

if (!is_logged_in()) {
    echo json_encode(['loggedIn' => false]);
    exit;
}

require_once __DIR__ . '/../config/db.php';
$u = get_session_user();

try {
    $row = db_row('SELECT full_name, email, profile_image FROM users WHERE user_id = ? LIMIT 1', [$u['user_id']]);
} catch (Throwable $e) {
    // DB hiccup (e.g. schema not yet re-imported) must never silently
    // break the navbar dropdown — fall back to session data instead
    // of letting a raw PHP error reach the fetch() call in index.html.
    db_log('check-session', $e);
    $row = null;
}

echo json_encode([
    'loggedIn'     => true,
    'fullName'     => $row['full_name']     ?? $u['full_name'],
    'email'        => $row['email']         ?? $u['email'],
    'profileImage' => $row['profile_image'] ?? null,
]);
