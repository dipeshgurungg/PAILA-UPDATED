<?php
/**
 * PAILA — Cart page (converted from cart.html).
 * Server-side auth guard + real cart data. items[] below is bootstrapped
 * from cart_items/product_variants/products/product_images for the
 * logged-in user — no sample data. inc/dec/delete actions in the JS
 * below call user/api-cart-update.php and user/api-cart-remove.php to
 * persist; this query only decides what's shown on load.
 */
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/order.php';

if (!is_logged_in()) {
    header('Location: login/index.php?next=' . urlencode('cart.php'));
    exit;
}

$sessionUser = get_session_user();
$userId      = (int) $sessionUser['user_id'];

$cartRows = db_all(
    'SELECT ci.cart_item_id, ci.variant_id, ci.quantity, p.product_id, p.product_name, p.price, p.discount_percentage,
            ' . paila_stock_sql('pv.variant_id') . ',
            (p.is_active = 1 AND pv.is_active = 1) AS is_available,
            (SELECT size_value FROM product_size_options s WHERE s.size_id = ci.size_id) AS size_value,
            (SELECT pi.image_url FROM product_images pi
             WHERE pi.variant_id = pv.variant_id
             ORDER BY pi.is_primary DESC, pi.display_order ASC LIMIT 1) AS image_url
     FROM cart_items ci
     JOIN carts c              ON c.cart_id = ci.cart_id
     JOIN product_variants pv  ON pv.variant_id = ci.variant_id
     JOIN products p           ON p.product_id = pv.product_id
     WHERE c.user_id = ?
     ORDER BY ci.cart_item_id DESC',
    [$userId]
);

$saved = $_SESSION['cart_unticked'] ?? [];
$unticked = ($saved['user'] ?? 0) === $userId ? $saved['ids'] : [];

