<?php
require_once __DIR__ . '/config/products.php'; // db + the shared product card
require_once __DIR__ . '/config/order.php';
$q = trim((string)($_GET['q'] ?? ''));
// Every word must match the name, description or category. Shop words map to real category names.
$aliases = ['gadgets'=>['tech'], 'gadget'=>['tech'], 'fashion'=>['bags','footwear'], 'shoes'=>['footwear'], 'shoe'=>['footwear']];
$where = []; $args = [];
foreach (array_slice(preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
  $key = strtolower($word);
  $terms = $aliases[$key] ?? [strlen($key) > 3 ? preg_replace('/s$/', '', $key) : $key];
  $any = [];
  foreach ($terms as $t) {
    $any[] = '(p.product_name LIKE ? OR p.description LIKE ? OR c.category_name LIKE ?)';
    $like = '%' . addcslashes($t, '%_\\') . '%';
    array_push($args, $like, $like, $like);
  }
  $where[] = '(' . implode(' OR ', $any) . ')';
}
$products = !$where ? [] : db_all(
  'SELECT p.product_id,p.product_name,p.price,p.discount_percentage,c.category_name,
          (SELECT pi.image_url FROM product_variants pv JOIN product_images pi ON pi.variant_id=pv.variant_id WHERE pv.product_id=p.product_id ORDER BY pi.is_primary DESC,pi.display_order ASC LIMIT 1) image_url,
          (SELECT COALESCE(SUM(l.stock_quantity),0) FROM product_variants v JOIN variant_location_stock l ON l.variant_id=v.variant_id
            WHERE v.product_id=p.product_id AND v.is_active=1 AND l.service_area_id=' . paila_area_id() . ') city_stock
   FROM products p JOIN categories c ON c.category_id=p.category_id
   WHERE p.is_active=1 AND c.is_active=1 AND ' . implode(' AND ', $where) . '
   ORDER BY p.product_name LIMIT 40', $args);
function money($n) { return 'Rs. ' . number_format((float)$n, 2); }
?><!doctype html><html lang="en"><head><script src="assets/js/paila-csrf.js"></script><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>Search | PAILA</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"><link rel="stylesheet" href="assets/css/paila-customer-mobile.css?v=20270117"><link rel="stylesheet" href="assets/css/paila-cards.css?v=20270117"><style>.search-page .clear[hidden]{display:none}
body{margin:0;font-family:Inter,system-ui,sans-serif;color:#0a1b45;background:#fff}.search-page{max-width:900px;margin:auto;padding:22px 24px 110px}.search-head{display:flex;gap:12px;align-items:center}.back{width:42px;height:42px;border:1px solid #e2e8f5;background:#fff;border-radius:12px;color:#0a1b45;font-size:21px;text-decoration:none;display:grid;place-items:center}.search-box{flex:1;display:flex;align-items:center;gap:10px;border:1px solid #cbd8ee;border-radius:14px;padding:0 14px;background:#fff}.search-box input{border:0;outline:0;padding:14px 0;width:100%;font-size:16px;color:#0a1b45}.clear{color:#0b5cff;text-decoration:none;font-weight:700}.hint{color:#66738f;font-size:14px;margin:22px 0 14px}.chips{display:flex;flex-wrap:wrap;gap:9px}.chips a{background:#eef5ff;border-radius:99px;padding:9px 14px;color:#0b5cff;text-decoration:none;font-size:14px;font-weight:700}.products{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-top:20px}.product{border:1px solid #e2e8f5;border-radius:15px;padding:10px;background:#fff;min-width:0}.product img,.ph{display:block;width:100%;aspect-ratio:1;object-fit:contain;background:#f4f7fc;border-radius:11px}.product h2{font-size:14px;line-height:1.3;margin:10px 0 5px}.meta{font-size:12px;color:#66738f;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.price{font-weight:800;color:#0b5cff;margin:8px 0}.view{display:block;background:#0b5cff;color:#fff;text-align:center;border-radius:10px;padding:9px;text-decoration:none;font-size:13px;font-weight:800}.empty{margin-top:38px;text-align:center;color:#66738f}@media(max-width:767px){.search-page{padding:16px 16px 100px}.products{grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}.product h2{font-size:13px}.search-head{position:sticky;top:8px;z-index:5}.search-box{box-shadow:0 5px 20px #0a1b4510}}@media(min-width:768px){.search-page .paila-grid{display:none}}@media(max-width:767px){.search-page .products{display:none}.search-page .paila-grid{margin-top:16px}}@media(min-width:768px) and (max-width:1000px){.products{grid-template-columns:repeat(3,1fr)}}</style></head><body><main class="search-page"><form class="search-head" method="get"><a class="back" href="index.html" aria-label="Back">←</a><div class="search-box"><span aria-hidden="true">⌕</span><input autofocus enterkeyhint="search" type="search" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Search products..." aria-label="Search products"><a class="clear" href="search.php" aria-label="Clear search"<?= $q==='' ? ' hidden' : '' ?>>×</a></div></form>
<div id="results" aria-live="polite"><?php if($q===''): ?><p class="hint">Search products, categories, or brands.</p><h2>Popular searches</h2><div class="chips"><?php foreach(['Furniture','Books','Gadgets','Fashion','Sofa','Headphones'] as $term): ?><a href="?q=<?= urlencode($term) ?>"><?= htmlspecialchars($term) ?></a><?php endforeach; ?></div><?php else: ?><p class="hint"><?= count($products) ?> result<?= count($products)===1?'':'s' ?> for “<?= htmlspecialchars($q) ?>”</p><?php if($products): ?><section class="paila-grid"><?php foreach($products as $p) echo paila_card($p); ?></section><section class="products"><?php foreach($products as $p): ?><article class="product"><?php if($p['image_url']): ?><img src="<?= htmlspecialchars($p['image_url']) ?>" alt="<?= htmlspecialchars($p['product_name']) ?>"><?php else: ?><div class="ph"></div><?php endif; ?><h2><?= htmlspecialchars($p['product_name']) ?></h2><div class="meta"><?= htmlspecialchars($p['category_name']) ?></div><div class="price"><?= money(paila_sale_price((float)$p['price'], (float)$p['discount_percentage'])) ?></div><a class="view" href="product-detail.php?id=<?= (int)$p['product_id'] ?>">View product</a></article><?php endforeach; ?></section><?php else: ?><div class="empty"><strong>No matching products yet.</strong><p>Try a product name or browse a category.</p><a href="category.php">Browse categories</a></div><?php endif; ?><?php endif; ?></div></main>
<script>
// Search as you type: fetch this same page and swap in its results.
(function(){
  var form=document.querySelector('.search-head'),input=form.q,timer,seq=0;
  function run(){
    var q=input.value.trim(),url='search.php'+(q?'?q='+encodeURIComponent(q):''),mine=++seq;
    fetch(url).then(function(r){if(!r.ok)throw 0;return r.text();}).then(function(html){
      if(mine!==seq)return;
      var next=new DOMParser().parseFromString(html,'text/html').getElementById('results');
      document.getElementById('results').innerHTML=next.innerHTML;
      history.replaceState(null,'',url);
    }).catch(function(){});
  }
  var x=form.querySelector('.clear');
  x.addEventListener('click',function(e){e.preventDefault();input.value='';x.hidden=true;input.focus();run();});
  input.addEventListener('input',function(){x.hidden=!input.value;clearTimeout(timer);timer=setTimeout(run,300);});
  form.addEventListener('submit',function(e){e.preventDefault();clearTimeout(timer);run();input.blur();});
})();
</script>
<script src="assets/js/paila-auth-guard.js?v=20261221"></script><script src="assets/js/paila-toast.js?v=20261231e"></script><script src="assets/js/paila-shop.js?v=20261221"></script><script src="assets/js/paila-customer-shell.js?v=20261221"></script></body></html>
