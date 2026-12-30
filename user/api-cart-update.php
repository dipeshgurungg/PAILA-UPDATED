<?php
/**
 * PAILA — Set a cart line's quantity (stepper +/- or manual entry).
 *
 * MAX_QTY_PER_LINE: no limit was specified by the client, so this caps
 * each line to whichever is smaller — 10 units, or remaining stock.
 * Easy to change: it's the only place this number lives.
 */
require_once __DIR__ . '/api-guard.php';
const MAX_QTY_PER_LINE = 10;

$b = json_body();
$cartItemId = (int) ($b['cart_item_id'] ?? 0);
$qty        = (int) ($b['quantity'] ?? 0);

if ($cartItemId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing cart_item_id.']);
    exit;
}

$row = db_row(
    'SELECT ci.cart_item_id, ' . paila_stock_sql('pv.variant_id') . '
     FROM cart_items ci
     JOIN carts c            ON c.cart_id = ci.cart_id
     JOIN product_variants pv ON pv.variant_id = ci.variant_id
     WHERE ci.cart_item_id = ? AND c.user_id = ?',
    [$cartItemId, $userId]
);
if (!$row) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Cart item not found.']);
    exit;
}

if ($qty <= 0) {
    db_exec('DELETE FROM cart_items WHERE cart_item_id = ?', [$cartItemId]);
    echo json_encode(['ok' => true, 'quantity' => 0, 'removed' => true]);
    exit;
}

if ((int) $row['stock_quantity'] <= 0) { // keep the line; it may be in stock in another city
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => 'Out of stock in your delivery city.']);
    exit;
}

$qty = min($qty, MAX_QTY_PER_LINE, (int) $row['stock_quantity']);
db_exec('UPDATE cart_items SET quantity = ? WHERE cart_item_id = ?', [$qty, $cartItemId]);

echo json_encode(['ok' => true, 'quantity' => $qty]);
