<?php
/**
 * Moves one (or all) wishlist product(s) into the user's cart.
 * Adds the FIRST active variant of each product at quantity 1
 * (PAILA doesn't yet have a size/color picker on the wishlist card
 * itself, so this is a sensible default — the customer can adjust
 * quantity/variant from the cart).
 */
require_once __DIR__ . '/api-guard.php';
$b = json_body();
$productId = isset($b['product_id']) ? (int) $b['product_id'] : null; // null = move ALL

getDB()->begin_transaction();
try {
    // Ensure the user has a cart row
    $cart = db_row('SELECT cart_id FROM carts WHERE user_id = ?', [$userId]);
    if (!$cart) {
        db_exec('INSERT INTO carts (user_id) VALUES (?)', [$userId]);
        $cartId = db_insert_id();
    } else {
        $cartId = (int) $cart['cart_id'];
    }

    // Which wishlist product(s) to move
    $params = [$userId];
    $sql = 'SELECT wi.product_id FROM wishlist_items wi
            JOIN wishlists w ON w.wishlist_id = wi.wishlist_id
            WHERE w.user_id = ?';
    if ($productId) { $sql .= ' AND wi.product_id = ?'; $params[] = $productId; }
    $productIds = array_column(db_all($sql, $params), 'product_id');

    $movedIds = [];
    foreach ($productIds as $pid) {
        $v = db_row(
            'SELECT variant_id FROM product_variants v WHERE product_id = ? AND is_active = 1 AND EXISTS (SELECT 1 FROM variant_location_stock l WHERE l.variant_id = v.variant_id
                    AND l.service_area_id = ' . paila_area_id() . ' AND l.stock_quantity > 0)
                AND NOT EXISTS (SELECT 1 FROM product_size_options s WHERE s.product_id = v.product_id) LIMIT 1', // sized items need a size chosen first
            [$pid]
        );
        if (!$v) continue; // no purchasable variant yet — skip silently

        if (!db_val('SELECT 1 FROM cart_items WHERE cart_id = ? AND variant_id = ?', [$cartId, $v['variant_id']])) {
            db_exec('INSERT INTO cart_items (cart_id, variant_id, quantity) VALUES (?, ?, 1)', [$cartId, $v['variant_id']]);
        }
        $movedIds[] = (int) $pid;
    }

    // Remove ONLY the item(s) that actually moved — out-of-stock ones stay in the wishlist
    if ($movedIds) {
        $in = implode(',', array_fill(0, count($movedIds), '?'));
        db_exec(
            "DELETE wi FROM wishlist_items wi
             JOIN wishlists w ON w.wishlist_id = wi.wishlist_id
             WHERE w.user_id = ? AND wi.product_id IN ($in)",
            array_merge([$userId], $movedIds)
        );
    }

    getDB()->commit();
    echo json_encode(['ok' => true, 'moved' => count($movedIds), 'moved_ids' => $movedIds]);
} catch (Throwable $e) {
    getDB()->rollback();
    db_log('wishlist-move-to-cart', $e);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not move item(s) to cart.']);
}
