<?php
require_once __DIR__ . '/api-guard.php';
$b = json_body();
$cartItemId = (int) ($b['cart_item_id'] ?? 0);

db_exec(
    'DELETE ci FROM cart_items ci
     JOIN carts c ON c.cart_id = ci.cart_id
     WHERE c.user_id = ? AND ci.cart_item_id = ?',
    [$userId, $cartItemId]
);

echo json_encode(['ok' => true]);
