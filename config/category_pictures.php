<?php
require_once __DIR__ . '/db.php';

/** Category name => picture the Admin set, as a URL usable from the shop's root folder. */
function paila_category_pictures(): array
{
    $out = [];
    try {
        $ids = array_column(db_all('SELECT category_id,category_name,image_url FROM categories'), null, 'category_id');
        foreach ($ids as $c) if (!empty($c['image_url'])) $out[$c['category_name']] = $c['image_url'];
        // The Admin Categories screen saves its photo here; it wins over image_url.
        foreach (db_all("SELECT setting_key,setting_value FROM app_settings WHERE setting_key LIKE 'catmeta\\\\_%'") as $r) {
            $m = json_decode($r['setting_value'], true);
            $name = $ids[(int) substr($r['setting_key'], 8)]['category_name'] ?? null;
            if ($name && !empty($m['img'])) $out[$name] = $m['img'];
        }
    } catch (Throwable $e) { db_log('category-pictures', $e); }
    return array_map(fn($u) => preg_replace('#^(\.\./)+#', '', $u), $out);
}
