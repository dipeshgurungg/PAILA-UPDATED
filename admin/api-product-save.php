<?php
// Add / Edit Product from the Admin Products page: saves details, colours and image files.
declare(strict_types=1);
require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/../config/product_catalog.php';

header('Content-Type: application/json; charset=utf-8');
$admin = admin_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false,"error":"Method not allowed."}'); }
admin_require_csrf();

const UPLOAD_DIR = 'uploads/products/';
const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

function fail(string $message): never { throw new RuntimeException($message); }
function text($v, int $max): string { return mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max); }

/** Turns what the form sent (new data: URL, or an image this product already has) into a stored path. */
function image_path($ref, array $owned, array &$written): string
{
    if (!is_string($ref) || $ref === '') return '';
    if (stripos($ref, 'data:') !== 0) {
        $path = preg_replace('#^(\.\./|\./)+#', '', $ref);
        foreach ($owned as $o) if (preg_replace('#^(\.\./|\./)+#', '', $o) === $path) return $o;
        fail('An image on this form no longer belongs to the product. Reload the page and try again.');
    }
    static $done = []; // the same new photo used twice is stored once
    $key = sha1($ref);
    if (isset($done[$key])) return $done[$key];

    if (!preg_match('#^data:image/[a-z+.-]+;base64,#i', $ref, $m)) fail('Only JPG, PNG, WebP or GIF images can be uploaded.');
    $bytes = base64_decode(substr($ref, strlen($m[0])), true);
    if ($bytes === false || $bytes === '') fail('An image did not upload completely. Choose it again.');
    if (strlen($bytes) > MAX_IMAGE_BYTES) fail('Each image must be under 5 MB.');
    $info = @getimagesizefromstring($bytes); // trust the file content, not the name or declared type
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'][$info[2] ?? 0] ?? null;
    if (!$ext) fail('Only JPG, PNG, WebP or GIF images can be uploaded.');

    $dir = __DIR__ . '/../' . UPLOAD_DIR;
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) fail('Cannot create uploads/products. Check folder permissions.');
    $path = UPLOAD_DIR . bin2hex(random_bytes(16)) . '.' . $ext;
    if (@file_put_contents(__DIR__ . '/../' . $path, $bytes) !== strlen($bytes)) fail('Cannot write to uploads/products. Check folder permissions.');
    $written[] = $path;
    return $done[$key] = $path;
}

