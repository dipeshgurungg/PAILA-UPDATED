<?php
/** Current stock, in the chosen city, for each line in the customer's cart. Read-only. */
require_once __DIR__ . '/api-guard.php';

$rows = db_all(
    'SELECT ci.cart_item_id, (p.is_active = 1 AND pv.is_active = 1) AS is_available, ' . paila_stock_sql('pv.variant_id') . '
     FROM cart_items ci
     JOIN carts c             ON c.cart_id = ci.cart_id
     JOIN product_variants pv ON pv.variant_id = ci.variant_id
     JOIN products p          ON p.product_id = pv.product_id
     WHERE c.user_id = ?',
    [$userId]
);

$stock = [];
foreach ($rows as $r) {
    $stock[(int) $r['cart_item_id']] = $r['is_available'] ? (int) $r['stock_quantity'] : 0;
}

echo json_encode(['ok' => true, 'stock' => (object) $stock]);
