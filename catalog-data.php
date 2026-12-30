<?php
// Current database images and details for the storefront catalog script (assets/js/paila-demo-catalog.js).
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-store');
require_once __DIR__ . '/config/product_catalog.php';

$out = [];
try {
    $city = array_search(db_val('SELECT city_name FROM service_areas WHERE service_area_id=?', [paila_area_id()]), paila_cities(), true);
    foreach (paila_catalog() as $p) {
        // Hidden products send no details, only enough to remove their cards.
        if ($p['status'] !== 'active') { $out[] = ['pid' => $p['pid'], 'status' => 'inactive', 'edited' => true]; continue; }
        $p['stock'] = array_sum(array_column($p['inv'], (int) $city));
        unset($p['vid'], $p['inv'], $p['max'], $p['sku'], $p['sellable']);
        $out[] = $p;
    }
} catch (Throwable $e) {
    db_log('catalog-data', $e);
    $out = [];
}
echo 'window.PAILA_DB=' . json_encode($out, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ';';