$written = [];
$db = null;
try {
    $raw = file_get_contents('php://input');
    $in = json_decode((string) $raw, true);
    if (!is_array($in)) fail('The upload did not arrive (it may be larger than post_max_size = ' . ini_get('post_max_size') . ' in php.ini).');

    $pid = (int) ($in['pid'] ?? 0);
    $name = text($in['name'] ?? '', 200);
    $price = is_numeric($in['price'] ?? null) ? round((float) $in['price'], 2) : -1.0;
    $disc = max(0.0, min(90.0, (float) ($in['disc'] ?? 0)));
    $active = ($in['status'] ?? '') === 'inactive' ? 0 : 1;
    $category = text($in['category'] ?? '', 100);
    $categoryId = (int) db_val('SELECT category_id FROM categories WHERE category_name = ?', [$category]);
    if ($name === '' || $price < 0 || $price > 99999999) fail('Enter a product name and a valid price.');
    if ($disc > 0 && $disc < 5) fail('Discount must be 0% or at least 5%.');
    if (!$categoryId) fail('Category "' . $category . '" does not exist in the database.');

    $useColors = !empty($in['useVar']);
    $colors = $useColors ? array_values((array) ($in['colors'] ?? [])) : [['vid' => $in['vid'] ?? null, 'stock' => $in['stock'] ?? 0]];
    if (!$colors || count($colors) > 12) fail('Add at least one color.');
    $seen = [];
    foreach ($colors as &$c) {
        $c['name'] = $useColors ? text($c['name'] ?? '', 50) : null;
        if ($useColors && ($c['name'] === '' || isset($seen[mb_strtolower($c['name'])]))) fail('Each color needs its own name.');
        if ($useColors) $seen[mb_strtolower($c['name'])] = true;
        $c['hex'] = preg_match('/^#[0-9a-f]{6}$/i', (string) ($c['hex'] ?? '')) ? strtoupper($c['hex']) : null;
    }
    unset($c);

    // Subcategory (needs migration 07). Resolved by id ("s12") or by the admin's name-based id; a wrong one is ignored.
    $hasSub = false; $subId = null;
    if (array_key_exists('sub', $in)) {
        try { $hasSub = (bool) db_all("SHOW COLUMNS FROM products LIKE 'subcategory_id'") && (bool) db_all("SHOW TABLES LIKE 'subcategories'"); } catch (Throwable $e) { $hasSub = false; }
        $sub = (string) $in['sub'];
        if ($hasSub && $sub !== '') {
            if (preg_match('/^s(\d+)$/', $sub, $m)) $subId = (int) db_val('SELECT subcategory_id FROM subcategories WHERE subcategory_id = ? AND category_id = ?', [(int) $m[1], $categoryId]) ?: null;
            else foreach (db_all('SELECT subcategory_id, name FROM subcategories WHERE category_id = ?', [$categoryId]) as $r)
                if (trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(str_replace('&', 'and', $category . ' ' . $r['name']))), '-') === $sub) { $subId = (int) $r['subcategory_id']; break; }
        }
    }

    $db = getDB();
    $db->begin_transaction();
    $args = [$categoryId, $name, text($in['desc'] ?? '', 5000), $price, $disc, $active];
    if ($pid) {
        if (!db_val('SELECT product_id FROM products WHERE product_id = ? FOR UPDATE', [$pid])) fail('This product no longer exists.');
        db_exec('UPDATE products SET category_id=?, product_name=?, description=?, price=?, discount_percentage=?, is_active=?, updated_at=NOW() WHERE product_id=?', [...$args, $pid]);
    } else {
        db_exec('INSERT INTO products (category_id, product_name, description, price, discount_percentage, is_active) VALUES (?,?,?,?,?,?)', $args);
        $pid = db_insert_id();
    }
    if ($hasSub && ($sub === '' || $subId)) db_exec('UPDATE products SET subcategory_id = ? WHERE product_id = ?', [$subId, $pid]);

    $variants = db_all('SELECT * FROM product_variants WHERE product_id = ? ORDER BY variant_id', [$pid]);
    $byId = array_column($variants, null, 'variant_id');
    $owned = array_column(db_all('SELECT pi.image_url FROM product_images pi JOIN product_variants pv USING(variant_id) WHERE pv.product_id = ?', [$pid]), 'image_url');
    $shared = [];
    foreach (array_slice((array) ($in['images'] ?? []), 0, 8) as $ref)
        if ($path = image_path($ref, $owned, $written)) $shared[] = $path;

    $areas = db_all("SELECT service_area_id, city_name FROM service_areas WHERE status = 'active'");
    $locations = (array) ($in['locations'] ?? []);
    $used = [];
    foreach ($colors as $i => $c) {
        // Which row is this colour? The one the form loaded, else a removed one with the same name, else a new one.
        $id = (int) ($c['vid'] ?? 0);
        if (!isset($byId[$id]) || isset($used[$id])) {
            $id = 0;
            foreach ($variants as $v)
                if (!isset($used[$v['variant_id']]) && !$v['is_active'] && strcasecmp((string) $v['color_name'], (string) $c['name']) === 0) { $id = (int) $v['variant_id']; break; }
        }
        if ($id) {
            // Stock of an existing colour is left alone: orders reserve it, so it is managed in Inventory.
            db_exec('UPDATE product_variants SET color_name=?, color_code=?, is_active=1 WHERE variant_id=?', [$c['name'], $c['hex'], $id]);
        } else {
            $qty = max(0, min(1000000, (int) ($c['stock'] ?? 0)));
            db_exec('INSERT INTO product_variants (product_id, color_name, color_code, stock_quantity) VALUES (?,?,?,?)', [$pid, $c['name'], $c['hex'], $qty]);
            $id = db_insert_id();
            foreach ($areas as $a)
                db_exec('INSERT INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (?,?,?)',
                    [$id, (int) $a['service_area_id'], ($locations[$a['city_name']] ?? true) ? $qty : 0]);
        }
        $used[$id] = true;

        $primary = image_path($useColors ? ($c['image'] ?? '') : ($in['image'] ?? ''), $owned, $written);
        $extras = [];
        foreach (array_slice((array) ($c['gallery'] ?? []), 0, 8) as $ref)
            if ($path = image_path($ref, $owned, $written)) $extras[] = $path;

        db_exec('DELETE FROM product_images WHERE variant_id = ?', [$id]);
        $insert = fn(string $path, int $main, int $order) =>
            db_exec('INSERT INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (?,?,?,?)', [$id, $path, $main, $order]);
        // Listing cards take the lowest-ordered primary photo, so the first colour gets 1.
        if ($primary !== '') $insert($primary, 1, $i + 1);
        foreach ($extras as $k => $path) $insert($path, 0, 10 + $k);
        foreach ($shared as $k => $path) $insert($path, 0, ($useColors ? PAILA_SHARED_ORDER : 50) + $k);
    }

    // Removed colours are hidden, not deleted: carts and past orders still point at them.
    foreach ($variants as $v) {
        if (isset($used[$v['variant_id']]) || !$v['is_active']) continue;
        db_exec('UPDATE product_variants SET is_active = 0 WHERE variant_id = ?', [(int) $v['variant_id']]);
        db_exec('UPDATE product_images SET is_primary = 0, display_order = display_order + 1000 WHERE variant_id = ?', [(int) $v['variant_id']]);
    }

    if ($category === 'Footwear') {
        $want = array_unique(array_filter(array_map(fn($s) => text($s, 20), (array) ($in['sizes'] ?? [])), 'strlen'));
        $have = array_column(db_all('SELECT size_id, size_value FROM product_size_options WHERE product_id = ?', [$pid]), 'size_value', 'size_id');
        foreach ($have as $sizeId => $value) if (!in_array($value, $want, true)) db_exec('DELETE FROM product_size_options WHERE size_id = ?', [$sizeId]);
        foreach ($want as $value) if (!in_array($value, $have, true)) db_exec('INSERT INTO product_size_options (product_id, size_value) VALUES (?,?)', [$pid, $value]);
    }

    db_exec('DELETE FROM product_specifications WHERE product_id = ?', [$pid]);
    $order = 0;
    foreach (array_slice((array) ($in['specs'] ?? []), 0, 40) as $row) {
        $label = text($row[0] ?? '', 100);
        $value = text($row[1] ?? '', 255);
        if ($label !== '' && $value !== '') db_exec('INSERT INTO product_specifications (product_id, spec_label, spec_value, display_order) VALUES (?,?,?,?)', [$pid, $label, $value, ++$order]);
    }
    $db->commit();

    // Remove uploaded files this product stopped using.
    foreach (array_unique($owned) as $path)
        if (str_starts_with($path, UPLOAD_DIR) && !db_val('SELECT 1 FROM product_images WHERE image_url = ? LIMIT 1', [$path]))
            @unlink(__DIR__ . '/../' . UPLOAD_DIR . basename($path));

    try { admin_log((int) $admin['user_id'], 'saved', 'product', $pid, $name); }
    catch (Throwable $e) { db_log('product log', $e); } // a missing log table must not fail the save

    echo json_encode(['ok' => true, 'pid' => $pid]);
} catch (Throwable $e) {
    if ($db) { try { $db->rollback(); } catch (Throwable $ignored) {} }
    foreach ($written as $path) @unlink(__DIR__ . '/../' . $path);
    if ($e instanceof mysqli_sql_exception || !($e instanceof RuntimeException)) {
        db_log('product save', $e);
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'The product could not be saved (database error; see the PHP error log).']);
    } else {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
}
