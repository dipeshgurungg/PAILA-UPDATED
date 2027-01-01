<?php
// Everything the product page shows comes from here: one product's real data, nothing hardcoded.
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/products.php';
require_once __DIR__ . '/reviews.php';

function paila_money(float $v): string { return 'Rs. ' . number_format($v, 2); }

/** Product image paths in older rows may contain admin-relative ../ prefixes. Public pages are rooted at the shop folder. */
function paila_public_image_url(?string $value): string {
    $path = trim(str_replace('\\', '/', (string)$value));
    if ($path === '') return 'assets/images/logos/paila-mark.png';
    if (preg_match('#^(?:https?:)?//#i', $path) || stripos($path, 'data:image/') === 0) return $path;
    $path = preg_replace('#^(?:(?:\.\./)|(?:\./))+#', '', $path);
    return ltrim($path, '/');
}

/** Category page for a database category name (the six static category pages). */
function paila_category_href(?string $name): string {
    $map = ['furniture' => 'furniture-category.php', 'books' => 'books-category.php', 'bags' => 'bags-category.php',
            'tech' => 'tech-category.php', 'footwear' => 'footwear-category.php', 'travel' => 'travel-category.php'];
    return $map[strtolower(trim((string) $name))] ?? 'category.php';
}

function paila_pd_load(int $id, int $viewerId = 0): ?array {
    $p = db_row('SELECT p.product_id, p.product_name, p.description, p.price, p.discount_percentage, p.category_id, c.category_name
                   FROM products p LEFT JOIN categories c ON c.category_id = p.category_id
                  WHERE p.product_id = ? AND p.is_active = 1', [$id]);
    if (!$p) return null;

    $variants = db_all('SELECT variant_id, color_name, color_code, ' . paila_stock_sql('product_variants.variant_id') . ' FROM product_variants
                         WHERE product_id = ? AND is_active = 1 ORDER BY variant_id', [$id]);
    foreach ($variants as &$v) {
        $v['images'] = array_map('paila_public_image_url', array_column(db_all('SELECT image_url FROM product_images WHERE variant_id = ?
                                            ORDER BY is_primary DESC, display_order ASC', [$v['variant_id']]), 'image_url'));
        if (!$v['images']) $v['images'] = ['assets/images/logos/paila-mark.png'];
    }
    unset($v);

    // Sizes belong to the product; stock is per colour variant (the schema has no per-size stock).
    $sizes = db_all('SELECT size_id AS id, size_value AS value FROM product_size_options WHERE product_id = ? ORDER BY size_id', [$id]);
    $sold = (int) db_val("SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi JOIN orders o ON o.order_id = oi.order_id
                            JOIN product_variants pv ON pv.variant_id = oi.variant_id
                           WHERE pv.product_id = ? AND o.order_status <> 'cancelled'", [$id]);

    $selected = null;                                   // first variant that is actually in stock, else the first one
    foreach ($variants as $v) { if ((int) $v['stock_quantity'] > 0) { $selected = (int) $v['variant_id']; break; } }
    if ($selected === null && $variants) $selected = (int) $variants[0]['variant_id'];

    $reviews = paila_reviews($id, $viewerId);
    $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]; $sum = 0;
    foreach ($reviews as $r) { $dist[$r['rating']]++; $sum += $r['rating']; }
    $count = count($reviews);

    $disc  = (float) $p['discount_percentage'];
    if ($disc > 0 && $disc < 5) $disc = 0;
    $price = (float) $p['price'];
    $sale  = $disc > 0 ? round($price * (1 - $disc / 100), 2) : $price;

    // Similar products: same category first, then the newest others, never the product itself.
    $img = '(SELECT pi.image_url FROM product_variants pv JOIN product_images pi ON pi.variant_id = pv.variant_id
              WHERE pv.product_id = p.product_id ORDER BY pi.is_primary DESC, pi.display_order ASC LIMIT 1)';
    $similar = db_all("SELECT p.product_id, p.product_name, p.description, p.price, p.discount_percentage, $img AS image_url FROM products p
                        WHERE p.is_active = 1 AND p.product_id <> ? ORDER BY (p.category_id = ?) DESC, p.created_at DESC, p.product_id DESC LIMIT 4",
                      [$id, (int) $p['category_id']]);

    foreach ($similar as &$s) {
        $s['image_url'] = paila_public_image_url($s['image_url'] ?? null);
        $r = paila_reviews_ready() ? db_row("SELECT COUNT(*) n, AVG(rating) a FROM reviews WHERE product_id = ? AND status = 'published'", [$s['product_id']]) : null;
        $s['reviews'] = (int) ($r['n'] ?? 0); $s['rating'] = (float) ($r['a'] ?? 0);
    }
    unset($s);

    return [
        'sizes' => $sizes, 'sold' => $sold,
        'product' => $p, 'variants' => $variants, 'selected' => $selected,
        'specs' => db_all('SELECT spec_label, spec_value FROM product_specifications WHERE product_id = ? ORDER BY display_order', [$id]),
        'reviews' => $reviews, 'similar' => $similar, 'canReview' => paila_has_purchased((int) $viewerId, (int) $id),
        'stats' => ['count' => $count, 'avg' => $count ? round($sum / $count, 1) : 0, 'dist' => $dist],
        'price' => $price, 'sale' => $sale, 'discount' => $disc,
        'categoryHref' => paila_category_href($p['category_name']),
    ];
}
