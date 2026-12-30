<?php
/**
 * PAILA — Navbar badge counts.
 * Returns REAL counts from the database. Guests always get 0 — no
 * fake/placeholder numbers are ever shown.
 */
require_once __DIR__ . '/../config/session.php';
header('Content-Type: application/json');

if (!is_logged_in()) {
    echo json_encode(['wishlistCount' => 0, 'cartCount' => 0, 'cartProductIds' => []]);
    exit;
}

require_once __DIR__ . '/../config/db.php';
$u   = get_session_user();
$uid = $u['user_id'];
$wishlistCount = (int) db_val(
    'SELECT COUNT(*) FROM wishlist_items wi
     JOIN wishlists w ON w.wishlist_id = wi.wishlist_id
     WHERE w.user_id = ?', [$uid]);
$cartCount = (int) db_val(
    'SELECT COALESCE(SUM(ci.quantity), 0) FROM cart_items ci
     JOIN carts c ON c.cart_id = ci.cart_id
     WHERE c.user_id = ?', [$uid]);
$cartProductIds = array_map('intval', array_column(db_all(
    'SELECT DISTINCT pv.product_id FROM cart_items ci
     JOIN carts c             ON c.cart_id = ci.cart_id
     JOIN product_variants pv ON pv.variant_id = ci.variant_id
     WHERE c.user_id = ?', [$uid]), 'product_id'));

$cartLines = array_column(db_all(
    "SELECT CONCAT(ci.variant_id, ':', COALESCE(ci.size_id, 0)) AS line FROM cart_items ci
     JOIN carts c ON c.cart_id = ci.cart_id
     WHERE c.user_id = ?", [$uid]), 'line');

$cartQty = array_column(db_all(
    "SELECT CONCAT(ci.variant_id, ':', COALESCE(ci.size_id, 0)) AS line, ci.quantity FROM cart_items ci
     JOIN carts c ON c.cart_id = ci.cart_id
     WHERE c.user_id = ?", [$uid]), 'quantity', 'line');

echo json_encode(['cartQty' => (object) $cartQty, 'cartLines' => $cartLines, 'wishlistCount' => $wishlistCount, 'cartCount' => $cartCount, 'cartProductIds' => $cartProductIds]);
