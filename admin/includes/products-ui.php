<?php
// Serves the approved Products page filled with database products, so edits and uploads are real.
require_once __DIR__ . '/core.php';
require_once __DIR__ . '/../../config/product_catalog.php';

function paila_serve_products_ui(): never
{
    admin_user();
    // The form only knows these six categories.
    $known = ['Footwear', 'Bags', 'Travel', 'Tech', 'Furniture', 'Books'];
    $products = array_values(array_filter(paila_catalog('../'), fn($p) => in_array($p['cat'], $known, true)));
    foreach ($products as $i => &$p) $p['i'] = $i;
    unset($p);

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

    $products = array_values(array_filter($products, fn($p) => !in_array($p['pid'], setting_json('deleted_products'), true)));
    foreach ($products as $i => &$p) $p['i'] = $i;
    unset($p);

    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE;
    $js = 'window.PAILA_CSRF=' . json_encode(admin_csrf_token()) . ';window.PAILA_AREAS=' . json_encode($areaIds) . ';';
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
