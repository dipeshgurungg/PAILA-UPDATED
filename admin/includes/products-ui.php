<?php
// Serves the approved Products page filled with database products, so edits and uploads are real.
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/../../config/product_catalog.php';

/** The Admin product list. Every screen uses it, so stock and the #product-N link numbers always agree. */
function paila_admin_products(): array
{
    $gone = setting_json('deleted_products');
    $list = array_values(array_filter(paila_catalog('../'), fn($p) => in_array($p['cat'], ['Footwear', 'Bags', 'Travel', 'Tech', 'Furniture', 'Books'], true) && !in_array($p['pid'], $gone, true)));
    foreach ($list as $i => &$p) $p['i'] = $i;
    return $list;
}

/** Colour/city stock rows at or below the low-stock setting, one line per product, emptiest first. */
function paila_stock_alerts(array $products, bool $all = false): array
{
    $limit = (int) (db_val("SELECT setting_value FROM app_settings WHERE setting_key='low_stock_threshold'") ?? 5);
    $byId = array_column($products, null, 'pid');
    $out = [];
    foreach (db_all("SELECT v.product_id, v.color_name, s.city_name, COALESCE(l.stock_quantity,0) q
        FROM product_variants v JOIN service_areas s ON s.status='active'
        LEFT JOIN variant_location_stock l ON l.variant_id=v.variant_id AND l.service_area_id=s.service_area_id
        WHERE v.is_active=1 AND COALESCE(l.stock_quantity,0)<=? ORDER BY q, s.service_area_id", [$limit]) as $r) {
        $p = $byId[(int) $r['product_id']] ?? null;
        if (!$p || $p['status'] !== 'active') continue;
        if (!$all && isset($out[$p['pid']])) { $out[$p['pid']]['more']++; continue; }
        $out[$all ? count($out) : $p['pid']] = ['city' => $r['city_name'], 'color' => str_replace(['<', '>'], '', (string) $r['color_name']), 'i' => $p['i'], 'name' => $p['name'], 'thumb' => $p['thumb'], 'qty' => (int) $r['q'], 'more' => 0,
            'where' => trim(str_replace(['<', '>'], '', (string) $r['color_name']) . ' · ' . $r['city_name'], ' ·')];
    }
    return array_values($out);
}

function paila_serve_products_ui(): never
{
    admin_user();
    // The form only knows the six storefront categories.
    $products = paila_admin_products();

    // Stock activity for the Manage Inventory screen.
    $kinds = ['adjustment' => 'Manual adjustment', 'order_placed' => 'Order placed', 'order_cancelled' => 'Order cancelled', 'initial' => 'Initial stock'];
    $logs = [];
    foreach (db_all('SELECT m.*, v.product_id, v.color_name, s.city_name FROM stock_movements m JOIN product_variants v USING(variant_id) JOIN service_areas s USING(service_area_id) ORDER BY m.stock_movement_id DESC LIMIT 500') as $m)
        $logs[$m['product_id']][] = ['t' => str_replace(' ', 'T', $m['created_at']), 'c' => str_replace(['<', '>'], '', $m['color_name'] ?: 'Standard'),
            'l' => $m['city_name'], 'a' => (int) $m['previous_quantity'], 'b' => (int) $m['new_quantity'], 'k' => $kinds[$m['reason']] ?? 'Manual adjustment'];
    foreach ($products as &$p) $p['log'] = $logs[$p['pid']] ?? [];
    unset($p);
    // Same order as paila_cities(), so a location column maps to its id.
    $areaIds = array_map('intval', array_column(db_all("SELECT service_area_id FROM service_areas WHERE status = 'active' ORDER BY service_area_id"), 'service_area_id'));
    $colors = [];
    $builtIn = ['Black', 'White', 'Red', 'Blue', 'Green', 'Grey', 'Gray', 'Yellow', 'Orange', 'Pink', 'Purple', 'Standard'];
    foreach ($products as $p)
        foreach ($p['vcol'] as $k => $name)
            if (!in_array($name, $builtIn, true)) $colors[$name] = [$name, $p['vhex'][$k] ?: '#8A93A6'];

    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE;
    $js = 'window.PAILA_CSRF=' . json_encode(admin_csrf_token()) . ';window.PAILA_AREAS=' . json_encode($areaIds) . ';';
    $js .= 'window.PAILA_ALERT_ROWS=' . json_encode(paila_stock_alerts($products, true), $flags) . ';window.PAILA_CITIES=' . json_encode(paila_cities(), $flags) . ';';
    foreach (['paila.products.v2' => $products, 'paila.colors' => array_values($colors),
              'paila.hubs.v1' => array_map(fn($c) => ['name' => $c], paila_cities())] as $key => $value)
        $js .= 'localStorage.setItem(' . json_encode($key) . ',' . json_encode(json_encode($value, $flags), $flags) . ');';

    $html = file_get_contents(__DIR__ . '/../ui/products.html');
    $marker = 'var $=function(i){return document.getElementById(i);}, D=[]';
    $at = strpos($html, $marker);
    $at = $at === false ? false : strrpos(substr($html, 0, $at), '<script>');
    if ($at === false) { http_response_code(500); exit('Page template changed; data not connected.'); }
    $html = substr_replace($html, '<script>' . $js . '</script><script src="assets/products-db.js?v=3"></script>', $at, 0);
    header('Cache-Control: no-store');
    echo $html;
    exit;
}
