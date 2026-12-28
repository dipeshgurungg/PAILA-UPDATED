<?php
/**
 * PAILA — Add one product to the logged-in user's wishlist.
 * Idempotent: adding an already-wishlisted product is a no-op, not an
 * error (wishlist_items has a UNIQUE (wishlist_id, product_id) key).
 */
require_once __DIR__ . '/api-guard.php';
$b = json_body();
$productId = (int) ($b['product_id'] ?? 0);

if ($productId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing product_id.']);
    exit;
}

if (!db_row('SELECT product_id FROM products WHERE product_id = ? AND is_active = 1', [$productId])) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Product not found.']);
    exit;
}

getDB()->begin_transaction();
try {
    $row = db_row('SELECT wishlist_id FROM wishlists WHERE user_id = ?', [$userId]);
    if ($row) {
        $wishlistId = (int) $row['wishlist_id'];
    } else {
        db_exec('INSERT INTO wishlists (user_id) VALUES (?)', [$userId]);
        $wishlistId = db_insert_id();
    }

    db_exec('INSERT IGNORE INTO wishlist_items (wishlist_id, product_id) VALUES (?, ?)', [$wishlistId, $productId]);

    getDB()->commit();
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    getDB()->rollback();
    db_log('wishlist-add', $e);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not add to wishlist. Please try again.']);
}
