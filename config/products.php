<?php
// Shared product-card data + markup. One source of truth for New Arrivals (page + homepage carousel).
require_once __DIR__ . '/db.php';

/** Newest active products first. created_at is identical for the seed data, so product_id DESC breaks the tie. */
function paila_new_arrivals(int $limit = 0): array {
    $sql = 'SELECT p.product_id, p.product_name, p.price, p.discount_percentage,
              (SELECT pi.image_url FROM product_variants pv JOIN product_images pi ON pi.variant_id = pv.variant_id
                WHERE pv.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.display_order ASC LIMIT 1) AS image_url,
              (SELECT COALESCE(SUM(l.stock_quantity), 0) FROM product_variants v JOIN variant_location_stock l ON l.variant_id = v.variant_id
                WHERE v.product_id = p.product_id AND v.is_active = 1 AND l.service_area_id = ' . paila_area_id() . ') AS city_stock
            FROM products p WHERE p.is_active = 1 ORDER BY p.created_at DESC, p.product_id DESC';
    if ($limit > 0) $sql .= ' LIMIT ' . (int) $limit;
    return db_all($sql);
}

function paila_card(array $p): string {
    $h   = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $id  = (int) $p['product_id'];
    $url = 'product.php?id=' . $id;
    $img = $p['image_url'] ?: 'assets/images/logos/paila-mark.png';
    $disc = (float) $p['discount_percentage'];
    if ($disc > 0 && $disc < 5) $disc = 0;
    // No rating row on purpose: the database has no reviews table, so any stars would be invented.
    return '<div class="paila-card" data-db data-product-id="' . $id . '">'
      . '<div class="pc-media"><a href="' . $url . '" aria-label="' . $h($p['product_name']) . '"><img src="' . $h($img) . '" alt="" loading="lazy" decoding="async"></a>'
      . ($disc > 0 ? '<span class="pc-badge">' . rtrim(rtrim(number_format($disc, 2), '0'), '.') . '% OFF</span>' : '')
      . '<div class="product-wishlist" role="button" tabindex="0" aria-label="Add to wishlist"><img src="assets/icons/icon-product.svg" alt=""></div></div>'
      . '<h3 class="pc-name"><a href="' . $url . '">' . $h($p['product_name']) . '</a></h3>'
      . '<div class="pc-price">' . ($disc >= 5
          ? 'Rs. ' . number_format((float) $p['price'] * (1 - $disc / 100), 2) . ' <del>Rs. ' . number_format((float) $p['price'], 2) . '</del>'
          : 'Rs. ' . number_format((float) $p['price'], 2)) . '</div>'
      . (($p['city_stock'] ?? 1) > 0 ? '<a href="#" class="cart-button" role="button">Add to Cart</a>'
          : '<a class="cart-button" role="button" aria-disabled="true" data-pa-busy="1" style="opacity:.5">Out of Stock</a>') . '</div>';
}
