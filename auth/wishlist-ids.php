<?php
/**
 * PAILA — Wishlisted product IDs, for painting hearts red on page load.
 * Guest-safe (mirrors nav-counts.php): guests always get an empty list,
 * never a 401 — browsing/painting UI state should never error in console.
 */
require_once __DIR__ . '/../config/session.php';
header('Content-Type: application/json');

if (!is_logged_in()) {
    echo json_encode(['ids' => []]);
    exit;
}

require_once __DIR__ . '/../config/db.php';
$u   = get_session_user();
$ids = array_map('intval', array_column(db_all(
    'SELECT wi.product_id FROM wishlist_items wi
     JOIN wishlists w ON w.wishlist_id = wi.wishlist_id
     WHERE w.user_id = ?', [$u['user_id']]), 'product_id'));

echo json_encode(['ids' => $ids]);
