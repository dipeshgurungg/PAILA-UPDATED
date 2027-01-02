<?php
/* The ONE product detail template: product-detail.php?id=N, product.php?id=N and product.php?demo=N all render it. */
require_once __DIR__ . '/config/product_page.php';
$demo   = isset($_GET['demo']) ? (int) $_GET['demo'] : null;     // Admin-demo product that is not in the database
$viewer = is_logged_in() ? (int) get_session_user()['user_id'] : 0;
$data   = null;
if ($demo === null) {
    $d = paila_pd_load((int) ($_GET['id'] ?? 1), $viewer);       // no id = AirPods Max, as the original page
    if (!$d) { http_response_code(404); exit('Product not found.'); }
    $p = $d['product'];
    $data = [
        'id' => (int) $p['product_id'], 'name' => $p['product_name'], 'desc' => (string) $p['description'],
        'category' => (string) $p['category_name'], 'categoryHref' => $d['categoryHref'],
        'price' => $d['price'], 'sale' => $d['sale'], 'sold' => $d['sold'], 'sizes' => $d['sizes'],
        'variants' => array_map(fn($v) => ['id' => (int) $v['variant_id'], 'name' => (string) $v['color_name'],
            'hex' => (string) $v['color_code'], 'stock' => (int) $v['stock_quantity'], 'images' => $v['images']], $d['variants']),
        'specs' => array_map(fn($r) => [$r['spec_label'], $r['spec_value']], $d['specs']),
        'reviews' => $d['reviews'], 'canReview' => $d['canReview'],
        'similar' => array_map(fn($r) => [
            'id' => (int) $r['product_id'], 'url' => 'product.php?id=' . (int) $r['product_id'], 'name' => $r['product_name'],
            'desc' => (string) $r['description'], 'image' => $r['image_url'] ?: 'assets/images/logos/paila-mark.png',
            'price' => (float) $r['price'] * (1 - ((float)$r['discount_percentage'] >= 5 ? (float)$r['discount_percentage'] : 0) / 100),
            'list' => (float) $r['price'], 'disc' => (float)$r['discount_percentage'] >= 5 ? (float)$r['discount_percentage'] : 0,
            'reviews' => $r['reviews'], 'rating' => $r['rating']], $d['similar']),
    ];
}
// AirPods Max (id 1): the original page's specs and text. Anything saved in the database still wins.
$airpods = $data && $data['id'] === 1 && $data['name'] === 'AirPods Max';
if ($airpods && !$data['specs']) {
    $data['specs'] = [
        ['Brand', 'Apple'],
        ['Model', 'AirPods Max'],
        ['Type', 'Over-Ear Headphones'],
        ['Connectivity', 'Bluetooth 5.0'],
        ['Battery Life', 'Up to 20 hours'],
        ['Active Noise Cancellation', 'Yes'],
        ['Transparency Mode', 'Yes'],
        ['Weight', '384.8 g'],
        ['Charging', 'Lightning Connector'],
        ['Warranty', '2 Years'],
    ];
}
$originalText = $airpods && $data['desc'] === 'High-fidelity audio with active noise cancellation.';
$data = ($data ?? ['demo' => $demo, 'sizes' => [], 'specs' => [], 'reviews' => [], 'sold' => 0]) + ['loggedIn' => $viewer > 0];
?>
<!DOCTYPE html>
<html lang="en">
  <head><script src="assets/js/paila-csrf.js"></script>
    <meta charset="utf-8" />
    <title><?= htmlspecialchars($data['name'] ?? 'Product') ?> | PAILA</title>
    <meta content="width=device-width, initial-scale=1" name="viewport" />
    <link
      href="assets/css/webflow.css"
      rel="stylesheet"
      type="text/css"
    />
    <link href="assets/css/paila-overrides.css?v=20270117" rel="stylesheet" type="text/css" />
    <link href="assets/css/paila-customer-mobile.css?v=20270117" rel="stylesheet" type="text/css" />
    <link
      href="assets/images/logos/paila.png"
      rel="shortcut icon"
      type="image/png"
    />
    <link
      rel="stylesheet"
      href="assets/vendor/swiper-bundle.min.css"
    />
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
    <!-- Phones only: the homepage product card for "You May Also Like". Desktop and tablet never load these rules. -->
    <link rel="stylesheet" href="assets/css/paila-cards.css?v=20270117" media="(max-width: 767px)" />
    <style>
/* ==========================================================================
   PAILA — Product Details module
   Standalone stylesheet. Layers on top of assets/css/webflow.css and
   assets/css/paila-overrides.css — does not modify them.
   ========================================================================== */

/* Several elements below set an explicit `display` (flex/grid) for their
   visible state and are toggled via the native `hidden` attribute in JS.
   Author CSS normally overrides the browser's built-in `[hidden]{display:none}`
   default, so without this rule those elements would ignore `hidden` and
   stay visible. This restores native hidden behavior everywhere. */
[hidden] { display: none !important; }

:root {
  --pmx-blue: #2f6bff;
  --pmx-cyan: #22b8cf;
  --pmx-ink: #231f1e; /* matches PAILA's existing ink color */
  --pmx-muted: #6b7280;
  --pmx-border: #e5e7eb;
  --pmx-bg-soft: #f8fafc;
  --pmx-orange: #f5a623;
  --pmx-green: #16a34a;
  --pmx-red: #e0605f;
}

/* ---------- Breadcrumb ---------- */
.paila-breadcrumb {
  font-size: 13px;
  color: var(--pmx-muted);
  margin: 24px 0 20px;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}
.paila-breadcrumb a { color: var(--pmx-muted); text-decoration: none; }
@media (hover:hover) {
.paila-breadcrumb a:hover { color: var(--pmx-blue); } }
.paila-breadcrumb span:last-child { color: var(--pmx-ink); font-weight: 600; }

/* ---------- Top product grid (gallery + buy box) ---------- */
.paila-product-grid {
  display: grid;
  grid-template-columns: 1.05fr 1fr;
  gap: 56px;
  align-items: start;
  margin-bottom: 48px;
}
@media (max-width: 900px) {
  .paila-product-grid { grid-template-columns: minmax(0, 1fr); gap: 32px; }
  .paila-product-grid > * { min-width: 0; }
}

.paila-product-image-card {
  position: relative;
  border: 1px solid var(--pmx-border);
  border-radius: 20px;
  background: #fff;
  padding: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 420px;
  overflow: hidden;
}
.paila-product-image-card img { max-width: 100%; max-height: 420px; object-fit: contain; }

/* Main image inline hover-zoom (Daraz/Amazon style): hovering one of the
   thumbnails below and moving the cursor over it magnifies this image. */
#paila-main-img {
  transition: transform 0.12s ease-out;
  transform: scale(1);
}
.paila-product-image-card.is-zoomed #paila-main-img { transform: scale(2); }
@media (hover: none) {
  /* Touch devices have no cursor to track — skip the magnify effect. */
  .paila-product-image-card.is-zoomed #paila-main-img { transform: scale(1); }
}

/* Full-screen image viewer: tap the product image to open; pinch / double-tap to zoom, drag to pan. */
.paila-product-image-card { position: relative; }
#paila-main-img { cursor: zoom-in; }
.paila-zoom-btn { position: absolute; right: 12px; bottom: 12px; width: 44px; height: 44px; border-radius: 50%;
  border: 1px solid #e3e9fb; background: #fff; color: #0b47f5; display: grid; place-items: center; cursor: pointer;
  box-shadow: 0 2px 8px rgba(11,27,72,.14); z-index: 2; padding: 0; }
