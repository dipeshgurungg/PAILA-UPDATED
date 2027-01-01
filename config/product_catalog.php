<?php
// Database products in the shape the Admin Products page and the storefront catalog script use.
require_once __DIR__ . '/db.php';

/** product_images.display_order from here up marks an extra photo shown for every colour. */
const PAILA_SHARED_ORDER = 100;

/** $prefix is put before relative image paths ('../' for pages inside admin/). */
function paila_catalog(string $prefix = ''): array
{
    $url = function (string $p) use ($prefix): string {
        if (preg_match('#^(https?:|data:|/)#i', $p)) return $p;
        $relative = preg_replace('#^(\.\./|\./)+#', '', $p);
        // A deleted upload must not be emitted as a broken image URL.
        if (!is_file(__DIR__ . '/../' . $relative)) return '';
        return $prefix . $relative;
    };
    $clean = fn($v) => str_replace(['<', '>'], '', (string) $v);
    $group = function (array $rows, string $key): array { $out = []; foreach ($rows as $r) $out[$r[$key]][] = $r; return $out; };

    $variants = $group(db_all('SELECT * FROM product_variants WHERE is_active = 1 ORDER BY variant_id'), 'product_id');
    $images   = $group(db_all('SELECT * FROM product_images ORDER BY is_primary DESC, display_order, image_id'), 'variant_id');
    $sizes    = $group(db_all('SELECT * FROM product_size_options ORDER BY size_id'), 'product_id');
    $specs    = $group(db_all('SELECT * FROM product_specifications ORDER BY display_order, spec_id'), 'product_id');
    $stock = [];
    foreach (db_all('SELECT v.variant_id, s.city_name, v.stock_quantity q FROM variant_location_stock v JOIN service_areas s USING(service_area_id)') as $r)
        $stock[$r['variant_id']][$r['city_name']] = (int) $r['q'];
    $cities = paila_cities();
    $dealRows = db_all('SELECT d.product_id,d.discount_type,d.discount_value,d.starts_at,d.ends_at,d.show_on_homepage,d.is_enabled,c.category_name FROM product_deals d JOIN categories c ON c.category_id=d.category_id');
    $deals = [];
    foreach ($dealRows as $d) {
        $group = match ($d['category_name']) { 'Furniture' => 'Furniture Deals', 'Books' => 'Books Deals', 'Tech' => 'Gadgets Deals', default => 'Fashion Deals' };
        $deals[(int)$d['product_id']] = ['cat'=>$group,'type'=>$d['discount_type']==='fixed'?'fixed':'pct','value'=>(float)$d['discount_value'],
            'start'=>$d['starts_at']?str_replace(' ','T',$d['starts_at']):'','end'=>$d['ends_at']?str_replace(' ','T',$d['ends_at']):'',
            'vis'=>(bool)$d['show_on_homepage'],'on'=>(bool)$d['is_enabled']];
    }

    $subNames = []; // needs migration 07; without it every product has no subcategory
    try { foreach (db_all('SELECT subcategory_id, name FROM subcategories') as $r) $subNames[(int) $r['subcategory_id']] = $clean($r['name']); } catch (Throwable $e) {}

    $out = [];
    foreach (db_all('SELECT p.*, c.category_name FROM products p JOIN categories c ON c.category_id = p.category_id
                      ORDER BY p.updated_at DESC, p.product_id DESC') as $p) {
        $id = (int) $p['product_id'];
        $vs = $variants[$id] ?? [];
        $colored = count($vs) > 1 || ($vs && (string) $vs[0]['color_name'] !== '');
        $footwear = $p['category_name'] === 'Footwear'; // the form has no "all colours" photos for footwear

        $vid = $vcol = $vhex = $vimg = $vgal = $shared = $inv = [];
        $img = '';
        foreach ($vs as $i => $v) {
            $own = $all = [];
            foreach ($images[$v['variant_id']] ?? [] as $row) {
                if ($colored && !$footwear && (int) $row['display_order'] >= PAILA_SHARED_ORDER) $all[] = $url($row['image_url']);
                else $own[] = $url($row['image_url']);
            }
            $vid[] = (int) $v['variant_id'];
            if ($colored) {
                $vcol[] = $clean($v['color_name'] ?: 'Standard');
                $vhex[] = (string) $v['color_code'];
                $vimg[] = $own[0] ?? '';
                $vgal[] = array_slice($own, 1);
                $shared = array_values(array_unique(array_merge($shared, $all)));
            } elseif ($i === 0) {
                $img = $own[0] ?? '';
                $shared = array_slice($own, 1);
            }
            $inv[] = array_map(fn($c) => $stock[$v['variant_id']][$c] ?? 0, $cities);
        }
        $spec = array_map(fn($r) => [$clean($r['spec_label']), $clean($r['spec_value'])], $specs[$id] ?? []);
        $brand = '';
        foreach ($spec as $r) if (strcasecmp($r[0], 'Brand') === 0) $brand = $r[1];
        $total = array_sum(array_map('array_sum', $inv));
        $first = $colored ? (array_values(array_filter($vimg))[0] ?? ($shared[0] ?? '')) : $img;

        $discount = (float) $p['discount_percentage'];
        if ($discount > 0 && $discount < 5) $discount = 0;
        $out[] = [
            'pid' => $id, 'sub' => !empty($p['subcategory_id']) ? 's' . (int) $p['subcategory_id'] : '', 'subName' => $subNames[(int) ($p['subcategory_id'] ?? 0)] ?? '', 'name' => $clean($p['product_name']), 'cat' => $p['category_name'], 'desc' => $clean($p['description']),
            'price' => (float) $p['price'], 'disc' => $discount, 'dsc' => $deals[$id] ?? null,
            'status' => $p['is_active'] ? 'active' : 'inactive', 'brand' => $brand,
            'sku' => $clean($vs[0]['sku'] ?? '') ?: 'PID-' . $id,
            'vid' => $vid, 'vcol' => $vcol, 'vhex' => $vhex, 'vimg' => $vimg, 'vgal' => $vgal, 'img' => $img, 'imgs' => $shared,
            'thumb' => $first, 'vars' => count($vcol), 'inv' => $inv, 'stock' => $total,
            'sellable' => array_sum(array_map(fn($v) => (int) $v['stock_quantity'], $vs)), // what the product page shows
            'max' => max(array_merge([20], ...$inv ?: [[0]])),
            'sizes' => array_map(fn($r) => ctype_digit($r['size_value']) ? (int) $r['size_value'] : $clean($r['size_value']), $sizes[$id] ?? []),
            'spec' => $spec,
            'edited' => strtotime($p['updated_at']) > strtotime($p['created_at']),
            'upd' => str_replace(' ', 'T', $p['updated_at']), 'created' => str_replace(' ', 'T', $p['created_at']),
        ];
    }
    return $out;
}

function paila_cities(): array
{
    return array_column(db_all("SELECT city_name FROM service_areas WHERE status = 'active' ORDER BY service_area_id"), 'city_name');
}