$cartItemsForJs = array_map(function ($r) use ($unticked) {
    return [
        'id'       => (int) $r['cart_item_id'],
        'variant_id' => (int) $r['variant_id'],
        'size'     => $r['size_value'],
        'product_id' => (int) $r['product_id'],
        'name'     => $r['product_name'],
        'img'      => $r['image_url'],
        'price'    => paila_sale_price((float) $r['price'], (float) $r['discount_percentage']),
        'qty'      => (int) $r['quantity'],
        'stock'    => $r['is_available'] ? (int) $r['stock_quantity'] : 0,
        'selected' => !in_array((int) $r['cart_item_id'], $unticked, true),
    ];
}, $cartRows);
?>
<!DOCTYPE html>
<html lang="en">
<head><script src="assets/js/paila-csrf.js"></script>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title>PAILA - Your Cart</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;700&display=swap" rel="stylesheet">
<link href="assets/css/webflow.css" rel="stylesheet" type="text/css" />
<link href="assets/css/paila-overrides.css?v=20270117" rel="stylesheet" type="text/css" />
<link href="assets/css/paila-customer-mobile.css?v=20270117" rel="stylesheet" type="text/css" />
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  html, body { max-width: 100%; overflow-x: hidden; }
  body {
    font-family: 'Inter', sans-serif;
    background: #F7F8FA;
    color: #0F172A;
  }
  img { display: block; }
  button { font-family: inherit; cursor: pointer; border: none; background: none; }
  input { font-family: inherit; }

  .wrap { max-width: 1536px; margin: 0 auto; padding: 0 32px; }

  /* Header */
  header {
    background: #fff;
    border-bottom: 1px solid #E2E8F0;
  }
  .header-inner {
    height: 72px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 28px;
    flex-wrap: wrap;
    row-gap: 12px;
  }
  .logo { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
  .logo svg { color: #2563EB; }
  .logo span.name { font-size: 22px; font-weight: 800; letter-spacing: -0.5px; color: #0F172A; }

  nav.main-nav { display: flex; align-items: center; gap: 24px; flex-shrink: 0; }
  nav.main-nav button { display: flex; align-items: center; gap: 5px; font-size: 15px; font-weight: 500; color: #1E293B; white-space: nowrap; }
  .hot-badge {
    background: #EF4444; color: #fff; font-size: 11px; font-weight: 600;
    padding: 2px 8px; border-radius: 999px;
  }

  .search-wrap { flex: 1; max-width: 420px; position: relative; }
  .search-wrap input {
    width: 100%; background: #F3F4F6; border: none; border-radius: 999px;
    padding: 10px 44px 10px 20px; font-size: 14px; outline: none; color: #0F172A;
  }
  .search-wrap input::placeholder { color: #94A3B8; }
  .search-wrap svg { position: absolute; right: 16px; top: 50%; transform: translateY(-50%); color: #64748B; }

  .header-right { display: flex; align-items: center; gap: 24px; flex-shrink: 0; }
  .icon-btn { position: relative; display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 500; color: #1E293B; }
  .badge {
    position: absolute; top: -8px; right: -12px; background: #2563EB; color: #fff;
    font-size: 10px; font-weight: 600; min-width: 18px; height: 18px; border-radius: 999px;
    display: flex; align-items: center; justify-content: center; padding: 0 3px;
  }
  .cart-btn-wrap { display: flex; flex-direction: column; align-items: center; }
  .cart-btn { color: #2563EB; }
  .cart-underline { margin-top: 8px; height: 2px; width: 100%; background: #2563EB; border-radius: 2px; }

  .avatar-btn { display: flex; align-items: center; gap: 8px; }
  .avatar {
    width: 32px; height: 32px; border-radius: 999px; background: #7E22CE; color: #fff;
    display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 600;
  }
  .avatar-btn span.name { font-size: 15px; font-weight: 500; color: #1E293B; }

  @media (max-width: 1300px) {
    .header-inner { height: auto; padding: 14px 0; }
    .search-wrap { order: 3; flex-basis: 100%; max-width: none; }
  }
  @media (max-width: 860px) {
    nav.main-nav { gap: 14px; }
    .header-right { gap: 14px; }
    nav.main-nav button span, .icon-btn span:not(.badge) { display: none; }
    .avatar-btn span.name { display: none; }
  }

  /* Main */
  main {
    padding: 24px 32px 32px;
    --img-size: 76px;
    --row-gap: 16px;
    --row-pad: 18px;
    --checkbox-size: 18px;
    --name-size: 15px;
    --opt-size: 13px;
    --price-size: 16px;
    --title-size: 26px;
    --small-text: 13px;
  }

  .breadcrumb { display: flex; align-items: center; gap: 8px; font-size: var(--small-text); color: #64748B; margin-bottom: 20px; }
  .breadcrumb a { color: #64748B; text-decoration: none; }
  .breadcrumb .current { color: #64748B; }

  .title-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; flex-wrap: wrap; gap: 12px; }
  .title-row h1 { display: flex; align-items: baseline; gap: 8px; }
  .title-row h1 .main-title { font-size: var(--title-size); font-weight: 800; }
  .title-row h1 .count { font-size: var(--small-text); font-weight: 500; color: #2563EB; }
  .title-actions { display: flex; align-items: center; gap: 20px; }
  .continue-btn { display: flex; align-items: center; gap: 8px; font-size: var(--small-text); font-weight: 500; color: #334155; }
  .remove-selected-btn { display: flex; align-items: center; gap: 8px; font-size: var(--small-text); font-weight: 500; color: #EF4444; }
  .title-divider { width: 1px; height: 16px; background: #E2E8F0; }

  .select-all-row { margin-bottom: 16px; }
  .select-all-btn { display: flex; align-items: center; gap: 10px; font-size: var(--small-text); font-weight: 600; color: #1E293B; }

  .grid-layout {
    display: grid;
    grid-template-columns: 1fr 340px;
    gap: 24px;
    align-items: start;
  }
  @media (max-width: 980px) {
    .grid-layout { grid-template-columns: 1fr; }
  }

  /* Cart panel */
  .cart-panel {
    background: #fff; border-radius: 12px; border: 1px solid #E2E8F0; overflow: hidden;
    container-type: inline-size;
    display: grid;
    grid-template-columns: var(--checkbox-size) var(--img-size) max-content 1fr 130px;
    column-gap: var(--row-gap);
    padding: 0 var(--row-pad);
  }
  #cart-rows { display: contents; }

  .cart-row {
    position: relative;
    display: grid;
    grid-template-columns: subgrid;
    grid-column: 1 / -1;
    align-items: center;
    column-gap: var(--row-gap);
    row-gap: 14px;
    padding: var(--row-pad) 0;
    border-bottom: 1px solid #F1F5F9;
  }
  .cart-row:last-of-type { border-bottom: none; }

  .checkbox {
    width: var(--checkbox-size); height: var(--checkbox-size); border-radius: 5px; border: 1px solid #CBD5E1;
    display: flex; align-items: center; justify-content: center; background: #fff;
  }
  .checkbox.checked { background: #2563EB; border-color: #2563EB; }
  .checkbox svg { width: 60%; height: 60%; }

  .product-img {
    width: var(--img-size); height: var(--img-size);
    border-radius: 10px; background: #F1F5F9;
    display: flex; align-items: center; justify-content: center;
    color: #334155; overflow: hidden;
  }
  .product-img svg { width: 56%; height: 56%; }
  .product-img img { width: 100%; height: 100%; object-fit: cover; }

  .product-info { display: flex; flex-direction: column; gap: 10px; max-width: 320px; min-width: 160px; }
  .product-name { font-weight: 600; font-size: var(--name-size); color: #0F172A; }

  .option-row { display: flex; align-items: center; gap: 8px; font-size: var(--opt-size); color: #64748B; }
  .custom-select { position: relative; }
  .cs-trigger {
    display: flex; align-items: center; gap: 6px; border: 1px solid #CBD5E1; border-radius: 6px;
    padding: 4px 8px; color: #1E293B; font-weight: 500; font-size: var(--opt-size); background: #fff;
  }
  @media (hover:hover) {
  .cs-trigger:hover { border-color: #94A3B8; } }
  .cs-trigger.open { border-color: #2563EB; box-shadow: 0 0 0 3px rgba(37,99,235,0.12); }
  .cs-trigger svg.chev { transition: transform 0.15s ease; color: #94A3B8; flex-shrink: 0; }
  .cs-trigger.open svg.chev { transform: rotate(180deg); }
  .swatch { width: 12px; height: 12px; border-radius: 999px; border: 1px solid #CBD5E1; flex-shrink: 0; }

  .cs-menu {
    position: absolute; top: calc(100% + 6px); left: 0; z-index: 30;
    background: #fff; border: 1px solid #E2E8F0; border-radius: 10px;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.12);
    padding: 6px; min-width: 130px; max-height: 220px; overflow-y: auto;
  }
  .cs-option {
    display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 6px;
    font-size: var(--opt-size); font-weight: 500; color: #1E293B; cursor: pointer; white-space: nowrap;
  }
  @media (hover:hover) {
  .cs-option:hover { background: #F1F5F9; } }
  .cs-option.selected { background: #EFF6FF; color: #2563EB; font-weight: 600; }
  .cs-option .swatch { flex-shrink: 0; }
  .cs-option .cs-check { margin-left: auto; color: #2563EB; display: none; }
  .cs-option.selected .cs-check { display: flex; }
  .no-options { font-size: var(--opt-size); color: #2563EB; font-weight: 500; }
  .in-stock { display: flex; align-items: center; gap: 6px; color: #059669; font-size: var(--opt-size); font-weight: 500; }
  .dot { width: 6px; height: 6px; border-radius: 999px; background: #059669; flex-shrink: 0; }

  .row-right { display: flex; flex-direction: column; align-items: flex-end; gap: 12px; grid-column: 5; margin-right: 40px; align-self: start; margin-top: 26px; }
  .row-price { font-size: var(--price-size); font-weight: 700; color: #0F172A; white-space: nowrap; }
  .delete-btn {
    position: absolute; top: var(--row-pad); right: 4px;
    color: #EF4444; display: flex;
  }
  @media (hover:hover) {
  .delete-btn:hover { color: #DC2626; } }
  .delete-btn svg { width: 17px; height: 17px; }

  /* Wide cart panel: price/qty sit beside the product in a fixed-width
     column right after the product info — consistent across every row.
     Narrow cart panel (squeezed next to Order Summary): drop to a
     stacked, centered layout. */
  @container (max-width: 500px) {
    .cart-row { display: flex; flex-wrap: wrap; }
    .product-info { flex: 1 1 100%; max-width: none; }
    .row-right { flex: 1 0 100%; align-items: center; }
  }

  .qty-control {
    display: flex; align-items: center; gap: 10px; border: 1px solid #CBD5E1; border-radius: 8px;
    padding: 7px 10px; width: fit-content;
  }
  .qty-control button { color: #64748B; display: flex; }
  .qty-control button svg { width: 14px; height: 14px; }
  @media (hover:hover) {
  .qty-control button:hover { color: #0F172A; } }
  .qty-value { width: 16px; text-align: center; font-size: var(--opt-size); font-weight: 500; }

  /* Order summary */
  .summary-panel { background: #fff; border-radius: 12px; border: 1px solid #E2E8F0; padding: 26px; }
  .summary-panel h2 { font-size: 20px; font-weight: 800; margin-bottom: 28px; }
  .summary-line { display: flex; justify-content: space-between; font-size: var(--small-text); margin-bottom: 22px; }
  .summary-line .label { color: #64748B; }
  .summary-line .value { font-weight: 600; color: #0F172A; }
  .summary-line .value.discount { color: #059669; }

  .checkout-btn:disabled { background: #94A3B8; box-shadow: none; cursor: not-allowed; }
  .checkout-note { color: #DC2626; font-size: 13px; margin: -20px 0 24px; text-align: center; }
  .cart-row.is-unavailable .product-img, .cart-row.is-unavailable .row-price { opacity: .5; }
  .qty-control button:disabled { opacity: .35; cursor: not-allowed; }

  .total-row {
    border-top: 1px solid #E2E8F0; padding-top: 22px; margin-bottom: 28px;
    display: flex; align-items: center; justify-content: space-between;
  }
  .total-row .total-label { font-size: var(--small-text); font-weight: 700; }
  .total-row .total-value { font-size: 20px; font-weight: 800; }

  .checkout-btn {
    width: 100%; border-radius: 10px; padding: 16px; color: #fff; font-weight: 600; font-size: var(--small-text);
    display: flex; align-items: center; justify-content: center; gap: 8px; margin-bottom: 32px;
    background: #2563EB;
    box-shadow: 0 4px 10px rgba(37, 99, 235, 0.25);
  }

  .we-accept .wa-title { font-size: var(--small-text); font-weight: 600; color: #1E293B; margin-bottom: 16px; }
  .wa-row { display: flex; gap: 14px; }
  .wa-pill {
    border: 1px solid #E2E8F0; border-radius: 8px; padding: 13px 18px;
    display: flex; align-items: center; gap: 8px; font-size: var(--small-text); font-weight: 500; color: #334155;
  }
  .esewa-logo { display: flex; align-items: baseline; gap: 1px; }
  .esewa-logo .e { font-family: 'Poppins', sans-serif; font-size: 18px; font-weight: 700; color: #4CAF50; font-style: italic; }
  .esewa-logo .sewa { font-family: Georgia, serif; font-size: 15px; font-weight: 700; color: #0F172A; }

  /* Footer strip */
  .footer-strip {
    background: #fff; border: 1px solid #E2E8F0; border-radius: 12px; margin-top: 24px;
    padding: 24px 32px; display: grid; grid-template-columns: repeat(4, 1fr); gap: 24px;
  }
  @media (max-width: 700px) { .footer-strip { grid-template-columns: repeat(2, 1fr); } }
  .footer-item { display: flex; align-items: center; gap: 12px; }
  .footer-item svg { color: #2563EB; flex-shrink: 0; }
  .footer-item .fi-title { font-size: 14px; font-weight: 600; color: #0F172A; }
  .footer-item .fi-sub { font-size: 12px; color: #64748B; }
  /* ── Phone layout for the cart ── */
  @media (max-width: 600px) {
    main { padding-left: 14px; padding-right: 14px; }
    /* the desktop column tracks are wider than a phone and clip the rows */
    .cart-panel { display: block; padding: 0 14px; }
    /* checkbox | image | details, then price and quantity on one line underneath */
    .cart-row { display: grid; grid-template-columns: var(--checkbox-size) var(--img-size) minmax(0, 1fr); column-gap: 12px; row-gap: 10px; }
    .product-img { align-self: start; }
    .product-info { min-width: 0; max-width: none; gap: 6px; padding-right: 32px; overflow-wrap: anywhere; }
    .row-right { grid-column: 2 / -1; flex: none; flex-direction: row; flex-wrap: wrap; justify-content: space-between; align-items: center; margin: 0; gap: 8px; }
    .qty-control { padding: 0 4px; gap: 4px; }
    .qty-control button { width: 36px; height: 36px; align-items: center; justify-content: center; }
    .delete-btn { top: 8px; right: -8px; width: 40px; height: 40px; align-items: center; justify-content: center; }
  }
  @media (max-width: 600px) {
    .title-actions { width: 100%; justify-content: space-between; gap: 12px; }
    .title-divider { display: none; }
    .continue-btn, .remove-selected-btn { min-height: 36px; white-space: nowrap; }
    .summary-panel { padding: 20px 16px; }
  }
  @media (max-width: 360px) {
    main { --img-size: 64px; }
    .row-right { grid-column: 1 / -1; }
  }
  /* white header icons: they were dark on the blue header (this page only) */
  @media (max-width: 767px) {
    .navbar-logo-left .paila-mobile-nav-icons img { filter: brightness(0) invert(1) !important; }
  }
</style>
</head>
<body>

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

<main class="wrap">
  <div class="title-row">
    <h1><span class="main-title">Your Cart</span><span class="count" id="item-count-label">(3 items)</span></h1>
    <div class="title-actions">
      <button class="continue-btn" onclick="window.location.href='index.html'">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
        Continue Shopping
      </button>
      <div class="title-divider"></div>
      <button class="remove-selected-btn" id="remove-selected-btn">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>
        Remove Selected
      </button>
    </div>
  </div>

  <div class="select-all-row">
    <button class="select-all-btn" id="select-all-btn">
      <span class="checkbox" id="select-all-checkbox"></span>
      Select All
    </button>
  </div>

  <div class="grid-layout">
    <!-- Cart Panel -->
    <div class="cart-panel">
      <div id="cart-rows"></div>
    </div>

    <!-- Order Summary -->
    <div class="summary-panel">
      <h2>Order Summary</h2>
      <div class="summary-line">
        <span class="label">Subtotal (<span id="summary-count">3</span> items)</span>
        <span class="value" id="summary-subtotal">Rs. 116,970.00</span>
      </div>
      <div class="summary-line">
        <span class="label">Delivery Charge</span>
        <span class="value">Rs. 0.00</span>
      </div>
      <div class="summary-line" style="margin-bottom: 0;">
        <span class="label">Discount</span>
        <span class="value discount">- Rs. 0.00</span>
      </div>

      <div class="total-row">
        <span class="total-label">Total Amount</span>
        <span class="total-value" id="summary-total">Rs. 116,970.00</span>
      </div>

      <button type="button" class="checkout-btn" id="checkout-btn" onclick="window.location.href='checkout.php'">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        Proceed to Checkout
      </button>
      <p class="checkout-note" id="checkout-note" role="status" hidden></p>

      <div class="we-accept">
        <div class="wa-title">We Accept</div>
        <div class="wa-row">
          <div class="wa-pill">
            <span class="esewa-logo"><span class="e">e</span><span class="sewa">Sewa</span></span>
          </div>
          <div class="wa-pill">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 6v0M18 6v0M6 18v0M18 18v0"/></svg>
            Cash on Delivery
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="footer-strip">
    <div class="footer-item">
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
      <div><div class="fi-title">Free Delivery</div><div class="fi-sub">On orders above Rs. 999.00</div></div>
    </div>
    <div class="footer-item">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
      <div><div class="fi-title">Precise Delivery</div><div class="fi-sub">Delivered to your selected location</div></div>
    </div>
    <div class="footer-item">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>
      <div><div class="fi-title">Secure Checkout</div><div class="fi-sub">eSewa &amp; Cash on Delivery</div></div>
    </div>
    <div class="footer-item">
      <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/></svg>
      <div><div class="fi-title">Support</div><div class="fi-sub">We're here to help</div></div>
    </div>
  </div>
</main>

<script>
  // maps color name -> swatch hex, used to render the dot next to a select
  const COLOR_SWATCHES = {
    "Black": "#111111",
    "White": "#FFFFFF",
    "Red": "#DC2626",
    "Blue": "#2563EB",
    "Grey": "#9CA3AF",
    "Navy": "#1E3A8A",
    "Space Gray": "#6B7280",
    "Silver": "#E5E7EB",
    "Sky Blue": "#7DD3FC",
    "Pink": "#F9A8D4",
    "Green": "#16A34A"
  };

  // Simple, self-drawn line icons per product — deliberately not real product
  // photography, so they never mismatch the label and carry no copyright risk.
  const PRODUCT_ICONS = {
    shoe: `<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 44c0-3 2-5 5-6l13-5 11-9c2-2 5-3 8-2l8 3c3 1 5 3 6 6l2 6c1 3-1 6-4 6H10c-3 0-4-2-4-4z"/><path d="M6 44h48"/><path d="M24 34l6 5"/></svg>`,
    headphones: `<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 34v-4a20 20 0 0 1 40 0v4"/><rect x="6" y="34" width="13" height="19" rx="4.5"/><rect x="45" y="34" width="13" height="19" rx="4.5"/></svg>`,
    bed: `<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M7 47V19a3 3 0 0 1 3-3h4a3 3 0 0 1 3 3v8"/><path d="M7 47h50v-9a6 6 0 0 0-6-6H25a6 6 0 0 0-6 6"/><path d="M7 47v7"/><path d="M57 47v7"/><circle cx="15.5" cy="27" r="2.8"/></svg>`
  };

  // Real cart contents for the logged-in user — from cart.php's PHP query
  // above, not sample data. Each item's "id" IS its cart_item_id, so
  // inc/dec/delete below can call the update/remove APIs directly.
  let items = <?= json_encode($cartItemsForJs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
  items.forEach(function (item) {
    item.hasOptions = false;   // seeded products are single-variant (no color/size yet)
    item.colorOptions = null;
    item.color = null;
    item.sizeOptions = null;
  });

  function formatRs(n) {
    return "Rs. " + Number(n).toLocaleString("en-US",{minimumFractionDigits:2,maximumFractionDigits:2});
  }

  let openDropdown = null; // { id, field }
  function isOpen(id, field) {
    return openDropdown && openDropdown.id === id && openDropdown.field === field;
  }

  function checkSvg() {
    return '<svg width="12" height="12" viewBox="0 0 24 24" fill="none"><path d="M20 6L9 17l-5-5" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  }

  // A line can be ordered only when the city has enough stock for its quantity.
  // All sizes of a colour share one stock figure, so their quantities are added up.
  function wanted(item) { return items.reduce((n, i) => n + (i.variant_id === item.variant_id ? i.qty : 0), 0); }
  function isAvailable(item) { return item.stock > 0 && item.stock >= wanted(item); }
  let savingQty = 0; // checkout waits until quantity changes are saved

  function notifyStock(changed) {
    if (!changed.length) return;
    const out = changed.filter(i => i.stock <= 0);
    const one = changed.length === 1;
    PailaToast.show({
      type: "warning",
      title: out.length ? "Out of stock" : "Not enough stock",
      message: !one ? changed.length + " items in your cart are no longer available in the quantity you chose."
        : out.length ? changed[0].name + " is out of stock. Remove it to continue to checkout."
        : "Only " + changed[0].stock + " of " + changed[0].name + " left. Reduce the quantity to continue."
    });
  }

  function refreshStock() {
    fetch("user/api-cart-stock.php", {
      method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json" }, body: "{}",
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) return;
        const newly = [];
        let changed = false;
        items.forEach(function (item) {
          if (!(item.id in res.stock) || res.stock[item.id] === item.stock) return;
          const was = isAvailable(item), before = item.stock;
          item.stock = res.stock[item.id];
          changed = true;
          if (!isAvailable(item) && (was || (before > 0 && item.stock <= 0))) newly.push(item);
        });
        if (changed) render();
        notifyStock(newly);
      })
      .catch(function (err) { console.error("PAILA stock check failed", err); });
  }

  function saveTicks() {
    savingQty++; // checkout also waits for this
    render();
    fetch("user/api-cart-select.php", {
      method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ unticked: items.filter(i => !i.selected).map(i => i.id) }),
    })
      .then(function (r) { return r.json(); })
      .then(function (res) { if (!res.ok) throw new Error(res.error); savingQty--; render(); })
      .catch(function () { // stay disabled: checkout would use the old ticks
        PailaToast.show({ type: "error", title: "Selection not saved", message: "Refresh the page and try again." });
      });
  }

  function render() {
    const rowsEl = document.getElementById("cart-rows");
    const escText = v => String(v ?? '').replace(/[&<>"']/g, ch => '&#' + ch.charCodeAt(0) + ';');
    rowsEl.innerHTML = items.map(item => `
      <div class="cart-row ${isAvailable(item) ? '' : 'is-unavailable'}" data-id="${item.id}">
        <button class="checkbox ${item.selected ? 'checked' : ''}" data-action="toggle-select" data-id="${item.id}">
          ${item.selected ? checkSvg() : ''}
        </button>
        <div class="product-img" aria-label="${escText(item.name)}">${item.img ? `<img src="${escText(item.img)}" alt="">` : (PRODUCT_ICONS[item.icon] || '')}</div>
        <div class="product-info">
          <a class="product-name" href="product.php?id=${Number(item.product_id)}" style="color:inherit;text-decoration:none">${escText(item.name)}</a>
          ${item.hasOptions ? `
            <div class="option-row">
              <span>Color:</span>
              <div class="custom-select">
                <button class="cs-trigger ${isOpen(item.id,'color') ? 'open' : ''}" data-action="toggle-dropdown" data-id="${item.id}" data-field="color">
                  <span class="swatch" style="background:${COLOR_SWATCHES[item.color] || '#CBD5E1'}"></span>
                  ${escText(item.color)}
                  <svg class="chev" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
                ${isOpen(item.id,'color') ? `
                <ul class="cs-menu">
                  ${item.colorOptions.map(c => `
                    <li class="cs-option ${c === item.color ? 'selected' : ''}" data-action="select-option" data-id="${item.id}" data-field="color" data-value="${escText(c)}">
                      <span class="swatch" style="background:${COLOR_SWATCHES[c] || '#CBD5E1'}"></span>
                      ${escText(c)}
                      <span class="cs-check">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                      </span>
                    </li>
                  `).join('')}
                </ul>` : ''}
              </div>
            </div>
            ${item.sizeOptions ? `
            <div class="option-row">
              <span>Size:</span>
              <div class="custom-select">
                <button class="cs-trigger ${isOpen(item.id,'size') ? 'open' : ''}" data-action="toggle-dropdown" data-id="${item.id}" data-field="size">
                  ${escText(item.size)}
                  <svg class="chev" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
                ${isOpen(item.id,'size') ? `
                <ul class="cs-menu" style="min-width:80px;">
                  ${item.sizeOptions.map(s => `
                    <li class="cs-option ${s === item.size ? 'selected' : ''}" data-action="select-option" data-id="${item.id}" data-field="size" data-value="${escText(s)}">
                      ${escText(s)}
                      <span class="cs-check">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                      </span>
                    </li>
                  `).join('')}
                </ul>` : ''}
              </div>
            </div>` : ''}
          ` : item.size ? `<div class="option-row"><span>Size: ${escText(item.size)}</span></div>` : `<span class="no-options">No options available</span>`}
          ${isAvailable(item) ? `<span class="in-stock"><span class="dot"></span>In Stock</span>` : `<span class="no-options" style="color:#dc2626">${item.stock > 0 ? "Only " + item.stock + " in this city" : "Out of Stock"}</span>`}
        </div>

        <button class="delete-btn" data-action="delete" data-id="${item.id}">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>
        </button>

        <div class="row-right">
          <span class="row-price">${formatRs(item.price)}</span>
          <div class="qty-control">
            <button data-action="dec" data-id="${item.id}" aria-label="Decrease quantity" ${item.stock <= 0 ? 'disabled' : ''}>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="5" y1="12" x2="19" y2="12"/></svg>
            </button>
            <span class="qty-value">${item.qty}</span>
            <button data-action="inc" data-id="${item.id}" aria-label="Increase quantity" ${item.qty >= 10 || wanted(item) >= item.stock ? 'disabled' : ''}>
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            </button>
          </div>
        </div>
      </div>
    `).join("");

    document.getElementById("item-count-label").textContent = `(${items.length} items)`;
    ["paila-cart-badge", "paila-cart-badge-m"].forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      el.textContent = items.length;
      el.hidden = items.length === 0;
    });

    const allSelected = items.length > 0 && items.every(i => i.selected);
    const selectAllCb = document.getElementById("select-all-checkbox");
    selectAllCb.className = "checkbox" + (allSelected ? " checked" : "");
    selectAllCb.innerHTML = allSelected ? checkSvg() : "";

    // Only ticked lines are ordered.
    const payable = items.filter(i => i.selected && isAvailable(i));
    const subtotal = payable.reduce((s, i) => s + i.price * i.qty, 0);
    const total = subtotal; // delivery 0, discount 0

    document.getElementById("summary-count").textContent = payable.length;
    document.getElementById("summary-subtotal").textContent = formatRs(subtotal);
    document.getElementById("summary-total").textContent = formatRs(total);

    const blocked = items.filter(i => !isAvailable(i)).length;
    document.getElementById("checkout-btn").disabled = !payable.length || blocked > 0 || savingQty > 0;
    const note = document.getElementById("checkout-note");
    note.hidden = !items.length || (blocked === 0 && payable.length > 0);
    note.textContent = blocked === 0 ? "Tick at least one item to checkout." : blocked === 1 ? "Remove or adjust the unavailable item to continue."
      : "Remove or adjust the " + blocked + " unavailable items to continue.";

    attachRowEvents();
  }

  function persistQty(item) {
    savingQty++;
    render();
    fetch("user/api-cart-update.php", {
      method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ cart_item_id: item.id, quantity: item.qty }),
    })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.ok && res.quantity !== item.qty) { // server clamped it
          var from = item.qty; item.qty = res.quantity; render();
          PailaToast.show({ type: "warning", title: "Cart quantity updated",
            message: "Only " + res.quantity + " " + item.name + " " + (res.quantity === 1 ? "is" : "are") +
                     " left in stock. Your quantity was reduced from " + from + " to " + res.quantity + "." });
        }
        if (!res.ok) refreshStock();
        if (window.PailaShop) window.PailaShop.refreshCounts();
      })
      .catch(function (err) { console.error("PAILA cart update failed", err); })
      .finally(function () { savingQty--; render(); });
  }

  // Undo for a single removed line: re-add the same variant/qty, put it back where it was.
  function restoreCartItem(item, idx, pendingRemove) {
    pendingRemove.then(function () {
      return fetch("user/api-cart-add.php", {
        method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ variant_id: item.variant_id, quantity: item.qty }),
      }).then(function (r) { return r.json(); });
    }).then(function (res) {
      if (!res.ok) {
        PailaToast.show({ type: "error", title: "Unable to restore item", message: res.error || "Something went wrong. Please try again." });
        return;
      }
      item.id = res.cart_item_id;
      item.qty = res.quantity;
      items.splice(Math.min(idx, items.length), 0, item);
      saveTicks(); // the restored line has a new id
      if (window.PailaShop) window.PailaShop.refreshCounts();
      PailaToast.show({ type: "success", title: "Item restored", message: item.name + " has been restored to your cart." });
    }).catch(function () {
      PailaToast.show({ type: "error", title: "Action failed", message: "Something went wrong. Please try again." });
    });
  }

  function attachRowEvents() {
    document.querySelectorAll('[data-action="toggle-select"]').forEach(el => {
      el.onclick = () => {
        const id = Number(el.dataset.id);
        const item = items.find(i => i.id === id);
        item.selected = !item.selected;
        saveTicks();
      };
    });
    document.querySelectorAll('[data-action="inc"]').forEach(el => {
      el.onclick = () => {
        const id = Number(el.dataset.id);
        const item = items.find(i => i.id === id);
        if (item.qty >= 10 || wanted(item) >= item.stock) return;
        item.qty += 1;
        render();
        persistQty(item);
      };
    });
    document.querySelectorAll('[data-action="dec"]').forEach(el => {
      el.onclick = () => {
        const id = Number(el.dataset.id);
        const item = items.find(i => i.id === id);
        // If stock has dropped, one press brings the quantity down to what is left.
        item.qty = Math.max(1, Math.min(item.qty - 1, item.stock));
        render();
        persistQty(item);
      };
    });
    document.querySelectorAll('[data-action="delete"]').forEach(el => {
      el.onclick = () => {
        const id = Number(el.dataset.id);
        const idx = items.findIndex(i => i.id === id);
        const item = items[idx];
        items = items.filter(i => i.id !== id);
        render();
        const pending = fetch("user/api-cart-remove.php", {
          method: "POST", credentials: "same-origin",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ cart_item_id: id }),
        }).then(function () { if (window.PailaShop) window.PailaShop.refreshCounts(); })
          .catch(function (err) { console.error("PAILA cart remove failed", err); });
        PailaToast.show({ type: "info", title: "Item removed from cart",
          message: item.name + " has been removed from your cart.",
          // An out-of-stock item cannot be added back, so it gets no Undo.
          action: item.stock > 0 ? { label: "Undo", onClick: function () { restoreCartItem(item, idx, pending); } } : undefined });
      };
    });
    document.querySelectorAll('[data-action="toggle-dropdown"]').forEach(el => {
      el.onclick = (e) => {
        e.stopPropagation();
        const id = Number(el.dataset.id);
        const field = el.dataset.field;
        openDropdown = isOpen(id, field) ? null : { id, field };
        render();
      };
    });
    document.querySelectorAll('[data-action="select-option"]').forEach(el => {
      el.onclick = (e) => {
        e.stopPropagation();
        const id = Number(el.dataset.id);
        const field = el.dataset.field;
        const value = el.dataset.value;
        const item = items.find(i => i.id === id);
        item[field] = value;
        openDropdown = null;
        render();
      };
    });
  }

  document.addEventListener("click", () => {
    if (openDropdown) {
      openDropdown = null;
      render();
    }
  });

  document.getElementById("select-all-btn").onclick = () => {
    const allSelected = items.length > 0 && items.every(i => i.selected);
    items.forEach(i => i.selected = !allSelected);
    saveTicks();
  };

  document.getElementById("remove-selected-btn").onclick = async () => {
    const selected = items.filter(i => i.selected);
    if (!selected.length) return;
    const all = selected.length === items.length;
    const ok = await PailaToast.confirm({
      title: all ? "Clear your cart?" : "Remove selected items?",
      message: all ? "This will remove all items from your cart."
                   : "This will remove " + selected.length + " selected item" + (selected.length === 1 ? "" : "s") + " from your cart.",
      confirmLabel: all ? "Clear Cart" : "Remove",
    });
    if (!ok) return;
    const removedIds = selected.map(i => i.id);
    items = items.filter(i => !i.selected);
    render();
    removedIds.forEach(function (id) {
      fetch("user/api-cart-remove.php", {
        method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ cart_item_id: id }),
      }).catch(function (err) { console.error("PAILA cart remove failed", err); });
    });
    if (window.PailaShop) window.PailaShop.refreshCounts();
    PailaToast.show({ type: "success", title: all ? "Cart cleared" : "Items removed",
      message: all ? "All items have been removed from your cart."
                   : removedIds.length + " selected item" + (removedIds.length === 1 ? " has" : "s have") + " been removed from your cart." });
  };

  render();

  // Stock can change while the page is open: check every 15 s and on return to the tab.
  setInterval(function () { if (!document.hidden) refreshStock(); }, 15000);
  document.addEventListener("visibilitychange", function () { if (!document.hidden) refreshStock(); });
  window.addEventListener("pageshow", function (e) { if (e.persisted) refreshStock(); });
  // The toast script loads after this one.
  window.addEventListener("load", function () { notifyStock(items.filter(i => !isAvailable(i))); });
</script>

<script src="assets/vendor/jquery.min.js" type="text/javascript"></script>
<script src="assets/vendor/webflow.js" type="text/javascript"></script>
<script src="assets/js/paila-auth-guard.js?v=20261221" type="text/javascript"></script>
<script src="assets/js/paila-toast.js?v=20261231e" type="text/javascript"></script>
<script src="assets/js/paila-shop.js?v=20261221" type="text/javascript"></script>
    <script src="assets/js/paila-location.js?v=20261231e" type="text/javascript"></script>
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