.paila-zoom-btn svg, .paila-lb button svg { width: 22px; height: 22px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
/* Desktop zooms by hovering the thumbnails; the icon stays for keyboard users (Tab) only. */
@media (min-width: 992px) { .paila-zoom-btn:not(:focus-visible) { opacity: 0; pointer-events: none; } }
.paila-lb { position: fixed; inset: 0; z-index: 100000; background: #081028; display: none; flex-direction: column; overscroll-behavior: contain; }
.paila-lb.is-open { display: flex; }
.paila-lb-bar { display: flex; align-items: center; justify-content: space-between; gap: 8px; color: #fff; font-size: 14px; font-weight: 700;
  padding: max(10px, env(safe-area-inset-top)) max(12px, env(safe-area-inset-right)) 10px max(12px, env(safe-area-inset-left)); }
.paila-lb button { width: 44px; height: 44px; border-radius: 50%; border: 0; background: rgba(255,255,255,.14); color: #fff; display: grid; place-items: center; cursor: pointer; padding: 0; }
@media (hover:hover) {
.paila-lb button:hover { background: rgba(255,255,255,.24); } }
.paila-lb button:focus-visible { outline: 3px solid #93b4ff; outline-offset: 2px; }
.paila-lb button[disabled] { opacity: .35; cursor: default; }
.paila-lb-stage { flex: 1; min-height: 0; position: relative; overflow: hidden; display: flex; align-items: center; justify-content: center;
  touch-action: none; -webkit-user-select: none; user-select: none; }
.paila-lb-stage img { max-width: 100%; max-height: 100%; object-fit: contain; transform-origin: 50% 50%; will-change: transform; pointer-events: none; -webkit-user-drag: none; }
.paila-lb-foot { display: flex; align-items: center; justify-content: center; gap: 10px; color: #cbd5f5; font-size: 13px;
  padding: 10px 12px max(14px, env(safe-area-inset-bottom)); }
.paila-lb-hint { transition: opacity .4s; text-align: center; }
@media (prefers-reduced-motion: reduce) { .paila-lb-hint { transition: none; } }

/* Wishlist heart button on the main image — borderless white circle
   matching the You May Also Like cards. Neutral outline by default;
   fills solid red only once the user clicks it (.active, toggled by its
   own self-contained click handler — kept independent of the site-wide
   .product-wishlist class, which carries its own icon styling elsewhere
   that would otherwise double up with this one). */
.pmx-main-wishlist {
  position: absolute;
  top: 18px;
  right: 18px;
  width: 42px;
  height: 42px;
  border-radius: 50%;
  border: none;
  background: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
  z-index: 2;
  color: var(--pmx-ink);
}
.pmx-main-wishlist svg { width: 20px; height: 20px; }
@media (hover:hover) {
.pmx-main-wishlist:hover { box-shadow: 0 3px 10px rgba(0, 0, 0, 0.14); } }
.pmx-main-wishlist.active { color: var(--pmx-red); }
.pmx-main-wishlist.active svg path { fill: var(--pmx-red); }

.paila-product-thumbs { display: flex; gap: 14px; margin-top: 18px; }
.paila-thumb {
  width: 76px;
  height: 76px;
  border-radius: 14px;
  border: 1.5px solid var(--pmx-border);
  background: #fff;
  padding: 8px;
  cursor: zoom-in;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: border-color 0.15s ease;
}
.paila-thumb img { max-width: 100%; max-height: 100%; object-fit: contain; }
.paila-thumb.is-active { border-color: var(--pmx-blue); }
@media (hover:hover) {
.paila-thumb:hover { border-color: var(--pmx-blue); } }

.paila-product-details { padding-top: 4px; }
.pmx-badge {
  display: inline-block;
  background: #eef1ff;
  color: #4f5bd5;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  padding: 5px 14px;
  border-radius: 999px;
  margin-bottom: 16px;
}
.paila-product-details h1 { font-size: 38px; font-weight: 800; margin: 0 0 14px; color: var(--pmx-ink); line-height: 1.15; }
.paila-product-desc { color: var(--pmx-muted); font-size: 15px; line-height: 1.6; margin: 0 0 18px; max-width: 46ch; }
@media (max-width: 480px) {
  .paila-product-details h1 { font-size: 30px; }
}

.pmx-rating-row { display: flex; align-items: center; gap: 10px; font-size: 14px; color: var(--pmx-muted); flex-wrap: wrap; }
.pmx-rating-row a { color: inherit; text-decoration: underline; text-underline-offset: 2px; cursor: pointer; }
@media (hover:hover) {
.pmx-rating-row a:hover { color: var(--pmx-blue); } }
.pmx-stars { color: var(--pmx-orange); letter-spacing: 2px; font-size: 15px; }
.pmx-rating-score { font-weight: 700; color: var(--pmx-ink); }
.pmx-rating-sep { color: var(--pmx-border); }

.paila-divider { border: none; border-top: 1px solid var(--pmx-border); margin: 26px 0; }

.pmx-price { font-size: 32px; font-weight: 800; color: var(--pmx-ink); margin-bottom: 22px; }
.pmx-price-emi { font-size: 14px; color: var(--pmx-ink); margin-top: 0; font-weight: 600; }
.pmx-price-emi .pmx-emi-unit { color: var(--pmx-muted); font-weight: 400; }
.pmx-price-note { font-size: 13px; color: var(--pmx-muted); margin-top: 9px; }
#paila-similar .paila-discount-badge{position:absolute;top:12px;left:12px;z-index:3;padding:5px 11px;border-radius:999px;background:#EF4444;color:#fff;font-size:12px;font-weight:700;letter-spacing:.02em;line-height:16px;box-shadow:0 4px 10px rgba(239,68,68,.3)}

.paila-section-label { font-weight: 700; font-size: 14px; color: var(--pmx-ink); margin-bottom: 14px; }

.paila-swatches { display: flex; gap: 12px; }
.paila-swatch {
  width: 34px; height: 34px; border-radius: 50%; background: var(--swatch);
  border: 2px solid #fff; box-shadow: 0 0 0 1px var(--pmx-border); cursor: pointer; padding: 0;
}
.paila-swatch.is-active { box-shadow: 0 0 0 2px #fff, 0 0 0 4px var(--pmx-blue); }

.pmx-qty-flex { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 6px; }
.paila-qty { display: flex; align-items: center; border: 1px solid var(--pmx-border); border-radius: 10px; overflow: hidden; width: fit-content; }
.paila-qty-btn { width: 40px; height: 40px; border: none; background: #fff; font-size: 18px; cursor: pointer; color: var(--pmx-ink); }
@media (hover:hover) {
.paila-qty-btn:hover { background: var(--pmx-bg-soft); } }
.paila-qty-btn:disabled { opacity: 0.35; cursor: not-allowed; }
.paila-qty-val { width: 40px; text-align: center; font-weight: 600; }
.pmx-stock-note { text-align: right; }
.pmx-stock-left { font-size: 13px; color: var(--pmx-ink); }
.pmx-stock-left strong { color: #e07b1a; font-weight: 700; }
.pmx-stock-sub { font-size: 12px; color: var(--pmx-muted); }

.pmx-actions { display: flex; gap: 14px; margin: 22px 0 24px; flex-wrap: wrap; }
.pmx-btn-primary, .pmx-btn-outline {
  flex: 1; min-width: 160px; height: 52px; border-radius: 999px; font-weight: 700; font-size: 15px;
  cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px;
}
.pmx-btn-primary { border: none; background: linear-gradient(90deg, var(--pmx-blue), var(--pmx-cyan)); color: #fff; box-shadow: 0 10px 20px -8px rgba(47, 107, 255, 0.55); }
@media (hover:hover) {
.pmx-btn-primary:hover { filter: brightness(1.05); } }
.pmx-btn-primary:disabled { opacity: 0.6; cursor: not-allowed; filter: none; }
.pmx-btn-outline { background: #fff; border: 1.5px solid var(--pmx-blue); color: var(--pmx-blue); }
@media (hover:hover) {
.pmx-btn-outline:hover { background: #f3f6ff; } }

.pmx-delivery-card { border: 1px solid var(--pmx-border); border-radius: 16px; padding: 20px; }
.pmx-delivery-head { display: flex; align-items: center; gap: 10px; margin-bottom: 6px; }
.pmx-delivery-head svg { color: var(--pmx-blue); }
.pmx-delivery-title { font-weight: 700; font-size: 15px; color: var(--pmx-ink); }
.pmx-delivery-sub { font-size: 13px; color: var(--pmx-muted); margin-bottom: 14px; }
.pmx-delivery-input-row { display: flex; gap: 10px; }
.pmx-delivery-input-row input { flex: 1; height: 42px; border-radius: 10px; border: 1px solid var(--pmx-border); padding: 0 14px; font-size: 14px; }
.pmx-delivery-input-row button { height: 42px; padding: 0 22px; border-radius: 10px; border: none; background: var(--pmx-blue); color: #fff; font-weight: 700; cursor: pointer; }
.pmx-delivery-msg { font-size: 13px; color: var(--pmx-green); margin-top: 8px; min-height: 16px; }

.pmx-perks-row { display: flex; justify-content: space-between; gap: 12px; margin-top: 18px; padding-top: 18px; border-top: 1px solid var(--pmx-border); flex-wrap: wrap; }
.pmx-perk { display: flex; align-items: center; gap: 8px; font-size: 12px; color: var(--pmx-muted); }
.pmx-perk svg { color: var(--pmx-blue); flex-shrink: 0; }
.pmx-perk strong { display: block; font-size: 13px; color: var(--pmx-ink); font-weight: 700; }

/* ---------- Product information (Specifications / Description / Reviews) ---------- */
.pmx-tabs-card { border: 1px solid var(--pmx-border); border-radius: 16px; margin-bottom: 40px; overflow: hidden; background: #fff; }
.pmx-tabs-nav { display: flex; gap: 32px; padding: 0 28px; border-bottom: 1px solid var(--pmx-border); overflow-x: auto; }
.pmx-tab { background: none; border: none; padding: 20px 0; font-size: 14px; font-weight: 600; color: var(--pmx-muted); cursor: pointer; border-bottom: 2px solid transparent; white-space: nowrap; }
.pmx-tab.is-active { color: var(--pmx-blue); border-bottom-color: var(--pmx-blue); }
.pmx-tab-panel { padding: 32px 28px; }

/* Specifications */
.pmx-spec-columns { display: grid; grid-template-columns: 1fr 1fr; gap: 0 48px; margin-bottom: 20px; }
.pmx-spec-row { display: flex; justify-content: space-between; align-items: baseline; padding: 13px 0; border-bottom: 1px solid var(--pmx-border); font-size: 14px; }
.pmx-spec-row span:first-child { color: var(--pmx-muted); }
.pmx-spec-row span:last-child { color: var(--pmx-ink); font-weight: 600; text-align: right; }
@media (max-width: 700px) { .pmx-spec-columns { grid-template-columns: 1fr; gap: 0; } }

/* Description */
.pmx-desc-text { font-size: 14px; line-height: 1.75; color: var(--pmx-muted); margin: 0 0 18px; }
.pmx-desc-text strong { color: var(--pmx-ink); }
.pmx-highlights-title { font-size: 14px; font-weight: 700; color: var(--pmx-ink); margin: 24px 0 14px; }
.pmx-highlights-list { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 13px 32px; }
.pmx-highlights-list li { font-size: 14px; color: var(--pmx-muted); display: flex; align-items: flex-start; gap: 10px; }
.pmx-highlights-list li::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: var(--pmx-blue); margin-top: 7px; flex-shrink: 0; }
@media (max-width: 600px) { .pmx-highlights-list { grid-template-columns: 1fr; } }

/* ---------- Reviews ---------- */
.pmx-reviews-top { display: flex; align-items: flex-start; gap: 40px; flex-wrap: wrap; margin-bottom: 28px; }
.pmx-reviews-score-block { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; flex-shrink: 0; }
.pmx-reviews-score { font-size: 42px; font-weight: 800; color: var(--pmx-ink); line-height: 1; }
.pmx-stars-lg { color: var(--pmx-orange); font-size: 30px; letter-spacing: 2px; }
.pmx-reviews-based { font-size: 15px; color: var(--pmx-muted); }
.pmx-rating-bars { flex: 0 1 480px; min-width: 260px; }
.pmx-rating-bar-row { display: grid; grid-template-columns: 42px 1fr 72px; align-items: center; gap: 14px; font-size: 15px; color: var(--pmx-ink); margin-bottom: 20px; }
.pmx-rating-bar-row:last-child { margin-bottom: 0; }
.pmx-rating-bar-row span:last-child { color: var(--pmx-muted); text-align: right; }
.pmx-bar { height: 10px; background: var(--pmx-border); border-radius: 999px; overflow: hidden; }
.pmx-bar > div { height: 100%; background: var(--pmx-orange); }

/* Collapsed "Write a Review" prompt */
.pmx-write-review-prompt {
  display: flex; align-items: center; gap: 12px; width: 100%; text-align: left;
  border: 1px solid var(--pmx-border); border-radius: 14px; padding: 18px 22px; margin-bottom: 28px;
  background: #fff; cursor: pointer; font-family: inherit;
}
@media (hover:hover) {
.pmx-write-review-prompt:hover { border-color: var(--pmx-blue); background: #f7f9ff; } }
.pmx-write-review-prompt-icon {
  width: 36px; height: 36px; border-radius: 50%; background: #eef1ff; color: var(--pmx-blue);
  display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.pmx-write-review-prompt > span:nth-child(2) { font-size: 15px; font-weight: 700; color: var(--pmx-ink); }
.pmx-write-review-prompt-sub { font-size: 13px; color: var(--pmx-muted); margin-left: auto; }
@media (max-width: 560px) { .pmx-write-review-prompt-sub { display: none; } }

.pmx-reviews-list-heading { font-size: 20px; font-weight: 700; color: var(--pmx-ink); margin: 4px 0 16px; }

.pmx-reviews-controls { display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; padding: 18px 0; border-top: 1px solid var(--pmx-border); border-bottom: 1px solid var(--pmx-border); margin-bottom: 6px; }
.pmx-select-standalone, .pmx-select-field select { height: 38px; border-radius: 8px; border: 1px solid var(--pmx-border); padding: 0 12px; font-size: 13px; color: var(--pmx-ink); background: #fff; cursor: pointer; }
.pmx-select-field { display: flex; align-items: center; gap: 9px; font-size: 13px; color: var(--pmx-muted); }

.pmx-reviews-list { margin-top: 6px; }
.pmx-review { padding: 24px 0; border-bottom: 1px solid var(--pmx-border); }
.pmx-review:first-child { padding-top: 20px; }
.pmx-review:last-child { border-bottom: none; }
.pmx-review-head { display: flex; align-items: flex-start; gap: 14px; }
.pmx-avatar { width: 40px; height: 40px; border-radius: 50%; background: var(--pmx-bg-soft); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; color: var(--pmx-ink); flex-shrink: 0; }
.pmx-review-meta { flex: 1; min-width: 0; }
.pmx-review-name { font-weight: 700; font-size: 14px; color: var(--pmx-ink); display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.pmx-verified { font-size: 11px; font-weight: 600; color: var(--pmx-green); background: #eafaf0; border: 1px solid #bfe8cd; padding: 3px 9px; border-radius: 999px; white-space: nowrap; }
.pmx-review-sub { display: flex; align-items: center; gap: 10px; margin-top: 6px; }
.pmx-stars-sm { font-size: 18px; }
.pmx-review-time { font-size: 12px; color: var(--pmx-muted); }

.pmx-review-more { position: relative; flex-shrink: 0; }
.pmx-more-btn { width: 28px; height: 28px; border-radius: 6px; border: none; background: transparent; color: var(--pmx-muted); cursor: pointer; font-size: 16px; line-height: 1; }
@media (hover:hover) {
.pmx-more-btn:hover { background: var(--pmx-bg-soft); } }
.pmx-more-menu { position: absolute; right: 0; top: 32px; background: #fff; border: 1px solid var(--pmx-border); border-radius: 10px; box-shadow: 0 8px 20px -8px rgba(0, 0, 0, 0.18); z-index: 5; min-width: 140px; overflow: hidden; }
.pmx-more-menu button { display: block; width: 100%; text-align: left; padding: 10px 12px; background: none; border: none; font-size: 13px; color: var(--pmx-ink); cursor: pointer; }
@media (hover:hover) {
.pmx-more-menu button:hover { background: var(--pmx-bg-soft); } }

.pmx-review-title { font-size: 14px; font-weight: 700; color: var(--pmx-ink); margin: 12px 0 4px 54px; }
.pmx-review-text { font-size: 14px; color: var(--pmx-muted); line-height: 1.7; margin: 0 0 0 54px; }
.pmx-review-photos { display: flex; gap: 10px; margin: 14px 0 0 54px; }
.pmx-review-photo { width: 96px; height: 96px; border-radius: 12px; background: var(--pmx-bg-soft); border: 1px solid var(--pmx-border); overflow: hidden; }
.pmx-review-photo img { width: 100%; height: 100%; object-fit: cover; display: block; }

.pmx-review-actions { margin: 14px 0 0 54px; }
.pmx-helpful-btn { display: inline-flex; align-items: center; gap: 7px; font-size: 13px; font-weight: 600; color: var(--pmx-blue); background: none; border: none; padding: 0; cursor: pointer; }
.pmx-helpful-btn svg { flex-shrink: 0; }
@media (hover:hover) {
.pmx-helpful-btn:hover { text-decoration: underline; } }
.pmx-helpful-btn.is-active svg { fill: var(--pmx-blue); }

@media (max-width: 560px) {
  .pmx-review-title, .pmx-review-text, .pmx-review-photos, .pmx-review-actions { margin-left: 0; }
}

/* Partial-fill star rating (supports decimals like 4.5) */
.pmx-star-fill { position: relative; display: inline-block; line-height: 1; white-space: nowrap; }
.pmx-star-fill-bg { color: var(--pmx-border); letter-spacing: 1px; }
.pmx-star-fill-fg { position: absolute; top: 0; left: 0; color: var(--pmx-orange); overflow: hidden; white-space: nowrap; letter-spacing: 1px; }

/* Empty state */
.pmx-reviews-empty { text-align: center; padding: 48px 16px; }
.pmx-reviews-empty h4 { font-size: 16px; font-weight: 700; color: var(--pmx-ink); margin: 0 0 6px; }
.pmx-reviews-empty p { font-size: 13px; color: var(--pmx-muted); margin: 0 0 18px; }
.pmx-reviews-empty .pmx-btn-primary { flex: none; min-width: 0; padding: 0 26px; margin: 0 auto; }

/* Load more */
.pmx-reviews-loadmore-wrap { text-align: center; margin-top: 20px; }

/* ---------- Write a review ---------- */
.pmx-write-review { border: 1px solid var(--pmx-border); border-radius: 14px; padding: 28px; margin-bottom: 28px; background: #fff; }
.pmx-write-review-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
.pmx-write-review-head h3 { font-size: 17px; margin: 0; color: var(--pmx-ink); }
.pmx-write-review-close { width: 30px; height: 30px; border-radius: 8px; border: none; background: none; color: var(--pmx-muted); font-size: 15px; cursor: pointer; }
@media (hover:hover) {
.pmx-write-review-close:hover { background: var(--pmx-bg-soft); color: var(--pmx-ink); } }

.pmx-required { color: #dc2626; }
.pmx-optional { color: var(--pmx-muted); font-weight: 400; }

.pmx-field { margin-bottom: 22px; }
.pmx-field label { display: block; font-size: 13px; font-weight: 700; color: var(--pmx-ink); margin-bottom: 10px; }
.pmx-field-label-row { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; margin-bottom: 10px; }
.pmx-field-label-row label { margin-bottom: 0; }
.pmx-field input[type="text"], .pmx-field textarea {
  width: 100%; border: 1px solid var(--pmx-border); border-radius: 10px; padding: 12px 16px; font-size: 14px;
  font-family: inherit; background: #fff; color: var(--pmx-ink); resize: vertical;
}
.pmx-field textarea { min-height: 128px; }
.pmx-char-count { font-size: 12px; color: var(--pmx-muted); white-space: nowrap; }

.pmx-inline-count-field { position: relative; }
.pmx-inline-count-field input { padding-right: 64px; }
.pmx-inline-count { position: absolute; top: 50%; right: 14px; transform: translateY(-50%); font-size: 12px; color: var(--pmx-muted); pointer-events: none; }

.pmx-write-review-grid { display: grid; grid-template-columns: 2.1fr 1.95fr 1fr; gap: 24px; align-items: start; }
@media (max-width: 800px) { .pmx-write-review-grid { grid-template-columns: 1fr; } }

.pmx-star-input { display: flex; gap: 10px; }
.pmx-star-input-btn { background: none; border: none; font-size: 40px; line-height: 1; cursor: pointer; color: var(--pmx-blue); padding: 0; }
.pmx-star-input-btn.is-filled { color: var(--pmx-orange); }

.pmx-photo-dropzone {
  width: 100%; min-height: 128px; border-radius: 10px; border: 1.5px dashed var(--pmx-border); background: #fff;
  display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 4px;
  cursor: pointer; font-family: inherit; padding: 16px;
}
@media (hover:hover) {
.pmx-photo-dropzone:hover { border-color: var(--pmx-blue); background: #f7f9ff; } }
.pmx-photo-dropzone-icon { font-size: 20px; font-weight: 700; color: var(--pmx-blue); line-height: 1; }
.pmx-photo-dropzone-label { font-size: 13px; font-weight: 700; color: var(--pmx-blue); }
.pmx-photo-dropzone-sub { font-size: 12px; color: var(--pmx-muted); }

.pmx-photo-previews { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
.pmx-photo-preview { position: relative; width: 54px; height: 54px; border-radius: 10px; overflow: hidden; border: 1px solid var(--pmx-border); }
.pmx-photo-preview img { width: 100%; height: 100%; object-fit: cover; display: block; }
.pmx-photo-preview button { position: absolute; top: 2px; right: 2px; width: 16px; height: 16px; border-radius: 50%; background: rgba(0, 0, 0, 0.6); color: #fff; border: none; font-size: 10px; line-height: 1; cursor: pointer; }

.pmx-btn-outline-sm { padding: 12px 28px; border-radius: 10px; border: 1.5px solid var(--pmx-blue); background: #fff; color: var(--pmx-blue); font-weight: 700; font-size: 14px; cursor: pointer; }
@media (hover:hover) {
.pmx-btn-outline-sm:hover { background: #f3f6ff; } }

.pmx-form-error { font-size: 13px; color: #dc2626; margin: 4px 0 0; }
.pmx-form-actions { display: flex; justify-content: flex-end; gap: 14px; margin-top: 22px; }
.pmx-form-actions .pmx-btn-outline-sm,
.pmx-form-actions button[type="submit"] { height: 40px; padding: 0 26px; border-radius: 10px; }
.pmx-form-actions button[type="submit"] { background: var(--pmx-blue); box-shadow: none; }
@media (hover:hover) {
.pmx-form-actions button[type="submit"]:hover { background: var(--pmx-blue); filter: brightness(1.08); } }

.pmx-review-success { display: flex; align-items: center; gap: 12px; background: #eafaf0; border: 1px solid #bfe8cd; border-radius: 10px; padding: 16px 18px; font-size: 13px; color: #146c34; }
.pmx-review-success strong { font-size: 14px; }

/* ---------- You May Also Like ---------- */
.pmx-section-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 22px; }
.pmx-view-all-link { color: var(--pmx-blue); font-weight: 700; font-size: 14px; text-decoration: none; }
@media (hover:hover) {
.pmx-view-all-link:hover { text-decoration: underline; } }

/* Similar Items reuses the exact same .product-single-item card design
   as index.html — this block only sets the grid layout, nothing about
   the card itself (no border/padding/height overrides, no hiding
   .product-color or .is-magnetic — those diverged from the homepage
   card and are gone). */
.paila-similar-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 24px; margin-bottom: 64px; }
.paila-similar-m { display: none; margin: 18px 0 64px; }
/* Same card as the category pages (app/views/partials/base-styles.php). Tablet and desktop; phones use .paila-card. */
@media (min-width: 768px) {
#paila-similar .product-single-item{position:relative;display:flex;flex-direction:column;box-sizing:border-box;min-width:0;margin:0;padding:15px!important;background:#F1F5F9!important;border:1px solid rgba(203,213,225,.4)!important;border-radius:22px!important;box-shadow:0 10px 30px rgba(0,0,0,.03);transition:all .3s}
@media (hover:hover) {
#paila-similar .product-single-item:hover{transform:translateY(-8px);border-color:#3B5BDB!important;box-shadow:0 20px 40px rgba(0,0,0,.06)} }
#paila-similar .product-thumbnail-wrap{position:relative;width:100%;height:auto!important;aspect-ratio:1/1;margin:0 0 15px!important;padding:0!important;background:#E2E8F0!important;border-radius:20px!important;overflow:hidden}
#paila-similar .deal-image{display:block;width:100%!important;height:100%!important;max-width:none;object-fit:contain;padding:8%;box-sizing:border-box}
#paila-similar .product-content{position:relative;display:flex;flex-direction:column;flex:1;padding:0 4px 54px!important;text-align:left}
#paila-similar .product-title-wrap{display:block}
#paila-similar .product-title{margin:0 0 5px!important;font-size:16px!important;font-weight:700;line-height:20px!important;color:#1F2937}
#paila-similar .product-price{position:absolute;left:4px;bottom:0;margin:0!important;font-size:16px!important;font-weight:800;line-height:20px;color:#1F2937;white-space:nowrap}
#paila-similar .product-single-item,#paila-similar .product-single-item *{font-family:Inter,system-ui,sans-serif!important}
#paila-similar .product-price{font-size:16.32px!important;letter-spacing:-.1632px}
#paila-similar .product-price del{display:block;font-size:12.5px!important;font-weight:500;line-height:15px;letter-spacing:0;color:#94a3b8;opacity:1!important}
#paila-similar .product-color{margin:0 0 6px;min-height:35px;overflow:hidden;font-size:13px;line-height:18px;color:#6B7280}
#paila-similar .product-rating{display:flex;align-items:center;gap:5px;margin:0!important}
#paila-similar .product-star{width:12px;height:12px}
#paila-similar .total-rating{font-size:14px;color:#6B7280}
#paila-similar .is-magnetic{position:absolute;right:0;bottom:0}
#paila-similar .cart-button{display:inline-flex;align-items:center;justify-content:center;min-height:40px;margin:0;padding:0 18px!important;background:transparent;border:1px solid #2f6fe4!important;border-radius:999px!important}
@media (hover:hover) {
#paila-similar .cart-button:hover{background:#2f6fe4} }
#paila-similar .button-color{color:#2f6fe4!important;font-size:13px;font-weight:700}
#paila-similar .cart-button:hover .button-color{color:#fff!important}
}
@media (max-width: 767px) { .paila-product-page #paila-similar { display: none; } .paila-similar-m { display: grid; } }
@media (max-width: 900px) { .paila-similar-grid { grid-template-columns: repeat(2, 1fr); } }

/* ---------- Data-driven additions (same tokens as above) ---------- */
.paila-product-thumbs { flex-wrap: wrap; }
.paila-swatch.is-out { opacity: 0.35; }
.paila-sizes { display: flex; flex-wrap: wrap; gap: 10px; }
.paila-size { min-width: 46px; height: 40px; padding: 0 12px; border-radius: 10px; border: 1.5px solid var(--pmx-border); background: #fff; color: var(--pmx-ink); font-weight: 600; font-size: 14px; cursor: pointer; }
.paila-size.is-active { border-color: var(--pmx-blue); }
@media (hover:hover) {
.paila-size:hover { border-color: var(--pmx-blue); } }
.paila-size.is-active { color: var(--pmx-blue); }
.pmx-old-price { text-decoration: line-through; color: var(--pmx-muted); font-weight: 400; }

    </style>
  </head>
  <body class="paila-product-page">
    <section class="navbar-logo-left">
      <div
        data-animation="default"
        data-collapse="medium"
        data-duration="400"
        role="banner"
        class="navbar-logo-left-container w-nav"
      >
        <div class="container overflow-visible">
          <div class="navbar-wrapper">
            <a href="./index.html" class="navbar-brand w-nav-brand"
              ><img
                src="assets/images/logos/paila.png"
                loading="lazy"
                alt="PAILA logo"
                class="logo-iimage"
            /></a>

            <nav role="navigation" class="nav-menu-wrapper w-nav-menu">
              <ul role="list" class="nav-menu-two w-list-unstyled">
                <li>
                  <div data-hover="false" data-delay="0" class="link-list-dropdown-wrapper w-dropdown">
                    <div class="link-list-dropdown-toggle w-dropdown-toggle">
                      <div class="text-block-7">Category</div>
                      <div class="link-list-dropdown-icon w-embed">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 12 12">
                          <path d="M10.293,3.293,6,7.586,1.707,3.293A1,1,0,0,0,.293,4.707l5,5a1,1,0,0,0,1.414,0l5-5a1,1,0,1,0-1.414-1.414Z" fill="currentColor"></path>
                        </svg>
                      </div>
                    </div>

                    <nav class="navmenu-dropdown w-dropdown-list">
                      <a href="#" class="mega-menu-title w-dropdown-link">Popular Categories</a>
                      <ul role="list" class="navmenu-dropdown-section-list">
                        <li class="navmenu-dropdown-section-list-item"><a href="#" class="navmenu-dropdown-section-link w-inline-block"><img class="mega-menu-image" src="assets/images/banners/banner-1.png" alt=""><div><div class="navmenu-dropdown-section-link-heading">Furniture</div></div></a></li>
                        <li class="navmenu-dropdown-section-list-item"><a href="#" class="navmenu-dropdown-section-link w-inline-block"><img class="mega-menu-image" src="assets/images/banners/banner-4.png" alt=""><div><div class="navmenu-dropdown-section-link-heading">Hand Bag</div></div></a></li>
                        <li class="navmenu-dropdown-section-list-item"><a href="#" class="navmenu-dropdown-section-link w-inline-block"><img class="mega-menu-image" src="assets/images/banners/banner-2.png" alt=""><div><div class="navmenu-dropdown-section-link-heading">Shoe</div></div></a></li>
                        <li class="navmenu-dropdown-section-list-item"><a href="#" class="navmenu-dropdown-section-link w-inline-block"><img class="mega-menu-image" src="assets/images/banners/banner-5.png" alt=""><div><div class="navmenu-dropdown-section-link-heading">Headphone</div></div></a></li>
                        <li class="navmenu-dropdown-section-list-item"><a href="#" class="navmenu-dropdown-section-link w-inline-block"><img class="mega-menu-image" src="assets/images/banners/banner-3.png" alt=""><div><div class="navmenu-dropdown-section-link-heading">Laptop</div></div></a></li>
                        <li class="navmenu-dropdown-section-list-item"><a href="#" class="navmenu-dropdown-section-link w-inline-block"><img class="mega-menu-image" src="assets/images/banners/banner-6.png" alt=""><div><div class="navmenu-dropdown-section-link-heading">Book</div></div></a></li>
                      </ul>
                    </nav>
                  </div>
                </li>

                <li>
                  <a
                    href="#"
                    class="nav-link"
                    data-paila-hide-on-search="1"
                    data-paila-search-anchor="deals"
                    >Deals</a
                  >
                </li>
                <li>
                  <a href="#" class="nav-link" data-paila-hide-on-search="1"
                    >What&#39;s New</a
                  >
                </li>
                <li class="paila-deliver-to">
                  <a href="#" class="nav-link paila-deliver-to-trigger" data-paila-hide-on-search="1"
                     aria-haspopup="true" aria-expanded="false">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-7.5 7-12a7 7 0 1 0-14 0c0 4.5 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg>
                    Deliver to: <span class="paila-deliver-to-name">Kathmandu</span>
                    <svg class="paila-deliver-to-chevron" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                  </a>
                  <div class="paila-deliver-to-panel" hidden></div>
                </li>
              </ul>

              <div class="search">
                <form action="/search" class="search-form w-form">
                  <input
                    class="search-input jetboost-list-search-input-znwz w-input"
                    maxlength="150"
                    name="query"
                    placeholder="Search Product"
                    type="search"
                    id="search-input"
                  />
                  <span class="paila-search-placeholder" aria-hidden="true"
                    >Search Product</span
                  >
                  <button class="search-btn" type="submit" aria-label="Search">
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                      <path opacity="0.8" d="M8.33317 3.33317C5.57175 3.33317 3.33317 5.57175 3.33317 8.33317C3.33317 11.0946 5.57175 13.3332 8.33317 13.3332C11.0946 13.3332 13.3332 11.0946 13.3332 8.33317C13.3332 5.57175 11.0946 3.33317 8.33317 3.33317ZM1.6665 8.33317C1.6665 4.65127 4.65127 1.6665 8.33317 1.6665C12.0151 1.6665 14.9998 4.65127 14.9998 8.33317C14.9998 9.87376 14.4773 11.2923 13.5997 12.4212L18.0891 16.9106C18.4145 17.236 18.4145 17.7637 18.0891 18.0891C17.7637 18.4145 17.236 18.4145 16.9106 18.0891L12.4212 13.5997C11.2923 14.4773 9.87376 14.9998 8.33317 14.9998C4.65127 14.9998 1.6665 12.0151 1.6665 8.33317Z" fill="#231F1E"/>
                    </svg>
                  </button>
                </form>
              </div>
            </nav>

            <div class="nav-right-content" id="paila-nav-right">

<!-- Wishlist -->
              <a href="user/dashboard.php#wishlist" class="nav-right-link w-inline-block paila-wishlist-link">
                <div class="nav-icon paila-badge-anchor">
                  <img src="assets/icons/icon-product.svg" loading="lazy" alt="" style="filter:brightness(0) invert(1);" />
                  <span class="paila-nav-badge" id="paila-wishlist-badge" hidden>0</span>
                </div>
                <div>Wishlist</div>
              </a>

              <!-- Cart -->
              <a href="cart.php" class="nav-right-link w-inline-block paila-cart-link">
                <div class="nav-icon paila-badge-anchor">
                  <img src="assets/icons/shopping-cart-add.png" loading="lazy" alt="" style="filter:brightness(0) invert(1);" />
                  <span class="paila-nav-badge" id="paila-cart-badge" hidden>0</span>
                </div>
                <div>Cart</div>
              </a>

              <!-- Account (logged-out markup shown by default; JS swaps to
                   logged-in avatar + dropdown once auth/check-session.php
                   confirms an active session) -->
              <div class="paila-account-area mr-45" id="paila-account-area">
                <a href="login/index.php" class="nav-right-link w-inline-block" id="paila-account-link">
                  <div class="nav-icon">
                    <img src="assets/icons/user.png" loading="lazy" alt="" style="filter:brightness(0) invert(1);" />
                  </div>
                  <div>Account</div>
                </a>
              </div>
            </div>

            <div class="nav-actions">
              <button
                type="button"
                class="nav-search-button"
                aria-label="Open search"
              >
                <svg width="18" height="18" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                  <path d="M8.33317 3.33317C5.57175 3.33317 3.33317 5.57175 3.33317 8.33317C3.33317 11.0946 5.57175 13.3332 8.33317 13.3332C11.0946 13.3332 13.3332 11.0946 13.3332 8.33317C13.3332 5.57175 11.0946 3.33317 8.33317 3.33317ZM1.6665 8.33317C1.6665 4.65127 4.65127 1.6665 8.33317 1.6665C12.0151 1.6665 14.9998 4.65127 14.9998 8.33317C14.9998 9.87376 14.4773 11.2923 13.5997 12.4212L18.0891 16.9106C18.4145 17.236 18.4145 17.7637 18.0891 18.0891C17.7637 18.4145 17.236 18.4145 16.9106 18.0891L12.4212 13.5997C11.2923 14.4773 9.87376 14.9998 8.33317 14.9998C4.65127 14.9998 1.6665 12.0151 1.6665 8.33317Z" fill="currentColor"/>
                </svg>
              </button>

              <!-- Compact icon cluster shown only ≤479px (small mobile) -->
              <div class="paila-mobile-nav-icons" id="paila-mobile-nav-icons">
                <a href="user/dashboard.php#wishlist" class="paila-badge-anchor" aria-label="Wishlist">
                  <img src="assets/icons/icon-product.svg" alt="" style="filter:brightness(0) invert(1);" />
                  <span class="paila-nav-badge" id="paila-wishlist-badge-m" hidden>0</span>
                </a>
                <a href="cart.php" class="paila-badge-anchor" aria-label="Cart">
                  <img src="assets/icons/shopping-cart-add.png" alt="" style="filter:brightness(0) invert(1);" />
                  <span class="paila-nav-badge" id="paila-cart-badge-m" hidden>0</span>
                </a>
                <a href="login/index.php" id="paila-account-link-m" aria-label="Account">
                  <img src="assets/icons/user.png" alt="" style="width:20px;height:20px;filter:brightness(0) invert(1);" />
                </a>
              </div>

              <div class="menu-button w-nav-button">
                <div class="w-icon-nav-menu"></div>
              </div>
            </div>

          </div>
          <div class="paila-search-panel" id="paila-search-panel" aria-hidden="true">
            <div
              class="paila-search-panel-inner"
              id="paila-search-panel-inner"
              role="listbox"
              aria-label="Product search results"
            ></div>
          </div>
          <div
            class="paila-mobile-search-overlay"
            id="paila-mobile-search-overlay"
            aria-hidden="true"
          >
            <div class="paila-mobile-search-shell">
              <div class="paila-mobile-search-topbar">
                <button
                  type="button"
                  class="paila-mobile-search-back"
                  id="paila-mobile-search-back"
                  aria-label="Back"
                >
                  <span aria-hidden="true">&larr;</span>
                </button>
                <div class="paila-mobile-search-title">Search</div>
                <div class="paila-mobile-search-spacer"></div>
              </div>

              <form class="paila-mobile-search-form" id="paila-mobile-search-form">
                <div class="paila-mobile-search-input-wrap">
                  <svg width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="M8.33317 3.33317C5.57175 3.33317 3.33317 5.57175 3.33317 8.33317C3.33317 11.0946 5.57175 13.3332 8.33317 13.3332C11.0946 13.3332 13.3332 11.0946 13.3332 8.33317C13.3332 5.57175 11.0946 3.33317 8.33317 3.33317ZM1.6665 8.33317C1.6665 4.65127 4.65127 1.6665 8.33317 1.6665C12.0151 1.6665 14.9998 4.65127 14.9998 8.33317C14.9998 9.87376 14.4773 11.2923 13.5997 12.4212L18.0891 16.9106C18.4145 17.236 18.4145 17.7637 18.0891 18.0891C17.7637 18.4145 17.236 18.4145 16.9106 18.0891L12.4212 13.5997C11.2923 14.4773 9.87376 14.9998 8.33317 14.9998C4.65127 14.9998 1.6665 12.0151 1.6665 8.33317Z" fill="currentColor"/>
                  </svg>
                  <input
                    class="paila-mobile-search-input"
                    id="paila-mobile-search-input"
                    type="search"
                    name="query"
                    placeholder="Search"
                    maxlength="150"
                    aria-label="Search products"
                  />
                </div>
              </form>

              <div class="paila-mobile-search-body">
                <section class="paila-mobile-search-section">
                  <div class="paila-mobile-search-section-head">
                    <h2>Suggestions</h2>
                  </div>
                  <div class="paila-mobile-search-chips" id="paila-mobile-search-chips"></div>
                </section>

                <section class="paila-mobile-search-section">
                  <div class="paila-mobile-search-section-head">
                    <h2>History</h2>
                    <button
                      type="button"
                      class="paila-mobile-search-clear"
                      id="paila-mobile-search-clear"
                    >
                      Clear all
                    </button>
                  </div>
                  <div class="paila-mobile-search-history" id="paila-mobile-search-history"></div>
                </section>

                <section class="paila-mobile-search-section">
                  <div class="paila-mobile-search-section-head">
                    <h2>Results</h2>
                  </div>
                  <div class="paila-mobile-search-results" id="paila-mobile-search-results"></div>
                </section>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <main class="paila-page-main">
      <div class="container">
        <script src="assets/js/paila-from-home.js?v=20270101"></script><a class="paila-back paila-back-trail" href="index.html"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12H4m6-6-6 6 6 6"/></svg>Back to Home</a><div class="paila-breadcrumb paila-trail" id="paila-breadcrumb"></div>

        <section class="paila-product-grid">
          <div class="paila-product-gallery">
            <div class="paila-product-image-card" id="paila-image-card">
              <button type="button" class="pmx-main-wishlist" id="pmx-main-wishlist-btn" data-product-id="<?= (int) ($data['id'] ?? 0) ?: '' ?>" aria-label="Add to wishlist">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <path d="M12 20.6s-7.2-4.4-9.6-8.7C.8 8.6 2.2 5 5.7 4.3c2-.4 3.9.5 5.3 2.2l1 1.2 1-1.2c1.4-1.7 3.3-2.6 5.3-2.2 3.5.7 4.9 4.3 3.3 7.6-2.4 4.3-9.6 8.7-9.6 8.7Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
                </svg>
              </button>
              <img id="paila-main-img" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="" />
            </div>

            <div class="paila-product-thumbs" id="paila-thumbs"></div>
          </div>

          <div class="paila-product-details">
            <span class="pmx-badge" id="paila-badge"></span>
            <h1 id="paila-title"><?= htmlspecialchars($data['name'] ?? '') ?></h1>
            <p class="paila-product-desc" id="paila-desc"></p>

            <div class="pmx-rating-row" id="paila-rating-row"></div>

            <hr class="paila-divider" />

            <div class="pmx-price" id="paila-price"></div>
            <div class="pmx-price-emi" id="paila-old-price" hidden></div>

            <hr class="paila-divider" />

            <div id="paila-color-block">
              <div class="paila-section-label">Choose a Color</div>
              <div class="paila-swatches" id="paila-swatches"></div>
              <hr class="paila-divider" />
            </div>

            <div id="paila-size-block" hidden>
              <div class="paila-section-label">Choose a Size</div>
              <div class="paila-sizes" id="paila-sizes"></div>
              <hr class="paila-divider" />
            </div>

            <div class="pmx-qty-flex">
              <div>
                <div class="paila-section-label">Quantity</div>
                <div class="paila-qty" role="group" aria-label="Quantity">
                  <button
                    type="button"
                    class="paila-qty-btn"
                    id="paila-qty-minus"
                    aria-label="Decrease quantity"
                  >
                    −
                  </button>
                  <div class="paila-qty-val" id="paila-qty-val">1</div>
                  <button
                    type="button"
                    class="paila-qty-btn"
                    id="paila-qty-plus"
                    aria-label="Increase quantity"
                  >
                    +
                  </button>
                </div>
              </div>

              <div class="pmx-stock-note">
                <div class="pmx-stock-left" id="paila-stock-line"></div>
                <div class="pmx-stock-sub" id="paila-stock-sub"></div>
              </div>
            </div>

            <div class="pmx-actions">
              <button
                type="button"
                class="pmx-btn-primary"
                id="paila-buy-now"
              >
                Shop Now
              </button>
              <button
                type="button"
                class="pmx-btn-outline"
                id="paila-add-to-cart"
              >
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <path d="M3 4h2l2.4 12.2A2 2 0 0 0 9.36 18h7.72a2 2 0 0 0 1.96-1.6L20.6 8H6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                  <circle cx="9.5" cy="21" r="1.4" fill="currentColor" />
                  <circle cx="17.5" cy="21" r="1.4" fill="currentColor" />
                </svg>
                Add to Cart
              </button>
            </div>

            <div class="pmx-delivery-card">
              <div class="pmx-delivery-head">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <path d="M12 21s7-6.1 7-11.5A7 7 0 0 0 5 9.5C5 14.9 12 21 12 21Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                  <circle cx="12" cy="9.5" r="2.4" stroke="currentColor" stroke-width="2" />
                </svg>
                <span class="pmx-delivery-title">Check Delivery</span>
              </div>
              <div class="pmx-delivery-sub">
                Enter your postal code to check delivery availability
              </div>
              <div class="pmx-delivery-input-row">
                <input
                  type="text"
                  id="paila-postal"
                  inputmode="numeric"
                  placeholder="Postal code"
                />
                <button type="button" id="paila-check-postal">Check</button>
              </div>
              <div class="pmx-delivery-msg" id="paila-postal-msg"></div>

              <div class="pmx-perks-row">
                <div class="pmx-perk">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M3 7h11v9H3V7Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                    <path d="M14 10h4l3 3v3h-7v-6Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                    <path d="M7 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z" stroke="currentColor" stroke-width="2" />
                    <path d="M18 18a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z" stroke="currentColor" stroke-width="2" />
                  </svg>
                  <div><strong>Free Delivery</strong><span>2-3 days</span></div>
                </div>
                <div class="pmx-perk">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M12 3l7 3v6c0 4.4-3 7.6-7 9-4-1.4-7-4.6-7-9V6l7-3Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                    <path d="M9 12l2 2 4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                  </svg>
                  <div><strong>2 Year Warranty</strong><span>Official product</span></div>
                </div>
                <div class="pmx-perk">
                  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M4 12a8 8 0 0 1 13.66-5.66L20 8" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                    <path d="M20 4v4h-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    <path d="M20 12a8 8 0 0 1-13.66 5.66L4 16" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                    <path d="M4 20v-4h4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                  </svg>
                  <div><strong>30-Day Returns</strong><span>Hassle-free</span></div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <div class="pmx-tabs-card" id="pmx-tabs-card">
          <div class="pmx-tabs-nav" role="tablist">
            <button type="button" class="pmx-tab is-active" data-tab="specs">Specifications</button>
            <button type="button" class="pmx-tab" data-tab="description">Description</button>
            <button type="button" class="pmx-tab" data-tab="reviews" id="pmx-reviews-tab-label">Reviews</button>
          </div>

          <div class="pmx-tab-panel" data-panel="specs">
            <div class="pmx-spec-columns" id="paila-specs"></div>
          </div>

          <div class="pmx-tab-panel" data-panel="description" hidden>
            <p class="pmx-desc-text" id="paila-long-desc"></p>
            <?php if ($originalText): ?>
            <template id="paila-original-desc" data-tagline="A perfect balance of high-fidelity audio and the effortless magic of AirPods.">
            <p class="pmx-desc-text">
              <strong>AirPods Max</strong> deliver an unparalleled listening
              experience with high-fidelity audio, industry-leading Active
              Noise Cancellation, and Transparency mode. The over-ear design
              provides a perfect fit and exceptional comfort, while the
              premium materials and craftsmanship make them a statement of
              style.
            </p>
            <p class="pmx-desc-text">
              With computational audio, a powerful H1 chip in each ear cup,
              and a custom acoustic design, AirPods Max reinvent over-ear
              headphones — light enough for all-day listening, and precise
              enough for critical listeners.
            </p>

            <div class="pmx-highlights-title">Highlights</div>
            <ul class="pmx-highlights-list">
              <li>High-fidelity audio</li>
              <li>Active Noise Cancellation</li>
              <li>Transparency mode</li>
              <li>Comfortable over-ear design</li>
              <li>Up to 20 hours of battery life</li>
              <li>Premium stainless steel &amp; mesh materials</li>
            </ul>
            </template>
            <?php endif; ?>
          </div>

          <div class="pmx-tab-panel" data-panel="reviews" hidden>
            <div class="pmx-reviews-top" id="pmx-reviews-top">
              <div class="pmx-reviews-score-block">
                <div class="pmx-reviews-score" id="pmx-reviews-score"></div>
                <div class="pmx-stars-lg" id="pmx-stars-lg" aria-hidden="true"></div>
                <div class="pmx-reviews-based" id="pmx-reviews-heading"></div>
              </div>
              <div class="pmx-rating-bars" id="pmx-rating-bars"></div>
            </div>

            <!-- Collapsed prompt: default state -->
            <button type="button" class="pmx-write-review-prompt" id="pmx-write-review-prompt" data-action="open-write-review">
              <span class="pmx-write-review-prompt-icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path d="M12 20h9" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                  <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
                </svg>
              </span>
              <span>Write a Review</span>
              <span class="pmx-write-review-prompt-sub">Share your experience with other shoppers</span>
            </button>

            <!-- Expanded form -->
            <div class="pmx-write-review" id="pmx-write-review" hidden>
              <div class="pmx-write-review-inner">
                <div class="pmx-write-review-head">
                  <h3>Write a Review</h3>
                  <button type="button" class="pmx-write-review-close" id="pmx-write-review-close" aria-label="Close">✕</button>
                </div>

                <div id="pmx-login-prompt" hidden>
                  <p class="pmx-desc-text" style="margin-bottom: 14px;">
                    Please log in to write a review.
                  </p>
                  <a href="login/index.php" id="pmx-login-link" class="pmx-btn-outline-sm">Log In</a>
                </div>

                <form id="pmx-review-form">
                  <div class="pmx-field">
                    <label>Your Rating <span class="pmx-required">*</span></label>
                    <div class="pmx-star-input" id="pmx-star-input" role="radiogroup" aria-label="Your rating">
                      <button type="button" class="pmx-star-input-btn" data-value="1" aria-label="1 star">☆</button>
                      <button type="button" class="pmx-star-input-btn" data-value="2" aria-label="2 stars">☆</button>
                      <button type="button" class="pmx-star-input-btn" data-value="3" aria-label="3 stars">☆</button>
                      <button type="button" class="pmx-star-input-btn" data-value="4" aria-label="4 stars">☆</button>
                      <button type="button" class="pmx-star-input-btn" data-value="5" aria-label="5 stars">☆</button>
                    </div>
                  </div>

                  <div class="pmx-write-review-grid">
                    <div class="pmx-field">
                      <label for="pmx-review-title">Review Title <span class="pmx-required">*</span></label>
                      <div class="pmx-inline-count-field">
                        <input type="text" id="pmx-review-title" maxlength="100" placeholder="What did you like about this product?" />
                        <span class="pmx-inline-count"><span id="pmx-title-count-val">0</span>/100</span>
                      </div>
                    </div>

                    <div class="pmx-field">
                      <div class="pmx-field-label-row">
                        <label for="pmx-review-body">Your Review <span class="pmx-required">*</span></label>
                        <span class="pmx-char-count"><span id="pmx-char-count-val">0</span>/1000</span>
                      </div>
                      <textarea id="pmx-review-body" maxlength="1000" placeholder="Share your experience with this product..."></textarea>
                    </div>

                    <div class="pmx-field">
                      <label>Add Photos <span class="pmx-optional">(Optional)</span></label>
                      <button type="button" class="pmx-photo-dropzone" id="pmx-add-photo-btn" disabled>
                        <span class="pmx-photo-dropzone-icon" aria-hidden="true">+</span>
                        <span class="pmx-photo-dropzone-label">Add Photos</span>
                        <span class="pmx-photo-dropzone-sub">Not available yet</span>
                      </button>
                      <input type="file" id="pmx-photo-input" accept="image/*" multiple hidden />
                      <div class="pmx-photo-previews" id="pmx-photo-previews"></div>
                    </div>
                  </div>

                  <div class="pmx-form-error" id="pmx-form-error" hidden></div>

                  <div class="pmx-form-actions">
                    <button type="button" class="pmx-btn-outline-sm" id="pmx-cancel-review">Cancel</button>
                    <button type="submit" class="pmx-btn-primary" style="flex: none;">
                      Submit Review
                    </button>
                  </div>
                </form>

                <div class="pmx-review-success" id="pmx-review-success" hidden>
                  <strong>✓ Thank you for your review!</strong>
                  <span>Your review has been submitted successfully.</span>
                </div>
              </div>
            </div>

            <div class="pmx-reviews-list-heading" id="pmx-reviews-list-heading">All Reviews</div>

            <div class="pmx-reviews-controls" id="pmx-reviews-controls">
              <select id="pmx-review-filter" class="pmx-select-standalone">
                <option value="all">All Reviews</option>
                <option value="5">5 Star</option>
                <option value="4">4 Star</option>
                <option value="3">3 Star</option>
                <option value="2">2 Star</option>
                <option value="1">1 Star</option>
              </select>
              <div class="pmx-select-field">
                <label for="pmx-review-sort">Sort by:</label>
                <select id="pmx-review-sort">
                  <option value="relevant">Most Relevant</option>
                  <option value="recent">Most Recent</option>
                  <option value="highest">Highest Rating</option>
                  <option value="lowest">Lowest Rating</option>
                </select>
              </div>
            </div>

            <div class="pmx-reviews-list" id="pmx-reviews-list"></div>

            <div class="pmx-reviews-empty" id="pmx-reviews-empty" hidden>
              <h4>No reviews yet</h4>
              <p>Be the first customer to share your experience.</p>
              <button type="button" class="pmx-btn-primary" data-action="open-write-review">Write a Review</button>
            </div>

            <div class="pmx-reviews-loadmore-wrap">
              <button type="button" class="pmx-btn-outline-sm pmx-view-all-reviews-btn" id="pmx-load-more-reviews">View All Reviews</button>
            </div>
          </div>
        </div>

        <div class="pmx-section-head">
          <h2 class="paila-section-title" style="margin: 0;">You May Also Like</h2>
          <a href="category.php" class="pmx-view-all-link" id="paila-view-all">View All</a>
        </div>
        <div class="paila-similar-grid" id="paila-similar"></div>
      </div>
    </main>

    <script type="application/json" id="paila-pd-data"><?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
    <script src="catalog-data.php"></script>
<script src="assets/js/paila-demo-catalog.js?v=20270102-price2"></script>
    <script src="assets/js/paila-product-detail.js?v=20261231e"></script>

    <script
      src="assets/vendor/jquery.min.js"
      type="text/javascript"
    ></script>
    <script
      src="assets/vendor/webflow.js"
      type="text/javascript"
    ></script>
    <script src="assets/vendor/swiper-bundle.min.js"></script>
    <script src="assets/js/paila-auth-guard.js?v=20261221" type="text/javascript"></script>
    <script src="assets/js/paila-toast.js?v=20261231e" type="text/javascript"></script>
    <script src="assets/js/paila-shop.js?v=20261221" type="text/javascript"></script>
    <script src="assets/js/paila-location.js?v=20261231e" type="text/javascript"></script>

    <script>
      $(document).ready(function () {
        /* Wishlist toggle + Add to Cart: handled by the shared
           assets/js/paila-shop.js delegated listener — see above. */

        $(".product-single-item[data-paila-url]").on("click", function (e) {
          var $target = $(e.target);
          if ($target.closest(".product-wishlist").length) return;
          if ($target.closest(".cart-button").length) return;
          var url = $(this).attr("data-paila-url");
          if (url) {
            window.location.href = url;
          }
        });
      });
    </script>

    <script>
      (function () {
        var desktopQuery = window.matchMedia("(min-width: 992px)");
        var searchWrap = document.querySelector(".navbar-logo-left .search");
        var navLabelsToHide = new Set(["Deals", "What's New", "Delivery"]);
        var searchInput = document.querySelector("#search-input");
        var panel = document.getElementById("paila-search-panel");
        var panelInner = document.getElementById("paila-search-panel-inner");
        var panelRoot = document.querySelector(
          ".navbar-logo-left .navbar-logo-left-container .container.overflow-visible"
        );
        var products = null;

        if (!searchWrap) {
          return;
        }

        function normalizeText(value) {
          return String(value || "")
            .toLowerCase()
            .replace(/\s+/g, " ")
            .trim();
        }

        function escapeHtml(value) {
          return String(value || "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/\"/g, "&quot;")
            .replace(/'/g, "&#39;");
        }

        function buildStarsHtml(starCount) {
          var filled = Math.max(0, Math.min(5, Number(starCount) || 0));
          var result = "";
          for (var i = 0; i < filled; i++) result += "&#9733;";
          for (var j = filled; j < 5; j++) result += "&#9734;";
          return result;
        }

        function collectProducts() {
          var seen = new Map();
          var cards = Array.prototype.slice.call(
            document.querySelectorAll(".product-single-item")
          );

          cards.forEach(function (card) {
            var titleEl = card.querySelector(".product-title");
            var priceEl = card.querySelector(".product-price");
            var imgEl =
              card.querySelector("img.deal-image") || card.querySelector("img");
            var ratingEl = card.querySelector(".total-rating");
            var starCount = card.querySelectorAll(".product-star").length;
            var url = card.getAttribute("data-paila-url") || "";

            var title = titleEl ? titleEl.textContent.trim() : "";
            if (!title) return;

            var key = normalizeText(title);
            if (seen.has(key)) return;

            seen.set(key, {
              title: title,
              price: priceEl ? priceEl.textContent.trim() : "",
              img: imgEl ? imgEl.getAttribute("src") : "",
              rating: ratingEl ? ratingEl.textContent.trim() : "",
              stars: starCount,
              url: url,
            });
          });

          var values = Array.from(seen.values());
          if (values.length) return values;

          // Fallback so search still works on pages without product cards.
          return [
            {
              title: "AirPods Max",
              price: "$549.00",
              img: "assets/images/products/electronics/airpod-promax-pink.png",
              rating: "(121)",
              stars: 5,
              url: "airpods-max.html",
            },
          ];
        }

        function getDealsLink() {
          var anchored = document.querySelector(
            '.navbar-logo-left .nav-link[data-paila-search-anchor="deals"]'
          );
          if (anchored) return anchored;

          return Array.prototype.find.call(
            document.querySelectorAll(".navbar-logo-left .nav-link"),
            function (link) {
              return link.textContent.trim() === "Deals";
            }
          );
        }

        function getDealsAnchorLeft(dealsLink) {
          try {
            var walker = document.createTreeWalker(
              dealsLink,
              NodeFilter.SHOW_TEXT,
              {
                acceptNode: function (node) {
                  return node.nodeValue && node.nodeValue.trim()
                    ? NodeFilter.FILTER_ACCEPT
                    : NodeFilter.FILTER_REJECT;
                },
              }
            );

            var textNode = walker.nextNode();
            if (!textNode || !textNode.nodeValue) {
              return dealsLink.getBoundingClientRect().left;
            }

            var nodeValue = textNode.nodeValue;
            var indexOfA = nodeValue.toLowerCase().indexOf("a");
            if (indexOfA < 0) {
              return dealsLink.getBoundingClientRect().left;
            }

            var range = document.createRange();
            range.setStart(textNode, indexOfA);
            range.setEnd(textNode, Math.min(indexOfA + 1, nodeValue.length));

            var rect = range.getBoundingClientRect();
            if (!rect || !isFinite(rect.left) || rect.left === 0) {
              return dealsLink.getBoundingClientRect().left;
            }

            return rect.left;
          } catch (error) {
            return dealsLink.getBoundingClientRect().left;
          }
        }

        function getNavLinksToHide() {
          var explicit = Array.prototype.slice.call(
            document.querySelectorAll(
              ".navbar-logo-left ul.nav-menu-two .nav-link[data-paila-hide-on-search]"
            )
          );

          if (explicit.length) return explicit;

          return Array.prototype.filter.call(
            document.querySelectorAll(
              ".navbar-logo-left ul.nav-menu-two .nav-link"
            ),
            function (link) {
              return navLabelsToHide.has(link.textContent.trim());
            }
          );
        }

        function setNavLinksHidden(hidden) {
          getNavLinksToHide().forEach(function (link) {
            var item = link.closest("li") || link;
            item.classList.toggle("paila-nav-hidden", hidden);

            if (hidden) {
              link.setAttribute("aria-hidden", "true");
              link.dataset.pailaTabindex = link.getAttribute("tabindex") || "";
              link.setAttribute("tabindex", "-1");
              return;
            }

            link.removeAttribute("aria-hidden");

            if ("pailaTabindex" in link.dataset) {
              var previousTabindex = link.dataset.pailaTabindex;
              if (previousTabindex === "") {
                link.removeAttribute("tabindex");
              } else {
                link.setAttribute("tabindex", previousTabindex);
              }
              delete link.dataset.pailaTabindex;
            } else {
              link.removeAttribute("tabindex");
            }
          });
        }

        function updateExpandedWidth() {
          var dealsLink = getDealsLink();

          if (!desktopQuery.matches || !dealsLink) {
            searchWrap.style.setProperty("--paila-search-expanded-width", "320px");
            positionPanel();
            return;
          }

          var searchRect = searchWrap.getBoundingClientRect();
          // Expand left up to the "a" in Deals so the bar doesn't feel too long.
          var dealsAnchorLeft = getDealsAnchorLeft(dealsLink);
          var expandedWidth = Math.ceil(searchRect.right - dealsAnchorLeft);

          searchWrap.style.setProperty(
            "--paila-search-expanded-width",
            expandedWidth + "px"
          );

          positionPanel();
        }

        function getExpandedWidthPx() {
          try {
            var raw = getComputedStyle(searchWrap).getPropertyValue(
              "--paila-search-expanded-width"
            );
            var value = parseFloat(raw);
            return isFinite(value) ? value : 320;
          } catch (error) {
            return 320;
          }
        }

        function positionPanel() {
          if (!panel || !panelRoot) return;

          var rootRect = panelRoot.getBoundingClientRect();
          var searchRect = searchWrap.getBoundingClientRect();
          var expandedWidth = getExpandedWidthPx();
          var left = Math.round(searchRect.right - expandedWidth - rootRect.left);

          panel.style.left = left + "px";
          panel.style.width = Math.round(expandedWidth) + "px";
        }

        function openPanel() {
          if (!panel) return;
          panel.classList.add("is-open");
          panel.setAttribute("aria-hidden", "false");
        }

        function closePanel() {
          if (!panel) return;
          panel.classList.remove("is-open");
          panel.setAttribute("aria-hidden", "true");
        }

        function renderCategories() {
          if (!panelInner) return;

          var dropdown = document.querySelector(
            ".navbar-logo-left .navmenu-dropdown"
          );
          var title = dropdown ? dropdown.querySelector(".mega-menu-title") : null;
          var list = dropdown
            ? dropdown.querySelector(".navmenu-dropdown-section-list")
            : null;

          panelInner.innerHTML =
            '<div class="paila-search-categories">' +
            (title ? title.outerHTML : "") +
            (list ? list.outerHTML : "") +
            "</div>";

          openPanel();
        }

        function renderResults(query) {
          if (!panelInner) return;

          var rawQuery = String(query || "");
          var normalized = normalizeText(rawQuery);

          if (!rawQuery.trim()) {
            renderCategories();
            return;
          }

          if (!products) {
            products = collectProducts();
          }

          var matches = products
            .filter(function (product) {
              return normalizeText(product.title).indexOf(normalized) !== -1;
            })
            .slice(0, 6);

          if (!matches.length) {
            panelInner.innerHTML =
              '<div class="paila-search-results">' +
              '<div class="paila-search-empty">No products found.</div>' +
              "</div>";
            openPanel();
            return;
          }

          panelInner.innerHTML =
            '<div class="paila-search-results">' +
            matches
              .map(function (product) {
                var title = escapeHtml(product.title);
                var price = escapeHtml(product.price);
                var img = escapeHtml(product.img);
                var rating = escapeHtml(product.rating);
                var url = escapeHtml(product.url || "");

                return (
                  '<button type="button" class="paila-search-result" role="option" data-title="' +
                  title +
                  '"' +
                  (url ? ' data-url="' + url + '"' : "") +
                  ">" +
                  '<span class="paila-search-left">' +
                  '<span class="paila-search-thumb">' +
                  (img ? '<img src="' + img + '" alt=\"\" />' : "") +
                  "</span>" +
                  '<span class="paila-search-title">' +
                  title +
                  "</span>" +
                  "</span>" +
                  '<span class="paila-search-mid">' +
                  '<span class="paila-search-stars" aria-hidden="true">' +
                  buildStarsHtml(product.stars) +
                  "</span>" +
                  (rating
                    ? '<span class="paila-search-rating-count">' +
                      rating +
                      "</span>"
                    : "") +
                  "</span>" +
                  '<span class="paila-search-price">' +
                  price +
                  "</span>" +
                  "</button>"
                );
              })
              .join("") +
            "</div>";

          openPanel();
        }

        function openPanelForQuery(query) {
          if (!desktopQuery.matches) return;
          expandSearch();
          positionPanel();
          renderResults(query);
        }

        function expandSearch() {
          if (!desktopQuery.matches) {
            return;
          }

          updateExpandedWidth();
          searchWrap.classList.add("search-expanded");
          setNavLinksHidden(true);
        }

        function collapseSearch() {
          searchWrap.classList.remove("search-expanded");
          setNavLinksHidden(false);
          closePanel();
        }

        var searchForm = searchWrap.querySelector("form");
        if (searchForm) {
          searchForm.addEventListener("submit", function (event) {
            event.preventDefault();
            openPanelForQuery(searchInput ? searchInput.value : "");
          });
        }

        searchWrap.addEventListener("focusin", function () {
          openPanelForQuery(searchInput ? searchInput.value : "");
        });

        searchWrap.addEventListener("mousedown", function () {
          openPanelForQuery(searchInput ? searchInput.value : "");
        });

        searchWrap.addEventListener("click", function () {
          openPanelForQuery(searchInput ? searchInput.value : "");
        });

        searchWrap.addEventListener("focusout", function () {
          window.setTimeout(function () {
            var active = document.activeElement;
            if (
              !searchWrap.contains(active) &&
              (!panel || !panel.contains(active))
            ) {
              collapseSearch();
            }
          }, 0);
        });

        if (panel) {
          panel.addEventListener("focusout", function () {
            window.setTimeout(function () {
              var active = document.activeElement;
              if (
                !searchWrap.contains(active) &&
                (!panel || !panel.contains(active))
              ) {
                collapseSearch();
              }
            }, 0);
          });
        }

        document.addEventListener("click", function (event) {
          if (
            !searchWrap.contains(event.target) &&
            (!panel || !panel.contains(event.target))
          ) {
            collapseSearch();
          }
        });

        window.addEventListener("resize", function () {
          updateExpandedWidth();
          if (!desktopQuery.matches) {
            collapseSearch();
          }
        });

        if (searchInput) {
          searchInput.addEventListener("input", function () {
            if (!desktopQuery.matches) return;

            openPanelForQuery(searchInput.value);
          });

          searchInput.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
              closePanel();
              collapseSearch();
              searchInput.blur();
            }
          });
        }

        if (panelInner && searchInput) {
          panelInner.addEventListener("click", function (event) {
            var target = event.target;
            var button =
              target && target.closest ? target.closest(".paila-search-result") : null;
            var categoryLink =
              target && target.closest
                ? target.closest(".navmenu-dropdown-section-link")
                : null;

            if (button) {
              event.stopPropagation();
              var title = button.getAttribute("data-title") || "";
              var url = button.getAttribute("data-url") || "";
              if (url) {
                window.location.href = url;
                return;
              }
              if (title) {
                searchInput.value = title;
                renderResults(title);
                searchInput.focus();
              }
              return;
            }

            if (categoryLink) {
              event.preventDefault();
              event.stopPropagation();
              var heading = categoryLink.querySelector(
                ".navmenu-dropdown-section-link-heading"
              );
              var value = heading
                ? heading.textContent.trim()
                : categoryLink.textContent.trim();

              if (value) {
                searchInput.value = value;
                renderResults(value);
                searchInput.focus();
              }
            }
          });
        }

        updateExpandedWidth();
        setNavLinksHidden(false);
        closePanel();
      })();
    </script>

    <script>
/* ---------------------------------------------------------------------- */
/* 3b. Full-screen image viewer with pinch / double-tap zoom and pan       */
/*     (touch-first; also wheel / keyboard on desktop)                     */
/* ---------------------------------------------------------------------- */
(function () {
  var card = document.getElementById("paila-image-card");
  var mainImg = document.getElementById("paila-main-img");
  if (!card || !mainImg) return;

  var ICON = {
    zoom: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2M11 8.5v5M8.5 11h5"/></svg>',
    close: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>',
    plus: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    minus: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/></svg>',
    prev: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>',
    next: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>'
  };

  var MIN = 1, MAX = 5;
  var box, stage, img, counter, hint, btnClose, btnIn, btnOut, btnPrev, btnNext;
  var list = [], idx = 0, lastFocus = null;
  var s = 1, tx = 0, ty = 0;
  var pts = {}, pinch = null, pan = null, lastTap = { t: 0, x: 0, y: 0 };

  var zbtn = document.createElement("button");
  zbtn.type = "button"; zbtn.className = "paila-zoom-btn"; zbtn.setAttribute("aria-label", "Zoom product image");
  zbtn.innerHTML = ICON.zoom; card.appendChild(zbtn);

  function gallery() {
    var out = [], seen = {};
    function add(src, alt) { if (src && !seen[src]) { seen[src] = 1; out.push({ src: src, alt: alt || "" }); } }
    var cur = mainImg.currentSrc || mainImg.src;
    add(cur, mainImg.alt);
    Array.prototype.forEach.call(document.querySelectorAll(".paila-thumb img"), function (t) { add(t.currentSrc || t.src, t.alt); });
    return { items: out, start: 0 };
  }

  function build() {
    box = document.createElement("div");
    box.className = "paila-lb"; box.setAttribute("role", "dialog"); box.setAttribute("aria-modal", "true"); box.setAttribute("aria-label", "Product image viewer");
    box.innerHTML = '<div class="paila-lb-bar"><button type="button" data-a="close" aria-label="Close image viewer">' + ICON.close + '</button>' +
      '<span class="paila-lb-count" aria-live="polite"></span>' +
      '<span style="display:flex;gap:8px"><button type="button" data-a="out" aria-label="Zoom out">' + ICON.minus + '</button>' +
      '<button type="button" data-a="in" aria-label="Zoom in">' + ICON.plus + '</button></span></div>' +
      '<div class="paila-lb-stage"><img alt="" draggable="false"></div>' +
      '<div class="paila-lb-foot"><button type="button" data-a="prev" aria-label="Previous image">' + ICON.prev + '</button>' +
      '<span class="paila-lb-hint">Pinch or double-tap to zoom</span>' +
      '<button type="button" data-a="next" aria-label="Next image">' + ICON.next + '</button></div>';
    document.body.appendChild(box);
    stage = box.querySelector(".paila-lb-stage"); img = stage.querySelector("img");
    counter = box.querySelector(".paila-lb-count"); hint = box.querySelector(".paila-lb-hint");
    btnClose = box.querySelector('[data-a="close"]'); btnIn = box.querySelector('[data-a="in"]'); btnOut = box.querySelector('[data-a="out"]');
    btnPrev = box.querySelector('[data-a="prev"]'); btnNext = box.querySelector('[data-a="next"]');
    box.addEventListener("click", function (e) {
      var b = e.target.closest("button[data-a]"); if (!b) return;
      var a = b.getAttribute("data-a");
      if (a === "close") close(); else if (a === "in") zoomBy(1.6); else if (a === "out") zoomBy(1 / 1.6);
      else if (a === "prev") step(-1); else if (a === "next") step(1);
    });
    stage.addEventListener("pointerdown", down); stage.addEventListener("pointermove", move);
    stage.addEventListener("pointerup", up); stage.addEventListener("pointercancel", up);
    stage.addEventListener("wheel", function (e) { e.preventDefault(); zoomAt(s * (e.deltaY < 0 ? 1.15 : 1 / 1.15), e.clientX, e.clientY); }, { passive: false });
  }

  function apply() { img.style.transform = "translate(" + tx + "px," + ty + "px) scale(" + s + ")"; btnOut.disabled = s <= MIN + 0.01; btnIn.disabled = s >= MAX - 0.01; }
  function clampPan() {
    var mx = Math.max(0, (img.offsetWidth * s - stage.clientWidth) / 2), my = Math.max(0, (img.offsetHeight * s - stage.clientHeight) / 2);
    tx = Math.min(mx, Math.max(-mx, tx)); ty = Math.min(my, Math.max(-my, ty));
  }
  function zoomAt(ns, cx, cy) {
    ns = Math.min(MAX, Math.max(MIN, ns));
    var r = stage.getBoundingClientRect(), px = cx - r.left - r.width / 2, py = cy - r.top - r.height / 2;
    tx = px - (px - tx) * ns / s; ty = py - (py - ty) * ns / s; s = ns;
    if (s <= MIN + 0.001) { s = MIN; tx = 0; ty = 0; }
    clampPan(); apply();
  }
  function zoomBy(f) { var r = stage.getBoundingClientRect(); zoomAt(s * f, r.left + r.width / 2, r.top + r.height / 2); }
  function show(i) {
    idx = (i + list.length) % list.length; s = 1; tx = 0; ty = 0;
    img.src = list[idx].src; img.alt = list[idx].alt || mainImg.alt || "Product image"; apply();
    counter.textContent = list.length > 1 ? (idx + 1) + " / " + list.length : "";
    btnPrev.style.visibility = btnNext.style.visibility = list.length > 1 ? "visible" : "hidden";
  }
  function step(d) { if (list.length > 1) show(idx + d); }

  function open() {
    if (!box) build();
    var g = gallery(); list = g.items; lastFocus = document.activeElement;
    box.classList.add("is-open"); document.documentElement.style.overflow = "hidden";
    show(0); hint.style.opacity = 1; setTimeout(function () { hint.style.opacity = 0; }, 3500);
    document.addEventListener("keydown", key);
    btnClose.focus();
  }
  function close() {
    document.removeEventListener("keydown", key);
    box.classList.remove("is-open"); document.documentElement.style.overflow = "";
    pts = {}; pinch = null; pan = null; if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  function dist(a, b) { return Math.hypot(a.x - b.x, a.y - b.y); }
  function down(e) {
    stage.setPointerCapture(e.pointerId); pts[e.pointerId] = { x: e.clientX, y: e.clientY };
    var ids = Object.keys(pts);
    if (ids.length === 2) {
      var a = pts[ids[0]], b = pts[ids[1]];
      pinch = { d: dist(a, b), s: s, mx: (a.x + b.x) / 2, my: (a.y + b.y) / 2 }; pan = null;
    } else if (ids.length === 1) {
      pan = { x: e.clientX, y: e.clientY, tx: tx, ty: ty, t: Date.now(), moved: 0 };
    }
  }
  function move(e) {
    if (!pts[e.pointerId]) return;
    pts[e.pointerId] = { x: e.clientX, y: e.clientY };
    var ids = Object.keys(pts);
    if (pinch && ids.length >= 2) {
      var a = pts[ids[0]], b = pts[ids[1]], mx = (a.x + b.x) / 2, my = (a.y + b.y) / 2;
      tx += mx - pinch.mx; ty += my - pinch.my; pinch.mx = mx; pinch.my = my;
      zoomAt(pinch.s * dist(a, b) / pinch.d, mx, my);
    } else if (pan) {
      var dx = e.clientX - pan.x, dy = e.clientY - pan.y; pan.moved = Math.max(pan.moved, Math.hypot(dx, dy));
      if (s > 1) { tx = pan.tx + dx; ty = pan.ty + dy; clampPan(); apply(); }
    }
  }
  function up(e) {
    var had = pts[e.pointerId]; delete pts[e.pointerId];
    var ids = Object.keys(pts);
    if (pinch) { if (ids.length < 2) { pinch = null; if (ids.length === 1) { var p = pts[ids[0]]; pan = { x: p.x, y: p.y, tx: tx, ty: ty, t: Date.now(), moved: 99 }; } } return; }
    if (!pan || !had) return;
    var dx = e.clientX - pan.x, dy = e.clientY - pan.y, quick = Date.now() - pan.t < 350;
    if (pan.moved < 10 && quick) {                       // a tap: double-tap toggles zoom
      var now = Date.now();
      if (now - lastTap.t < 320 && Math.hypot(e.clientX - lastTap.x, e.clientY - lastTap.y) < 30) {
        if (s > 1.05) zoomAt(1, e.clientX, e.clientY); else zoomAt(2.5, e.clientX, e.clientY);
        lastTap.t = 0;
      } else { lastTap = { t: now, x: e.clientX, y: e.clientY }; }
    } else if (s <= 1.01 && Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5) {   // swipe between images
      step(dx < 0 ? 1 : -1);
    }
    pan = null;
  }
  function key(e) {
    if (e.key === "Escape") { e.preventDefault(); close(); }
    else if (e.key === "+" || e.key === "=") zoomBy(1.4);
    else if (e.key === "-") zoomBy(1 / 1.4);
    else if (e.key === "ArrowRight" && s <= 1.01) step(1);
    else if (e.key === "ArrowLeft" && s <= 1.01) step(-1);
    else if (e.key === "Tab") {                          // keep focus inside the dialog
      var f = Array.prototype.filter.call(box.querySelectorAll("button"), function (b) { return !b.disabled && b.style.visibility !== "hidden"; });
      var first = f[0], last = f[f.length - 1];
      if (!box.contains(document.activeElement)) { e.preventDefault(); first.focus(); return; }
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  }

  mainImg.addEventListener("click", open);
  zbtn.addEventListener("click", open);
})();

/* ---------------------------------------------------------------------- */
/* 4. Product information tabs: Specifications | Description | Reviews    */
/* ---------------------------------------------------------------------- */
(function () {
  var tabsCard = document.getElementById("pmx-tabs-card");
  if (!tabsCard) return;

  var tabs = Array.prototype.slice.call(tabsCard.querySelectorAll(".pmx-tab"));
  var panels = Array.prototype.slice.call(tabsCard.querySelectorAll(".pmx-tab-panel"));

  function activate(target) {
    tabs.forEach(function (t) { t.classList.toggle("is-active", t.dataset.tab === target); });
    panels.forEach(function (panel) { panel.hidden = panel.getAttribute("data-panel") !== target; });
  }

  tabs.forEach(function (tab) {
    tab.addEventListener("click", function () { activate(tab.dataset.tab); });
  });

  // Allow other parts of the page (e.g. "121 reviews" link) to jump to a tab.
  document.querySelectorAll("[data-open-tab]").forEach(function (el) {
    el.addEventListener("click", function (e) {
      e.preventDefault();
      activate(el.getAttribute("data-open-tab"));
      var panel = tabsCard.querySelector('.pmx-tab-panel[data-panel="' + el.getAttribute("data-open-tab") + '"]');
      if (panel) panel.scrollIntoView({ behavior: "smooth", block: "start" });
    });
  });
})();

</script>
    <script>
      (function () {
        function removeBadge() {
          document.querySelectorAll(".w-webflow-badge").forEach(function (el) {
            el.remove();
          });
        }

        removeBadge();
        window.addEventListener("load", removeBadge);

        new MutationObserver(removeBadge).observe(document.documentElement, {
          childList: true,
          subtree: true,
        });
      })();
    </script>
    <script>
    (function () {
      "use strict";

      /* ══════════════════════════════════════════════════════════
         1. CATEGORY DROPDOWN
         Provides reliable open/close regardless of whether
         webflow.js fully initialises the dropdown on localhost.
      ══════════════════════════════════════════════════════════ */
      function closeAllDropdowns() {
        document.querySelectorAll(".w-dropdown.w--open").forEach(function (dd) {
          dd.classList.remove("w--open");
          var list   = dd.querySelector(".w-dropdown-list");
          var toggle = dd.querySelector(".w-dropdown-toggle");
          if (list)   list.classList.remove("w--open");
          if (toggle) { toggle.classList.remove("w--open"); toggle.setAttribute("aria-expanded","false"); }
        });
      }

      function initDropdowns() {
        document.querySelectorAll(".w-dropdown").forEach(function (dd) {
          if (dd.dataset.pailaDD) return;
          dd.dataset.pailaDD = "1";

          var toggle = dd.querySelector(".w-dropdown-toggle");
          var list   = dd.querySelector(".w-dropdown-list");
          if (!toggle || !list) return;

          toggle.addEventListener("click", function (e) {
            e.stopPropagation();
            var wasOpen = dd.classList.contains("w--open");
            closeAllDropdowns();
            if (!wasOpen) {
              dd.classList.add("w--open");
              list.classList.add("w--open");
              toggle.classList.add("w--open");
              toggle.setAttribute("aria-expanded","true");
            }
          });
        });

        document.addEventListener("click", function (e) {
          if (!e.target.closest(".w-dropdown")) closeAllDropdowns();
        });

        document.addEventListener("keydown", function (e) {
          if (e.key === "Escape") closeAllDropdowns();
        });
      }

      /* ══════════════════════════════════════════════════════════
         2. HERO ENTRANCE ANIMATION
         Slides banner-stage-bg from 100 vw → 0, then animates
         the hero product images dropping in from above.
         Only fires if webflow IX2 hasn't already run.
      ══════════════════════════════════════════════════════════ */
      function getTransformStr(el) {
        return (el.style.transform || el.style.webkitTransform || "").toLowerCase();
      }

      function animateTo0(el, delay, duration) {
        duration = duration || 600;
        setTimeout(function () {
          el.style.transition =
            "transform " + duration + "ms cubic-bezier(0.23,1,0.32,1)," +
            " opacity " + (duration * 0.75) + "ms ease";
          el.style.webkitTransition =
            "-webkit-transform " + duration + "ms cubic-bezier(0.23,1,0.32,1)," +
            " opacity " + (duration * 0.75) + "ms ease";
          el.style.opacity          = "1";
          el.style.webkitTransform  =
            "translate3d(0,0,0) scale3d(1,1,1) rotateX(0) rotateY(0) rotateZ(0) skew(0,0)";
          el.style.transform        =
            "translate3d(0,0,0) scale3d(1,1,1) rotateX(0) rotateY(0) rotateZ(0) skew(0,0)";
        }, delay);
      }

      function restoreHero() {
        var bg = document.querySelector(".banner-stage-bg");
        if (!bg) return;
        var t = getTransformStr(bg);
        if (t.indexOf("100vw") === -1) return; /* already at rest */

        /* Clip the 100 vw slide-in so it doesn't overflow the page */
        var area = document.querySelector(".banner-area");
        if (area) area.style.overflow = "hidden";

        bg.style.transition        = "transform 500ms cubic-bezier(0.16,1,0.3,1)";
        bg.style.webkitTransition  = "-webkit-transform 500ms cubic-bezier(0.16,1,0.3,1)";
        setTimeout(function () {
          bg.style.webkitTransform = "translate3d(0,0,0) scale3d(1,1,1) rotateX(0) rotateY(0) rotateZ(0) skew(0,0)";
          bg.style.transform       = "translate3d(0,0,0) scale3d(1,1,1) rotateX(0) rotateY(0) rotateZ(0) skew(0,0)";
        }, 30);

        /* Hero product images */
        var imgs = document.querySelectorAll(
          ".banner-product-image-one,.banner-product-image-two," +
          ".banner-product-image-three,.banner-product-image-four"
        );
        Array.prototype.forEach.call(imgs, function (el, i) {
          animateTo0(el, 100 + i * 55, 420);
        });

        /* Hero text */
        var texts = document.querySelectorAll(".banner-title,.banner-paragraph,.banner-button");
        Array.prototype.forEach.call(texts, function (el, i) {
          animateTo0(el, 60 + i * 40, 380);
        });
      }

      /* ══════════════════════════════════════════════════════════
         3. SCROLL REVEAL (non-swiper elements)
         Uses IntersectionObserver to animate elements that still
         carry IX2 initial-state inline transforms when they enter
         the viewport.  Swiper slides are excluded because their
         transforms were cleared before Swiper initialised.
      ══════════════════════════════════════════════════════════ */
      function isInsideSwiper(el) {
        return !!el.closest(".swiper-container");
      }

      function hasInitialTransform(el) {
        var t = getTransformStr(el);
        return (
          t.indexOf("200px")  !== -1 || t.indexOf("150px")  !== -1 ||
          t.indexOf("120px")  !== -1 || t.indexOf("100px")  !== -1 ||
          t.indexOf("50px")   !== -1 || t.indexOf("-100px") !== -1 ||
          t.indexOf("-120px") !== -1 || t.indexOf("-150px") !== -1 ||
          t.indexOf("scale3d(0") !== -1
        );
      }

      function restoreScrollAnimations() {
        if (!window.IntersectionObserver) {
          /* Fallback – reveal everything at once */
          document.querySelectorAll("[style*='translate3d'],[style*='scale3d(0']")
            .forEach(function (el) {
              if (!isInsideSwiper(el) && hasInitialTransform(el)) animateTo0(el, 0, 500);
            });
          return;
        }

        var observer = new IntersectionObserver(function (entries) {
          entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            var el = entry.target;
            if (!hasInitialTransform(el)) { observer.unobserve(el); return; }

            /* Stagger siblings */
            var siblings = el.parentElement
              ? Array.prototype.slice.call(el.parentElement.children)
              : [];
            var idx = Math.max(0, siblings.indexOf(el));
            animateTo0(el, Math.min(idx * 70, 350), 580);
            observer.unobserve(el);
          });
        }, { threshold: 0.06, rootMargin: "0px 0px -20px 0px" });

        /* Observe all non-swiper elements with initial transforms */
        var candidates;
        try {
          candidates = document.querySelectorAll(
            "[style*='translate3d'],[style*='scale3d(0']"
          );
        } catch(e) { return; }

        Array.prototype.forEach.call(candidates, function (el) {
          if (!isInsideSwiper(el) && hasInitialTransform(el)) {
            observer.observe(el);
          }
        });
      }

      /* ══════════════════════════════════════════════════════════
         4. HOVER EFFECTS  (CSS handles most; JS adds dynamic ones)
      ══════════════════════════════════════════════════════════ */
      function restoreHoverEffects() {
        /* Navbar link hover */
        document.querySelectorAll(".nav-link,.w-nav-link").forEach(function (el) {
          el.style.transition = "color 0.2s ease, opacity 0.2s ease";
        });

        /* Wishlist click handling (toggle + persistence + pulse) lives in
           assets/js/paila-shop.js as one delegated listener. */
      }

      /* ══════════════════════════════════════════════════════════
         5. STICKY NAVBAR
         Adds paila-nav-sticky class when page scrolls past navbar
      ══════════════════════════════════════════════════════════ */
      function initStickyNavbar() {
        var nav = document.querySelector(".navbar-logo-left.w-nav");
        if (!nav) return;
        var navH = nav.offsetHeight || 80;

        function onScroll() {
          if (window.scrollY > navH) {
            nav.classList.add("paila-nav-sticky");
          } else {
            nav.classList.remove("paila-nav-sticky");
          }
        }
        window.addEventListener("scroll", onScroll, { passive: true });
        onScroll();
      }

      /* ══════════════════════════════════════════════════════════
         MAIN INIT
      ══════════════════════════════════════════════════════════ */
      function init() {
        initDropdowns();

        var ix2Fired = document.documentElement.classList.contains("w-mod-ix");

        if (!ix2Fired) {
          restoreHero();
          restoreScrollAnimations();
        } else {
          /* IX2 fired but scroll reveals for non-hero elements
             still benefit from the fallback */
          restoreScrollAnimations();
        }

        restoreHoverEffects();
        initStickyNavbar();

        /* Re-run scroll fallback after short delay in case IX2 was
           still mid-run when we checked */
        setTimeout(restoreScrollAnimations, 900);
      }

      if (document.readyState === "complete") {
        setTimeout(init, 60);
      } else {
        window.addEventListener("load", function () { setTimeout(init, 60); });
      }

    })();

    </script>
  
    <!-- ═══════════════════════════════════════════════════════════
         PAILA — Wishlist badges + Logged-in Account dropdown
         Additive script. Does not touch search expansion JS/CSS.
    ══════════════════════════════════════════════════════════════ -->
    <script>
    (function () {
      "use strict";

      function esc(s) {
        var d = document.createElement("div");
        d.textContent = s || "";
        return d.innerHTML;
      }

      function setBadge(el, count) {
        if (!el) return;
        if (count > 0) {
          el.textContent = count > 99 ? "99+" : String(count);
          el.hidden = false;
        } else {
          el.hidden = true;
        }
      }

      function updateCounts() {
        fetch("auth/nav-counts.php", { credentials: "same-origin" })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            setBadge(document.getElementById("paila-wishlist-badge"),   d.wishlistCount);
            setBadge(document.getElementById("paila-wishlist-badge-m"), d.wishlistCount);
            setBadge(document.getElementById("paila-cart-badge"),      d.cartCount);
            setBadge(document.getElementById("paila-cart-badge-m"),    d.cartCount);
          })
          .catch(function () {});
      }

      function iconSvg(name) {
        var icons = {
          orders: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/></svg>',
          wishlist: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.8 1-1a5.5 5.5 0 0 0 0-7.6Z"/></svg>',
          address: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>',
          help: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3ZM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3Z"/></svg>',
          settings: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg>',
          logout: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>'
        };
        return icons[name] || "";
      }

      function buildDropdown(user) {
        var firstName = (user.fullName || "").trim().split(" ")[0] || "Account";
        var avatarSrc = user.profileImage || "assets/icons/user.png";

        var dd = document.createElement("div");
        dd.className = "paila-account-dropdown";
        dd.innerHTML =
          '<div class="paila-dd-header">' +
            '<img class="paila-dd-avatar" src="' + esc(avatarSrc) + '" alt="" />' +
            '<div>' +
              '<div class="paila-dd-name">' + esc(user.fullName || "Account") + '</div>' +
              '<div class="paila-dd-email">' + esc(user.email || "") + '</div>' +
              '<a class="paila-dd-view-profile" href="user/dashboard.php">View Profile</a>' +
            '</div>' +
          '</div>' +
          '<div class="paila-dd-divider"></div>' +
          '<a class="paila-dd-item" href="user/dashboard.php#orders">' + iconSvg("orders")   + '<span>My Orders</span></a>' +
          '<a class="paila-dd-item" href="user/dashboard.php#wishlist">'    + iconSvg("wishlist") + '<span>Wishlist</span></a>' +
          '<a class="paila-dd-item" href="user/dashboard.php#addresses">' + iconSvg("address") + '<span>Saved Addresses</span></a>' +
          '<a class="paila-dd-item" href="user/dashboard.php#complaints">'   + iconSvg("help")     + '<span>Help &amp; Complaints</span></a>' +
          '<div class="paila-dd-divider"></div>' +
          '<a class="paila-dd-item" href="user/dashboard.php#settings">' + iconSvg("settings") + '<span>Account Settings</span></a>' +
          '<div class="paila-dd-divider"></div>' +
          '<a class="paila-dd-item paila-dd-logout" href="auth/logout.php">' + iconSvg("logout") + '<span>Logout</span></a>';
        return dd;
      }

      function renderLoggedIn(user) {
        var area = document.getElementById("paila-account-area");
        if (!area) return;

        area.innerHTML =
          '<button type="button" class="paila-account-trigger" id="paila-account-trigger">' +
            '<img class="paila-account-avatar" src="' + esc(user.profileImage || "assets/icons/user.png") + '" alt="" />' +
            '<span title="' + esc((user.fullName || "").trim()) + '">Hi, ' + esc((user.fullName || "").trim().split(" ")[0] || "there") + '</span>' +
            '<svg class="paila-account-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">' +
              '<path d="M6 9l6 6 6-6"/>' +
            '</svg>' +
          '</button>';

        area.appendChild(buildDropdown(user));

        var trigger = document.getElementById("paila-account-trigger");
        trigger.addEventListener("click", function (e) {
          e.stopPropagation();
          area.classList.toggle("is-open");
        });

        document.addEventListener("click", function (e) {
          if (!area.contains(e.target)) area.classList.remove("is-open");
        });

        document.addEventListener("keydown", function (e) {
          if (e.key === "Escape") area.classList.remove("is-open");
        });

        // Mobile compact avatar also becomes a real avatar image + links to profile
        var mAcc = document.getElementById("paila-account-link-m");
        if (mAcc) {
          mAcc.href = "user/dashboard.php";
          mAcc.innerHTML =
            '<img src="' + esc(user.profileImage || "assets/icons/user.png") +
            '" alt="" style="width:26px;height:26px;border-radius:50%;object-fit:cover;" />';
        }
      }

      function init() {
        fetch("auth/check-session.php", { credentials: "same-origin" })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data.loggedIn) {
              renderLoggedIn(data);
              updateCounts();
            }
            // Logged-out: existing markup (icon + "Account") stays exactly as-is.
          })
          .catch(function () {});
      }

      if (document.readyState === "complete") {
        setTimeout(init, 50);
      } else {
        window.addEventListener("load", function () { setTimeout(init, 50); });
      }
    })();
    </script>
  <script src="assets/js/paila-customer-shell.js?v=20261221"></script>
  </body>
</html>
