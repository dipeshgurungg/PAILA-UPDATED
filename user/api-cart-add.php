<?php
/**
 * PAILA — Add a product to the logged-in user's cart.
 * Uses the product's first active variant (PAILA doesn't yet have a
 * color/size picker wired into cart-add outside product-detail — see
 * note below for the variant_id override). Re-adding an item already
 * in the cart merges quantity instead of creating a duplicate row,
 * capped to available stock.
 */
require_once __DIR__ . '/api-guard.php';
$b = json_body();
$productId = (int) ($b['product_id'] ?? 0);
$variantId = isset($b['variant_id']) ? (int) $b['variant_id'] : null; // optional override from product-detail's color picker
$sizeId    = !empty($b['size_id']) ? (int) $b['size_id'] : null;
$qty       = max(1, (int) ($b['quantity'] ?? 1));

if ($productId <= 0 && !$variantId) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing product_id.']);
    exit;
}

getDB()->begin_transaction();
try {
    if ($variantId) {
        $variant = db_row('SELECT variant_id, product_id, ' . paila_stock_sql('product_variants.variant_id') . ' FROM product_variants WHERE variant_id = ? AND is_active = 1', [$variantId]);
    } else {
        $variant = db_row('SELECT variant_id, product_id, ' . paila_stock_sql('product_variants.variant_id') . ' FROM product_variants WHERE product_id = ? AND is_active = 1 LIMIT 1', [$productId]);
    }
    if (!$variant) {
        getDB()->rollback();
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'This product has no purchasable variant.']);
        exit;
    }
    $variantId = (int) $variant['variant_id'];
    $stock     = (int) $variant['stock_quantity'];
    if ($stock <= 0) {
        getDB()->rollback();
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'Out of stock.']);
        exit;
    }

    $pid = (int) $variant['product_id'];
    $sizeOk = $sizeId
        ? db_row('SELECT size_id FROM product_size_options WHERE size_id = ? AND product_id = ?', [$sizeId, $pid])
        : !db_row('SELECT size_id FROM product_size_options WHERE product_id = ? LIMIT 1', [$pid]);
    if (!$sizeOk) {
        getDB()->rollback();
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Please choose a size on the product page.']);
        exit;
    }

    $cart = db_row('SELECT cart_id FROM carts WHERE user_id = ?', [$userId]);
    if ($cart) {
        $cartId = (int) $cart['cart_id'];
    } else {
        db_exec('INSERT INTO carts (user_id) VALUES (?)', [$userId]);
        $cartId = db_insert_id();
    }

    // Merge with an existing line for the same variant and size.
    $row = db_row('SELECT cart_item_id, quantity FROM cart_items WHERE cart_id = ? AND variant_id = ? AND size_id <=> ?', [$cartId, $variantId, $sizeId]);

    // All sizes of a variant share one stock figure.
    $stock -= (int) db_val('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE cart_id = ? AND variant_id = ? AND NOT (size_id <=> ?)', [$cartId, $variantId, $sizeId]);
    if ($stock <= 0) {
        getDB()->rollback();
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'All available stock of this item is already in your cart.']);
        exit;
    }

    $cap = 10; // per-line quantity ceiling, see MAX_QTY_PER_LINE note in api-cart-update.php
    if ($row) {
        // Already in the cart: the quantity is changed only on the cart page.
        $newQty = (int) $row['quantity'];
        $cartItemId = (int) $row['cart_item_id'];
    } else {
        $newQty = min($stock, $cap, $qty);
        db_exec('INSERT INTO cart_items (cart_id, variant_id, size_id, quantity) VALUES (?, ?, ?, ?)', [$cartId, $variantId, $sizeId, $newQty]);
        $cartItemId = db_insert_id();
    }

    getDB()->commit();
    // Adding an item (including Buy Now) ticks it again.
    if (isset($_SESSION['cart_unticked']['ids'])) {
        $_SESSION['cart_unticked']['ids'] = array_values(array_diff($_SESSION['cart_unticked']['ids'], [$cartItemId]));
    }
    echo json_encode(['ok' => true, 'quantity' => $newQty, 'cart_item_id' => $cartItemId, 'already' => (bool) $row]);
} catch (Throwable $e) {
    getDB()->rollback();
    db_log('cart-add', $e);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not add to cart. Please try again.']);
}
