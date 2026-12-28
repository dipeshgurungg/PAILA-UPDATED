<?php
require_once __DIR__ . '/api-guard.php';
$b = json_body();
$productId = (int) ($b['product_id'] ?? 0);

if (!empty($b['all'])) { // "Clear Wishlist"
    db_exec(
        'DELETE wi FROM wishlist_items wi
         JOIN wishlists w ON w.wishlist_id = wi.wishlist_id
         WHERE w.user_id = ?',
        [$userId]
    );
    echo json_encode(['ok' => true]);
    exit;
}

db_exec(
    'DELETE wi FROM wishlist_items wi
     JOIN wishlists w ON w.wishlist_id = wi.wishlist_id
     WHERE w.user_id = ? AND wi.product_id = ?',
    [$userId, $productId]
);

echo json_encode(['ok' => true]);
