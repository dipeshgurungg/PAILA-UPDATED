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
try {
    $meta = json_decode((string) db_val("SELECT setting_value FROM app_settings WHERE setting_key='category_meta'"), true) ?: [];
    foreach (db_all("SELECT setting_value FROM app_settings WHERE setting_key LIKE 'catmeta\\_%'") as $r) {
        $m = json_decode($r['setting_value'], true);
        if (isset($m['name'])) $meta[$m['name']] = ['active' => $m['active'] ?? true];
    }
} catch (Throwable $e) { $meta = []; }
echo 'window.PAILA_CATMETA=' . json_encode((object) $meta, JSON_HEX_TAG | JSON_HEX_AMP) . ';';
echo 'window.PAILA_DB=' . json_encode($out, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ';';

// Swap the built-in category tile pictures for the ones set in Admin.
require_once __DIR__ . '/config/category_pictures.php';
$pics = [];
foreach (paila_category_pictures() as $name => $url) $pics[strtolower($name)] = $url;
echo 'document.addEventListener("DOMContentLoaded",function(){var P=' . json_encode((object) $pics, JSON_HEX_TAG | JSON_HEX_AMP) . ';'
    . 'document.querySelectorAll(\'a[href$="-category.php"] img\').forEach(function(i){var k=i.closest("a").getAttribute("href").split("/").pop().replace("-category.php","");if(P[k])i.src=P[k];});});';
