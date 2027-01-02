<?php
/**
 * PAILA — Checkout page (converted from checkout.html).
 * Server-side auth guard + real data for the logged-in user:
 *   - cart items:  cart_items/carts/product_variants/products/product_images (same query as cart.php)
 *   - addresses:   addresses table (same query as user/dashboard.php)
 *   - user info:   users table, for prefilling name/phone/email
 * Handed to the page's JS as window.PAILA_DATA (nothing is kept in the browser). Placing an
 * order posts to user/api-order-place.php, which writes it.
 */
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/order.php';
require_once __DIR__ . '/config/esewa.php';
paila_release_unpaid();

if (!is_logged_in()) {
    header('Location: login/index.php?next=' . urlencode('checkout.php'));
    exit;
}

$sessionUser = get_session_user();
$userId      = (int) $sessionUser['user_id'];

$cartRows = db_all(
    'SELECT ci.cart_item_id, ci.variant_id, ci.quantity, p.product_name, p.price, p.discount_percentage, pv.color_name,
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
// Unavailable items must be removed or adjusted in the cart first. All sizes of a colour share stock.
$left = [];
foreach ($cartRows as $r) {
    $v = $r['variant_id'];
    $left[$v] = ($left[$v] ?? ($r['is_available'] ? (int) $r['stock_quantity'] : 0)) - (int) $r['quantity'];
    if ($left[$v] < 0) {
        header('Location: cart.php');
        exit;
    }
}

// Only ticked lines are checked out.
$saved = $_SESSION['cart_unticked'] ?? [];
$unticked = ($saved['user'] ?? 0) === $userId ? $saved['ids'] : [];
$cartRows = array_values(array_filter($cartRows, fn($r) => !in_array((int) $r['cart_item_id'], $unticked, true)));
if ($unticked && !$cartRows) {
    header('Location: cart.php');
    exit;
}

$cartForJs = array_map(function ($r) {
    return [
        'id'    => (int) $r['cart_item_id'],
        'title' => $r['product_name'],
        'price' => paila_sale_price((float) $r['price'], (float) $r['discount_percentage']),
        'img'   => $r['image_url'],
        'color' => implode(' · ', array_filter([$r['color_name'], $r['size_value'] ? 'Size ' . $r['size_value'] : null])),
        'qty'   => (int) $r['quantity'],
    ];
}, $cartRows);

$addrRows = db_all(
    'SELECT *
     FROM addresses WHERE user_id = ? ORDER BY is_default DESC, address_id DESC',
    [$userId]
);
$area = (string) db_val('SELECT city_name FROM service_areas WHERE service_area_id=?', [paila_area_id()]);
$pinRule = PAILA_AREA_PINS[$area] ?? [27.7172, 85.3240, 0];
$addressesForJs = array_map(function ($a) use ($area) {
    $pinOk = $a['latitude'] !== null && $a['longitude'] !== null && paila_pin_in_area($area, (float) $a['latitude'], (float) $a['longitude']);
    // The stored street ends with the landmark; strip it so it is not appended twice.
    $landmark = (string) ($a['landmark'] ?? '');
    $street = $landmark !== '' && str_ends_with($a['street_address'], ", $landmark") ? substr($a['street_address'], 0, -strlen(", $landmark")) : $a['street_address'];
    return [
        'id'           => (int) $a['address_id'],
        'label'        => $a['label'],
        'fullName'     => $a['recipient_name'],
        'phone'        => $a['recipient_phone'],
        'street'       => $street,
        'landmark'     => $landmark,
        'note'         => $a['delivery_note'] ?? '',
        'province'     => $a['province'] ?? '',
        'ward'         => empty($a['ward_no']) ? '' : 'Ward No. ' . $a['ward_no'],
        'district'     => $a['district'] ?? $a['city'],
        'municipality' => $a['city'],
        'area'         => paila_address_area((string) $a['city'], (string) ($a['district'] ?? '')),
        'lat'          => $pinOk ? (float) $a['latitude']  : null,
        'lng'          => $pinOk ? (float) $a['longitude'] : null,
        'isDefault'    => (bool) $a['is_default'],
    ];
}, $addrRows);

$userForJs = db_row('SELECT full_name, phone, email FROM users WHERE user_id = ? LIMIT 1', [$userId]) ?: ['full_name' => '', 'phone' => '', 'email' => ''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<title>Checkout | PAILA</title>
<meta content="width=device-width, initial-scale=1" name="viewport" />
<link href="assets/images/logos/paila.png" rel="shortcut icon" type="image/png" />
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@3.6.2/dist/maplibre-gl.css" />
<style>
  :root{
    --blue:#0B47F5;
    --blue-dark:#0834BF;
    --blue-bg:#F0F4FE;
    --blue-bg-hover:#E4EBFD;
    --green:#149C52;
    --green-bg:#F1FAF4;
    --red:#E23744;
    --ink:#161B29;
    --gray-700:#3D4254;
    --gray-500:#6B7280;
    --gray-400:#9AA1B0;
    --gray-200:#E7E9EF;
    --gray-100:#F4F6FA;
    --gray-50:#FBFBFC;
    --field-h:44px;
    --radius:14px;
    --radius-sm:10px;
    --shadow-card:0 1px 2px rgba(18,23,43,.04), 0 1px 12px rgba(18,23,43,.03);
    --shadow-pop:0 12px 28px rgba(18,23,43,.16);
  }
  *{box-sizing:border-box;}
  html{-webkit-text-size-adjust:100%;}
  body{
    margin:0;
    font-family:"Inter","Segoe UI",Helvetica,Arial,sans-serif;
    color:var(--ink);
    background:#fff;
    -webkit-font-smoothing:antialiased;
  }
  a{color:inherit;text-decoration:none;}
  button{font-family:inherit;cursor:pointer;}
  input,select,textarea{font-family:inherit;line-height:normal;}
  .icon{display:inline-flex;flex-shrink:0;}
  .icon svg{display:block;}
  .container{max-width:1360px;margin:0 auto;padding:0 40px;}

  /* ---------- Navbar ---------- */
  .navbar{border-bottom:1px solid var(--gray-200);background:#fff;}
  .navbar-inner{
    display:flex;align-items:center;justify-content:space-between;
    padding:16px 40px;max-width:1360px;margin:0 auto;
  }
  .brand{display:flex;align-items:center;gap:10px;}
  .brand img{width:30px;height:34px;object-fit:contain;display:block;}
  .brand .brand-name{font-weight:900;font-size:24px;color:var(--blue);letter-spacing:-.01em;}
  .brand-fallback{display:flex;align-items:center;gap:8px;}
  .brand-fallback .pin{color:var(--blue);}
  .brand-text-wrap{line-height:1.05;}
  .brand-name{font-size:23px;font-weight:800;color:var(--blue);letter-spacing:.2px;}
  .brand-tag{font-size:10.5px;color:var(--gray-500);font-weight:500;letter-spacing:.15px;}

  /* flex-wrap:nowrap + the horizontal scroll fallback keep the 3 dots/labels and their
     connecting lines on one row at any width, instead of the connectors collapsing to
     0 width (the old behavior below ~340px, where flex-shrink had nothing to shrink
     the dots/labels below, so it ate the connector lines instead and broke the layout). */
  .steps{display:flex;align-items:center;gap:10px;flex-wrap:nowrap;max-width:100%;overflow-x:auto;scrollbar-width:none;-ms-overflow-style:none;}
  .steps::-webkit-scrollbar{display:none;}
  .step{display:flex;align-items:center;gap:8px;flex-shrink:0;}
  .step-dot{
    width:22px;height:22px;border-radius:50%;
    display:flex;align-items:center;justify-content:center;
    font-size:11.5px;font-weight:700;color:#fff;background:var(--gray-400);
    flex-shrink:0;
  }
  .step.is-active .step-dot{background:var(--blue);}
  .step-label{font-size:14px;font-weight:600;color:var(--gray-400);white-space:nowrap;}
  .step.is-active .step-label{color:var(--blue);}
  .step-line{width:46px;height:0;border-top:1.5px dashed var(--gray-200);flex-shrink:0;}

  .secure{display:flex;align-items:center;gap:7px;font-size:13.5px;font-weight:600;color:var(--gray-700);}

  /* ---------- Breadcrumb ---------- */
  .breadcrumb{
    display:flex;align-items:center;gap:8px;
    padding:18px 0 16px;font-size:13.5px;color:var(--gray-500);font-weight:500;
  }
  .breadcrumb .current{color:var(--blue);font-weight:700;}
  .breadcrumb .sep{color:var(--gray-400);font-size:11px;}

  /* ---------- Layout (flexbox, not grid, for maximum compatibility) ---------- */
  main{padding-bottom:56px;}
  /* Bottom margin sits on .layout (outside the sticky column's containing block),
     so the sticky right column stops at the bottom of the last left card, not 20px past it. */
  .layout{display:flex;gap:24px;align-items:flex-start;margin-bottom:20px;}
  .col-left{flex:1 1 0%;min-width:0;}
  .col-left > .card:last-child{margin-bottom:0;}
  .col-right > .card{margin-bottom:12px;}
  .col-right > .card:last-child{margin-bottom:0;}
  .col-right{flex:0 0 392px;width:392px;position:sticky;top:24px;overflow-y:auto;}
  .card{
    background:#fff;border:1px solid var(--gray-200);border-radius:var(--radius);
    padding:22px 24px;box-shadow:var(--shadow-card);margin-bottom:20px;
  }
  .card-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:16px;flex-wrap:wrap;}
  .card-title-row{display:flex;align-items:flex-start;gap:10px;}
  .num-badge{
    width:26px;height:26px;border-radius:50%;background:var(--blue);color:#fff;
    display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0;margin-top:1px;
  }
  .card-title{font-size:17px;font-weight:700;color:var(--ink);line-height:1.3;}
  .card-sub{font-size:13px;color:var(--gray-500);margin-top:3px;line-height:1.45;}

  .btn{
    display:inline-flex;align-items:center;justify-content:center;gap:7px;
    border-radius:9px;font-size:13.5px;font-weight:600;padding:0 16px;height:38px;border:1px solid transparent;
    white-space:nowrap;
  }
  .btn-outline{background:#fff;border-color:var(--gray-200);color:var(--blue);}
  .btn-outline:hover{background:var(--blue-bg);}
  .btn-blue{background:var(--blue);color:#fff;}
  .btn-blue:hover{background:var(--blue-dark);}
  .btn-link{color:var(--blue);font-weight:600;font-size:13.5px;display:inline-flex;align-items:center;gap:6px;}

  /* ---------- Search row (sits above the map) ---------- */
  .search-row{display:flex;gap:10px;margin-bottom:16px;}
  .search-row .combo{flex:1;min-width:0;}
  .search-field{
    flex:1;display:flex;align-items:center;gap:10px;height:var(--field-h);
    border:1px solid var(--gray-200);border-radius:9px;padding:0 14px;color:var(--gray-400);
    background:var(--gray-50);
  }
  .search-field:focus-within{border-color:var(--blue);box-shadow:0 0 0 3px var(--blue-bg);background:#fff;}
  .search-field input{border:none;background:transparent;outline:none;width:100%;height:100%;font-size:14px;color:var(--ink);}
  .search-field input::placeholder{color:var(--gray-400);}
  .search-row .btn-blue{padding:0 22px;height:var(--field-h);flex-shrink:0;}
  .combo-option .combo-option-sub{display:block;font-size:11.5px;color:var(--gray-400);margin-top:1px;}

  /* ---------- Map (MapLibre GL, with a switchable layer stack) ---------- */
  .map-wrap{position:relative;border-radius:var(--radius-sm);overflow:hidden;height:300px;border:1px solid var(--gray-200);background:#eef1f5;transition:height .25s ease;}
  .map-wrap.expanded{height:560px;}
  #map{width:100%;height:100%;background:#eef1f5;}
  .maplibregl-ctrl-attrib{font-size:9px !important;}
  .maplibregl-canvas{cursor:grab;}
  .maplibregl-canvas:active{cursor:grabbing;}
  .maplibregl-ctrl-bottom-right,.maplibregl-ctrl-bottom-left,.maplibregl-ctrl-top-right{display:none;}

  /* Layer switcher */
  .map-layers{position:absolute;top:14px;right:14px;z-index:500;}
  .map-layers-toggle{
    display:flex;align-items:center;gap:6px;border:1px solid var(--gray-200);
    background:rgba(255,255,255,.95);backdrop-filter:blur(4px);color:var(--gray-700);
    font-size:12px;font-weight:600;padding:7px 10px;border-radius:9px;cursor:pointer;
    box-shadow:0 4px 14px rgba(18,23,43,.14);
  }
  .map-layers-toggle:hover{background:#fff;}
  .map-layers-caret{color:var(--gray-400);transition:transform .15s ease;margin-left:1px;}
  .map-layers.open .map-layers-caret{transform:rotate(180deg);}
  .map-layers-panel{
    position:absolute;top:calc(100% + 6px);right:0;z-index:500;min-width:130px;
    background:#fff;border:1px solid var(--gray-200);border-radius:10px;padding:5px;
    box-shadow:var(--shadow-pop);display:flex;flex-direction:column;gap:2px;
  }
  .map-layer-btn{
    border:none;background:transparent;color:var(--gray-700);font-size:12.5px;font-weight:600;
    padding:8px 10px;border-radius:7px;cursor:pointer;white-space:nowrap;text-align:left;
  }
  .map-layer-btn:hover{background:var(--gray-100);}
  .map-layer-btn.active{background:var(--blue-bg);color:var(--blue-dark);}

  /* fixed center pin that sits above the map — the map pans underneath it */
  .map-pin-fixed{
    position:absolute;left:50%;top:50%;transform:translate(-50%,-100%);
    z-index:500;pointer-events:none;
    filter:drop-shadow(0 4px 5px rgba(0,0,0,.28));
  }
  .map-pin-fixed img{display:block;}
  .map-pin-fixed.dropping{animation:pinDrop .28s ease;}
  @keyframes pinDrop{0%{transform:translate(-50%,-140%);}60%{transform:translate(-50%,-92%);}100%{transform:translate(-50%,-100%);}}

  .map-controls{position:absolute;right:14px;bottom:14px;display:flex;flex-direction:column;gap:8px;z-index:500;}
  .map-ctrl-btn{
    width:34px;height:34px;background:#fff;border:1px solid var(--gray-200);border-radius:8px;
    display:flex;align-items:center;justify-content:center;color:var(--gray-700);box-shadow:0 2px 6px rgba(18,23,43,.08);
    padding:0;
  }
  .map-ctrl-btn:hover{background:var(--gray-50);}
  .pin-card{
    position:absolute;top:14px;left:14px;width:200px;background:#fff;border-radius:11px;
    padding:14px 15px;box-shadow:var(--shadow-pop);z-index:500;max-width:calc(100% - 28px);
  }
  .pin-card-top{display:flex;align-items:center;gap:7px;font-size:13px;font-weight:700;color:var(--ink);margin-bottom:9px;}
  .pin-card-top .check{
    width:18px;height:18px;border-radius:50%;background:var(--green);color:#fff;
    display:flex;align-items:center;justify-content:center;flex-shrink:0;
  }
  .pin-card p{margin:0;font-size:12.5px;color:var(--gray-700);line-height:1.55;}
  .pin-card .change-pin{display:inline-block;margin-top:7px;font-size:12.5px;font-weight:700;color:var(--blue);cursor:pointer;}
  .map-hint{
    position:absolute;bottom:12px;left:50%;transform:translateX(-50%);z-index:500;
    background:rgba(22,27,41,.82);color:#fff;font-size:11.5px;font-weight:500;
    padding:6px 12px;border-radius:20px;white-space:nowrap;pointer-events:none;
    border:none;font-family:inherit;transition:background .15s ease;
  }
  .map-hint.confirm-ready{
    background:var(--blue);cursor:pointer;pointer-events:auto;font-weight:700;
    display:flex;align-items:center;gap:6px;
  }
  .map-hint.confirm-ready:hover{background:var(--blue-dark);}
  .map-hint.ok{background:var(--green);font-weight:700;}
  .info-bar.unavailable{background:#FDECEE;color:#9F1D2A;}

  .info-bar{
    display:flex;align-items:flex-start;gap:9px;background:var(--blue-bg);border-radius:9px;
    padding:11px 14px;margin-top:14px;font-size:13px;color:#324066;line-height:1.5;
  }
  .info-bar .icon{color:var(--blue);margin-top:1px;}

  /* ---------- Form ---------- */
  .form-row{display:flex;gap:14px;margin-bottom:18px;}
  #delivery-form .field-input input:focus-visible{outline:none!important;box-shadow:none!important;}
  #delivery-form input::placeholder,#delivery-form textarea::placeholder{color:var(--gray-400);font-size:13.5px;opacity:1;}
  #delivery-form .form-row:last-child{margin-bottom:0;}
  .field{flex:1;min-width:0;}
  .field label{display:block;font-size:12.5px;font-weight:600;color:var(--gray-700);margin-bottom:6px;}
  .field label .req{color:var(--red);}
  .field-input{
    display:flex;align-items:center;gap:9px;border:1px solid var(--gray-200);border-radius:9px;
    padding:0 12px;height:var(--field-h);background:#fff;
  }
  .field-input:focus-within{border-color:var(--blue);box-shadow:0 0 0 3px var(--blue-bg);}
  .field-input .icon{color:var(--gray-400);}
  .field-input input,.field-input select{
    border:none;outline:none;width:100%;height:100%;font-size:13.5px;color:var(--ink);background:transparent;
    -webkit-appearance:none;-moz-appearance:none;appearance:none;
  }
  .field-input select::-ms-expand{display:none;}
  .field-input select{cursor:pointer;}
  .field-input.select-wrap{position:relative;padding-right:30px;}
  .field-input.select-wrap:after{
    content:"";position:absolute;right:13px;top:50%;
    width:7px;height:7px;border-right:1.6px solid var(--gray-400);border-bottom:1.6px solid var(--gray-400);
    transform:translateY(-65%) rotate(45deg);pointer-events:none;
  }

  /* ---------- Searchable combobox (District / City / Ward) ---------- */
  .combo{position:relative;}
  .combo-face{cursor:text;}
  .combo-input{cursor:text;text-overflow:ellipsis;}
  .combo-caret{color:var(--gray-400);transition:transform .15s ease;}
  .combo.open .combo-caret{transform:rotate(180deg);color:var(--blue);}
  .combo.open .combo-face{border-color:var(--blue);box-shadow:0 0 0 3px var(--blue-bg);}
  .combo-panel{
    position:absolute;left:0;right:0;top:calc(100% + 6px);z-index:600;
    background:#fff;border:1px solid var(--gray-200);border-radius:10px;
    box-shadow:var(--shadow-pop);max-height:220px;overflow-y:auto;padding:6px;
    opacity:0;visibility:hidden;transform:translateY(-6px);
    transition:opacity .15s ease, transform .15s ease, visibility .15s;
  }
  .combo.open .combo-panel,.dropdown.open .combo-panel{opacity:1;visibility:visible;transform:translateY(0);}
  .combo-option{
    padding:8px 10px;font-size:13.5px;color:var(--ink);border-radius:7px;cursor:pointer;
  }
  .combo-option:hover,.combo-option.active{background:var(--blue-bg);color:var(--blue-dark);}
  .combo-empty{padding:9px 10px;font-size:13px;color:var(--gray-400);}

  /* ---------- Plain (non-searchable) styled dropdown — Province ---------- */
  .dropdown{position:relative;}
  .dropdown-face{
    width:100%;background:#fff;border:1px solid var(--gray-200);font:inherit;text-align:left;
    display:flex;align-items:center;justify-content:space-between;gap:8px;
  }
  .dropdown-value{font-size:13.5px;color:var(--ink);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
  .dropdown-value.placeholder{color:var(--gray-400);}
  .dropdown.open .dropdown-face{border-color:var(--blue);box-shadow:0 0 0 3px var(--blue-bg);}
  .dropdown.open .combo-caret{transform:rotate(180deg);color:var(--blue);}
  textarea{
    width:100%;border:1px solid var(--gray-200);border-radius:9px;padding:11px 12px;font-size:13.5px;
    color:var(--ink);resize:none;outline:none;height:104px;font-family:inherit;display:block;
  }
  textarea:focus{border-color:var(--blue);box-shadow:0 0 0 3px var(--blue-bg);}
  .char-count{text-align:right;font-size:11.5px;color:var(--gray-400);margin-top:5px;}

  .photo-field{display:block;}
  .photo-row{display:flex;gap:12px;height:104px;}
  .upload-area{flex:1;min-width:0;height:104px;}
  .upload-box{
    width:100%;height:104px;border:1.5px dashed var(--gray-200);border-radius:9px;background:var(--gray-50);
    display:flex;align-items:center;justify-content:center;
    cursor:pointer;text-align:center;padding:8px 14px;
  }
  .upload-box:hover{background:var(--blue-bg);border-color:#C6D6FB;}
  .upload-box-inner{text-align:center;}
  .upload-box-icon{display:inline-block;color:var(--blue);margin-bottom:6px;}
  .upload-box-text{display:inline-block;line-height:1.5;}
  .upload-box strong{font-size:13.5px;color:var(--ink);font-weight:700;}
  .upload-box span{font-size:11.5px;color:var(--gray-400);}
  .upload-hint{font-size:11.5px;color:var(--gray-400);margin-top:8px;}
  .photo-preview{
    position:relative;width:150px;height:104px;min-width:150px;max-width:150px;min-height:104px;max-height:104px;
    border-radius:9px;overflow:hidden;flex-shrink:0;flex-grow:0;
    border:1px solid var(--gray-200);
  }
  .photo-preview img{width:150px;height:104px;max-width:150px;max-height:104px;object-fit:cover;object-position:center;display:block;}
  .photo-preview .remove-x{
    position:absolute;top:5px;right:5px;width:19px;height:19px;border-radius:50%;background:#fff;
    display:flex;align-items:center;justify-content:center;box-shadow:0 1px 4px rgba(0,0,0,.25);color:var(--gray-700);
    border:none;padding:0;
  }
  .paila-hidden{display:none !important;}

  .callout{
    display:flex;align-items:center;gap:9px;background:var(--blue-bg);border-radius:9px;
    padding:12px 14px;margin-top:6px;font-size:13px;color:#324066;
  }
  .callout .icon{color:var(--blue);}

  /* ---------- Saved addresses: row, toggle, modals ---------- */
  .addr-row{
    display:flex;align-items:center;gap:8px;margin:-6px 0 14px;padding:0;border:none;background:none;
    font:inherit;font-size:13.5px;font-weight:600;color:var(--gray-700);cursor:pointer;
  }
  .addr-row .icon,.addr-row .chev{color:var(--gray-400);}
  .addr-change{color:var(--blue);margin-left:10px;}
  .save-toggle{display:flex;align-items:center;gap:8px;margin-left:auto;font-size:13.5px;font-weight:600;color:var(--gray-700);cursor:pointer;}
  .save-toggle input{width:17px;height:17px;accent-color:var(--blue);}

  .pm-overlay{
    position:fixed;inset:0;background:rgba(15,23,42,.55);
    display:flex;align-items:center;justify-content:center;z-index:1000;padding:20px;
  }
  .pm{position:relative;background:#fff;border-radius:14px;padding:22px;width:100%;max-width:400px;box-shadow:0 20px 50px rgba(0,0,0,.28);}
  .pm-x{position:absolute;top:14px;right:14px;border:none;background:none;color:var(--gray-500);cursor:pointer;padding:4px;display:flex;}
  .pm-head{display:flex;align-items:center;gap:10px;font-size:15px;font-weight:700;color:var(--ink);}
  .pm-badge{width:24px;height:24px;border-radius:50%;background:var(--blue);color:#fff;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
  .pm-sub{font-size:12.5px;color:var(--gray-500);margin:8px 0 16px;line-height:1.45;}
  .pm-label{display:block;font-size:12.5px;font-weight:600;color:var(--gray-700);margin-bottom:6px;}
  .pm-input{width:100%;height:40px;border:1px solid var(--gray-200);border-radius:8px;padding:0 12px;font:inherit;font-size:13.5px;color:var(--ink);background:#fff;}
  .pm-actions{display:flex;gap:10px;margin-top:18px;}
  .pm-btn{flex:1;height:40px;border-radius:8px;border:1px solid var(--blue);background:#fff;color:var(--blue);font:inherit;font-size:13.5px;font-weight:700;cursor:pointer;}
  .pm-btn.primary{background:var(--blue);color:#fff;}
  .pm-btn.primary:hover{background:var(--blue-dark);}
  .pm-item{display:flex;align-items:center;gap:10px;padding:11px 0;border-bottom:1px solid var(--gray-100);}
  .pm-item .icon{color:var(--blue);}
  .pm-item-body{flex:1;min-width:0;}
  .pm-item-body b{display:block;font-size:13.5px;color:var(--ink);}
  .pm-item-body small{display:block;font-size:12px;color:var(--gray-500);margin-top:1px;}
  .pm-use{border:none;background:var(--blue-bg);color:var(--blue);font:inherit;font-size:12.5px;font-weight:700;border-radius:6px;padding:6px 14px;cursor:pointer;}
  .pm-use:hover{background:var(--blue-bg-hover);}
  .pm-warn{font-size:12px;color:#b45309;margin:8px 0 0;}
  .pm-empty{font-size:13px;color:var(--gray-500);margin:0;padding:10px 0;}
  .pm-add{display:flex;align-items:center;gap:8px;margin-top:12px;padding:0;border:none;background:none;color:var(--blue);font:inherit;font-size:13.5px;font-weight:700;cursor:pointer;}

  /* ---------- Order summary ---------- */
  .order-item{display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid var(--gray-100);}
  .order-item:last-of-type{border-bottom:none;}
  .item-thumb{
    width:52px;height:52px;border-radius:9px;background:var(--gray-100);flex-shrink:0;
    display:flex;align-items:center;justify-content:center;color:var(--gray-500);overflow:hidden;
  }
  .item-thumb img{width:100%;height:100%;object-fit:cover;}
  .item-info{flex:1;min-width:0;}
  .item-name{font-size:13.5px;font-weight:700;color:var(--ink);}
  .item-variant{font-size:12.5px;color:var(--blue);font-weight:600;margin-top:2px;}
  .item-qty{font-size:12px;color:var(--gray-500);margin-top:2px;}
  .item-price{font-size:13.5px;font-weight:700;color:var(--ink);white-space:nowrap;}

  .order-empty{text-align:center;padding:28px 10px 20px;}
  .order-empty-icon{
    width:48px;height:48px;border-radius:50%;background:var(--gray-100);color:var(--gray-400);
    display:flex;align-items:center;justify-content:center;margin:0 auto 12px;
  }
  .order-empty-title{font-size:14px;font-weight:700;color:var(--ink);}
  .order-empty-sub{font-size:12.5px;color:var(--gray-500);margin-top:4px;}

  .totals{margin-top:10px;padding-top:14px;border-top:1px solid var(--gray-200);}
  .totals-row{display:flex;justify-content:space-between;align-items:center;font-size:13.5px;padding:5px 0;}
  .totals-row.label-blue span:first-child{color:var(--blue);font-weight:600;}
  .totals-row .free{color:var(--green);font-weight:700;}
  .totals-row.final{margin-top:6px;padding-top:12px;border-top:1px solid var(--gray-200);}
  .totals-row.final span:first-child{font-size:15px;font-weight:700;color:var(--ink);}
  .totals-row.final span:last-child{font-size:19px;font-weight:800;color:var(--ink);}

  .delivery-est{
    display:flex;gap:10px;align-items:flex-start;background:var(--green-bg);border-radius:10px;
    padding:12px 14px;margin-top:16px;
  }
  .delivery-est .icon{color:var(--green);margin-top:1px;}
  .delivery-est strong{display:block;font-size:12.5px;color:var(--green);font-weight:700;}
  .delivery-est .when{font-size:13px;color:var(--ink);font-weight:600;margin-top:2px;}
  .delivery-est .where{font-size:12px;color:var(--gray-500);margin-top:1px;}

  /* ---------- Payment ---------- */
  .pay-option{
    display:flex;align-items:center;gap:12px;border:1.5px solid var(--gray-200);border-radius:10px;
    padding:13px 14px;margin-bottom:10px;cursor:pointer;
  }
  .pay-option.selected{border-color:var(--blue);background:var(--blue-bg);}
  .pay-option.disabled{cursor:not-allowed;opacity:.6;}
  .pay-option input[type="radio"]{width:17px;height:17px;accent-color:var(--blue);flex-shrink:0;margin:0;}
  .pay-icon{
    width:30px;height:30px;border-radius:7px;background:#fff;border:1px solid var(--gray-200);
    display:flex;align-items:center;justify-content:center;color:var(--gray-700);flex-shrink:0;
  }
  .pay-icon-esewa{
    background:#60BB46;border-color:#60BB46;color:#fff;font-weight:800;font-size:15px;font-family:Georgia,serif;
  }
  .pay-text{flex:1;min-width:0;}
  .pay-text .t{display:block;font-size:13.5px;font-weight:700;color:var(--ink);}
  .pay-text .s{display:block;font-size:12px;color:var(--gray-500);margin-top:2px;}
  .badge-soon{font-size:11px;font-weight:600;color:var(--gray-500);background:var(--gray-100);padding:4px 9px;border-radius:20px;flex-shrink:0;}

  .place-order-btn{
    width:100%;background:var(--blue);color:#fff;border:none;border-radius:10px;height:50px;
    font-size:14.5px;font-weight:700;display:flex;align-items:center;justify-content:center;gap:8px;margin-top:6px;
  }
  .place-order-btn:hover{background:var(--blue-dark);}
  .place-order-btn:disabled{opacity:.65;cursor:not-allowed;}
  .ssl-row{display:flex;align-items:center;justify-content:center;gap:6px;margin-top:14px;font-size:12.5px;font-weight:700;color:var(--ink);}
  .ssl-row .icon{color:var(--blue);}
  .ssl-sub{text-align:center;font-size:11.5px;color:var(--gray-500);margin-top:3px;}

  /* ---------- Feature strip ---------- */
  .features{
    margin-top:8px;padding:26px 0;border-top:1px solid var(--gray-200);
    display:flex;
  }
  .feature{
    display:flex;align-items:flex-start;gap:14px;flex:1;min-width:0;
    padding:0 24px;border-right:1px solid var(--gray-200);
  }
  .feature:first-child{padding-left:0;}
  .feature:last-child{border-right:none;padding-right:0;}
  .feature-icon{
    width:34px;height:34px;flex-shrink:0;display:flex;align-items:center;justify-content:center;margin-top:1px;
  }
  .feature-icon.blue{color:var(--blue);}
  .feature-icon.green{color:var(--green);}
  .feature-icon.purple{color:#7C3AED;}
  .feature-title{font-size:14px;font-weight:700;color:var(--ink);}
  .feature-sub{font-size:12.5px;color:var(--gray-500);margin-top:2px;line-height:1.4;}

  @media (max-width:980px){
    .layout{flex-direction:column;}
    .col-right{width:100%;flex:1 1 auto;position:static;}
    .form-row{flex-wrap:wrap;}
    .form-row .field{flex:1 1 220px;}
    .features{flex-wrap:wrap;row-gap:20px;}
    .feature{flex:1 1 45%;border-right:none;padding:0;}
    .navbar-inner{flex-wrap:wrap;gap:12px;padding:14px 20px;}
    .container,.navbar-inner{padding-left:20px;padding-right:20px;}
  }
  @media (max-width:560px){
    .form-row{flex-direction:column;}
    .form-row .field{flex:0 0 auto;width:100%;}   /* 220px basis would become a 220px HEIGHT in a column */
    .addr-row{min-height:44px;}
    /* Keep "Save address" on the heading line, at its right edge; the heading wraps instead of the toggle. */
    .card-head:has(.save-toggle){flex-wrap:nowrap;align-items:center;gap:10px;}
    .card-head:has(.save-toggle) .card-title-row{flex:1 1 auto;min-width:0;}
    .card-head .card-title{font-size:16px;line-height:1.25;}
    .card-head{row-gap:12px;}
    .num-badge{width:24px;height:24px;font-size:12.5px;}
    #locate-btn{min-height:42px;height:42px;padding:0 14px;font-size:13px;}
    .save-toggle{font-size:13px;}
    #save-address-check{width:17px;height:17px;}
    .save-toggle{flex:0 0 auto;white-space:nowrap;font-size:13px;gap:6px;margin-left:auto;}
    #zoom-in,#zoom-out,#map-layers-toggle,#map-hint,#locate-btn{min-height:44px;}
    #zoom-in,#zoom-out{min-width:44px;}
    .feature{flex:1 1 100%;}
    .photo-row{flex-direction:column;height:auto;}
    .photo-preview{width:100%;height:120px;}
    .steps{order:3;width:100%;justify-content:center;}
  }
  @media (max-width:430px){
    .steps{gap:5px;}
    .step{gap:4px;}
    .step-dot{width:18px;height:18px;font-size:9.5px;}
    .step-label{font-size:10.5px;}
    .step-line{width:16px;}
  }

  /* ---------- Result toast card (payment / order placed) ---------- */
  .toast-card{
    position:fixed;top:20px;left:50%;transform:translateX(-50%);z-index:1100;
    width:min(440px,calc(100% - 32px));display:flex;gap:12px;align-items:flex-start;
    background:#fff;border:1px solid var(--gray-200);border-radius:14px;padding:14px 16px;
    box-shadow:0 12px 32px rgba(15,23,42,.18);transition:opacity .3s,transform .3s;
  }
  .toast-card.hide{
    opacity:0;transform:translate(-50%,-12px);visibility:hidden;pointer-events:none;
    transition:opacity .3s,transform .3s,visibility 0s .3s;
  }
  .toast-icon{width:32px;height:32px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center;color:#fff;background:var(--green);}
  .toast-card.err .toast-icon{background:var(--red);}
  .toast-card.ok .toast-x,.toast-card.err .toast-tick{display:none;}
  .toast-body{flex:1;min-width:0;}
  .toast-title{font-size:14.5px;font-weight:700;color:var(--ink);}
  .toast-text{font-size:13px;color:var(--gray-500);margin-top:2px;line-height:1.45;}
  .toast-close{border:none;background:none;color:var(--gray-400);cursor:pointer;padding:2px;display:flex;}

  /* ---------- eSewa Payment Successful modal ---------- */
  .es-ok-overlay{
    position:fixed;inset:0;background:rgba(15,23,42,.5);backdrop-filter:blur(3px);
    display:flex;align-items:center;justify-content:center;z-index:1200;padding:20px;
    opacity:1;transition:opacity .28s ease;
  }
  .es-ok-overlay.hide{opacity:0;pointer-events:none;}
  .es-ok-overlay.hide .es-ok-card{transform:translateY(10px);}
  .es-ok-card{
    position:relative;background:#fff;border-radius:20px;width:100%;max-width:460px;
    box-shadow:0 24px 60px rgba(15,23,42,.28);padding:28px 28px 0;overflow:hidden;
    transform:translateY(0);transition:transform .28s ease;
  }
  .es-ok-logo-row{display:flex;justify-content:center;}
  .es-ok-logo{display:flex;align-items:center;gap:3px;font-family:Georgia,'Times New Roman',serif;}
  .es-ok-logo .e{width:26px;height:26px;border-radius:50%;background:#60BB46;color:#fff;font-weight:800;font-size:16px;display:flex;align-items:center;justify-content:center;font-family:Georgia,serif;}
  .es-ok-logo .word{font-size:21px;font-weight:700;color:#1B1B1B;}
  .es-ok-x{
    position:absolute;top:22px;right:22px;border:none;background:none;color:var(--gray-500);
    cursor:pointer;padding:4px;display:flex;border-radius:6px;
  }
  .es-ok-x:hover{background:var(--gray-100);}
  .es-ok-icon-wrap{position:relative;width:104px;height:104px;margin:22px auto 4px;}
  .es-ok-halo{position:absolute;inset:0;border-radius:50%;background:#DDF3E4;z-index:0;}
  .es-ok-circle{position:absolute;left:20px;top:20px;width:64px;height:64px;border-radius:50%;background:var(--green);display:flex;align-items:center;justify-content:center;box-shadow:0 6px 16px rgba(20,156,82,.35);z-index:2;}
  .es-ok-spark{position:absolute;background:var(--green);border-radius:2px;z-index:1;}
  .es-ok-spark.dot{border-radius:50%;background:#8FD99F;}
  .es-ok-title{text-align:center;font-size:21px;font-weight:800;color:var(--ink);margin:14px 0 6px;}
  .es-ok-sub{text-align:center;font-size:13.5px;color:var(--gray-500);line-height:1.5;margin:0 auto;max-width:340px;}
  .es-ok-details{background:#EEF9F1;border-radius:12px;padding:6px 16px;margin:20px 0 0;}
  .es-ok-row{display:flex;align-items:center;gap:10px;padding:10px 0;}
  .es-ok-row + .es-ok-row{border-top:1px solid rgba(20,156,82,.14);}
  .es-ok-row-icon{width:26px;height:26px;border-radius:50%;background:var(--gray-500);color:#fff;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:10.5px;font-weight:700;}
  .es-ok-row-icon.brand{background:#60BB46;}
  .es-ok-row-label{flex:1;font-size:13px;color:var(--gray-500);}
  .es-ok-row-value{font-size:13.5px;font-weight:700;color:var(--ink);text-align:right;word-break:break-word;}
  .es-ok-btn{
    display:flex;align-items:center;justify-content:center;gap:8px;width:100%;
    background:var(--green);color:#fff;border:none;border-radius:999px;height:50px;
    font:inherit;font-size:14.5px;font-weight:700;cursor:pointer;margin:20px 0 0;
  }
  .es-ok-btn:hover{background:#0E7A3F;}
  .es-ok-progress-track{height:5px;background:#DCEFE1;margin-top:22px;border-radius:0 0 20px 20px;overflow:hidden;}
  .es-ok-progress-fill{height:100%;width:100%;background:var(--green);transform-origin:left;}
  .es-ok-progress-fill.run{transition:transform 5s linear;transform:scaleX(0);}
  @media (max-width:480px){
    .es-ok-card{padding:24px 18px 0;border-radius:16px;}
    .es-ok-row-label{font-size:12.5px;}
  }

  /* ---------- eSewa payment modal ---------- */
  .esewa-modal-overlay{
    position:fixed;inset:0;background:rgba(15,23,42,.55);
    display:flex;align-items:center;justify-content:center;z-index:1000;padding:20px;
  }
  .esewa-modal{
    background:#fff;border-radius:16px;padding:34px 40px;text-align:center;
    min-width:260px;box-shadow:0 20px 50px rgba(0,0,0,.28);
  }
  .esewa-modal-icon{
    width:56px;height:56px;border-radius:50%;background:#60BB46;color:#fff;font-weight:800;
    font-size:26px;font-family:Georgia,serif;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;
  }
  .esewa-modal-title{font-size:15px;font-weight:700;color:var(--ink);margin-bottom:6px;}
  .esewa-modal-amount{font-size:23px;font-weight:800;color:var(--ink);margin-bottom:20px;}
  .esewa-modal-spinner{
    width:28px;height:28px;border:3px solid var(--gray-200);border-top-color:#60BB46;
    border-radius:50%;margin:0 auto;animation:esewaSpin .8s linear infinite;
  }
  @keyframes esewaSpin{to{transform:rotate(360deg);}}
  .esewa-modal-check{
    width:52px;height:52px;border-radius:50%;background:#60BB46;
    display:flex;align-items:center;justify-content:center;margin:0 auto;
  }
</style>
<link href="assets/css/paila-customer-mobile.css?v=20270114" rel="stylesheet" type="text/css" />
</head>
<body>

  <header class="navbar">
    <div class="navbar-inner">
      <a href="./index.html" class="brand" aria-label="PAILA home">
        <img src="assets/images/logos/paila-mark.png" alt="" width="30" height="34" />
        <span class="brand-name">PAILA</span>
      </a>
      <template id="brand-fallback">
        <span class="brand-fallback">
          <span class="icon pin" aria-hidden="true">
            <svg width="30" height="30" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C7.6 2 4 5.6 4 10c0 6 8 12 8 12s8-6 8-12c0-4.4-3.6-8-8-8Zm0 11a3 3 0 1 1 0-6 3 3 0 0 1 0 6Z"/></svg>
          </span>
          <span class="brand-text-wrap">
            <span class="brand-name">PAILA</span><br/>
            <span class="brand-tag">Precise Delivery, Every Step.</span>
          </span>
        </span>
      </template>

      <nav class="steps" aria-label="Checkout progress">
        <div class="step is-active"><span class="step-dot">1</span><span class="step-label">Checkout</span></div>
        <span class="step-line"></span>
        <div class="step"><span class="step-dot">2</span><span class="step-label">Review</span></div>
        <span class="step-line"></span>
        <div class="step"><span class="step-dot">3</span><span class="step-label">Order Placed</span></div>
      </nav>

      <div class="secure">
        <span class="icon" aria-hidden="true">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
        </span>
        Secure Checkout
      </div>
    </div>
  </header>

  <main>
    <div class="container">
      <script src="assets/js/paila-from-home.js?v=20270101"></script><a class="paila-back paila-back-trail" href="index.html"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12H4m6-6-6 6 6 6"/></svg>Back to Home</a><div class="breadcrumb paila-trail">
        <a href="./index.html">Home</a>
        <span class="sep" id="crumb-cart-sep">&#8250;</span>
        <a href="./cart.php" id="crumb-cart">Cart</a>
        <span class="sep">&#8250;</span>
        <span class="current">Checkout</span>
      </div>

      <div class="layout">
        <!-- LEFT COLUMN -->
        <div class="col-left">
          <!-- Delivery Location -->
          <section class="card">
            <div class="card-head">
              <div class="card-title-row">
                <span class="num-badge">1</span>
                <div>
                  <div class="card-title">Delivery Address</div>
                </div>
              </div>
              <button class="btn btn-outline" id="locate-btn" type="button">
                <span class="icon" aria-hidden="true">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/></svg>
                </span>
                Use My Current Location
              </button>
            </div>

            <button type="button" class="addr-row" id="addr-open" aria-haspopup="dialog">
              <span class="icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg></span>
              <span id="addr-current">Use a saved address</span>
              <span class="icon chev" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m6 9 6 6 6-6"/></svg></span>
              <span class="addr-change">Change</span>
            </button>

            <div class="search-row">
              <div class="combo" id="combo-location">
                <label class="search-field">
                  <span class="icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                  </span>
                  <input type="text" id="place-search" class="combo-input" placeholder="Search area, street, landmark, building..." autocomplete="off" />
                </label>
                <div class="combo-panel" role="listbox"></div>
              </div>
              <button class="btn btn-blue" type="button" id="search-btn">Search</button>
            </div>

            <div class="map-wrap" id="map-wrap">
              <div id="map"></div>

              <div class="map-layers" id="map-layers">
                <button type="button" class="map-layers-toggle" id="map-layers-toggle" aria-label="Choose map layer">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5"/><path d="m3 17 9 5 9-5"/></svg>
                  <span id="map-layers-current">Baato</span>
                  <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" class="map-layers-caret"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="map-layers-panel paila-hidden" id="map-layers-panel">
                  <button type="button" class="map-layer-btn active" data-layer="baato">Baato</button>
                  <button type="button" class="map-layer-btn" data-layer="satellite">Satellite</button>
                  <button type="button" class="map-layer-btn" data-layer="osm">OSM</button>
                  <button type="button" class="map-layer-btn" data-layer="galli">Galli</button>
                </div>
              </div>

              <span class="map-pin-fixed" id="map-pin" aria-hidden="true">
                <img src="data:image/png;base64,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" alt="" width="34" height="39" />
              </span>

              <div class="pin-card">
                <div class="pin-card-top">
                  <span class="check icon" aria-hidden="true">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3"><path d="M20 6 9 17l-5-5"/></svg>
                  </span>
                  Location Pinned
                </div>
                <p id="pin-line1">Baneshwor, Kathmandu</p>
                <p id="pin-line2">Bagmati Province, Nepal</p>
                <span class="change-pin" id="change-pin">Change Pin</span>
              </div>

              <button type="button" class="map-hint" id="map-hint">Drag the map to move the pin</button>

              <div class="map-controls">
                <button class="map-ctrl-btn" type="button" id="zoom-in" aria-label="Zoom in">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14"/></svg>
                </button>
                <button class="map-ctrl-btn" type="button" id="zoom-out" aria-label="Zoom out">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14"/></svg>
                </button>
                <button class="map-ctrl-btn" type="button" id="expand-map" aria-label="Expand map">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" id="expand-map-icon"><path d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M8 21H5a2 2 0 0 1-2-2v-3M16 21h3a2 2 0 0 0 2-2v-3"/></svg>
                </button>
              </div>
            </div>

            <div class="info-bar" id="service-bar">
              <span class="icon" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M12 16v-5M12 8h.01"/></svg>
              </span>
              <span id="service-msg">Your rider will navigate to this exact pinned location for accurate delivery.</span>
            </div>
          </section>

          <!-- Delivery Information -->
          <section class="card">
            <div class="card-head">
              <div class="card-title-row">
                <span class="num-badge">2</span>
                <div class="card-title">Delivery Information</div>
              </div>
              <label class="save-toggle"><span>Save address</span><input type="checkbox" id="save-address-check" /></label>
            </div>

            <form id="delivery-form">
              <div class="form-row">
                <div class="field">
                  <label>Full Name<span class="req">*</span></label>
                  <div class="field-input">
                    <span class="icon" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 5-6 8-6s6.5 2 8 6"/></svg></span>
                    <input type="text" id="field-fullname" placeholder="Full name" required />
                  </div>
                </div>
                <div class="field">
                  <label>Phone Number<span class="req">*</span></label>
                  <div class="field-input">
                    <span class="icon" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3-8.7A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .3 2 .7 3a2 2 0 0 1-.5 2L8 10a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2-.5c1 .4 2 .6 3 .7a2 2 0 0 1 1.7 2Z"/></svg></span>
                    <input type="tel" id="field-phone" placeholder="98XXXXXXXX" inputmode="numeric" pattern="9[78][0-9]{8}" title="10 digits, starting with 98 or 97" oninput="this.value=this.value.replace(/\D/g,'').replace(/^977(?=9[78]\d{8})/,'').slice(0,10)" required />
                  </div>
                </div>
                <div class="field">
                  <label>Email (Optional)</label>
                  <div class="field-input">
                    <span class="icon" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m2 7 10 6 10-6"/></svg></span>
                    <input type="email" id="field-email" placeholder="you@example.com" />
                  </div>
                </div>
              </div>

              <div class="form-row">
                <div class="field">
                  <label>Province<span class="req">*</span></label>
                  <div class="dropdown" id="dropdown-province">
                    <button type="button" class="field-input dropdown-face">
                      <span class="dropdown-value placeholder">Select province</span>
                      <span class="icon combo-caret" aria-hidden="true"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m6 9 6 6 6-6"/></svg></span>
                    </button>
                    <div class="combo-panel" role="listbox"></div>
                    <input type="hidden" required value="" />
                  </div>
                </div>
                <div class="field">
                  <label>District<span class="req">*</span></label>
                  <div class="combo" id="combo-district">
                    <div class="field-input combo-face">
                      <input type="text" class="combo-input" placeholder="Search district" autocomplete="off" required />
                      <span class="icon combo-caret" aria-hidden="true"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m6 9 6 6 6-6"/></svg></span>
                    </div>
                    <div class="combo-panel" role="listbox"></div>
                  </div>
                </div>
                <div class="field">
                  <label>City / Municipality<span class="req">*</span></label>
                  <div class="combo" id="combo-city">
                    <div class="field-input combo-face">
                      <input type="text" class="combo-input" placeholder="Search city / municipality" autocomplete="off" required />
                      <span class="icon combo-caret" aria-hidden="true"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m6 9 6 6 6-6"/></svg></span>
                    </div>
                    <div class="combo-panel" role="listbox"></div>
                  </div>
                </div>
                <div class="field">
                  <label>Ward No.<span class="req">*</span></label>
                  <div class="combo" id="combo-ward">
                    <div class="field-input combo-face">
                      <input type="text" class="combo-input" placeholder="Search ward" autocomplete="off" required />
                      <span class="icon combo-caret" aria-hidden="true"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m6 9 6 6 6-6"/></svg></span>
                    </div>
                    <div class="combo-panel" role="listbox"></div>
                  </div>
                </div>
              </div>

              <div class="form-row">
                <div class="field">
                  <label>Street Address<span class="req">*</span></label>
                  <div class="field-input">
                    <span class="icon" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10"/></svg></span>
                    <input type="text" id="field-street" placeholder="House no., street" required />
                  </div>
                </div>
                <div class="field">
                  <label>Landmark (Optional)</label>
                  <div class="field-input">
                    <span class="icon" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-6.1 7-11a7 7 0 1 0-14 0c0 4.9 7 11 7 11Z"/><circle cx="12" cy="10" r="2.4"/></svg></span>
                    <input type="text" id="field-landmark" placeholder="Nearby landmark" />
                  </div>
                </div>
              </div>

              <div class="form-row">
                <div class="field">
                  <label>Additional Note (Optional)</label>
                  <textarea id="note" maxlength="250" placeholder="Anything the rider should know..."></textarea>
                  <div class="char-count"><span id="note-count">0</span>/250</div>
                </div>
                <div class="field">
                  <label>Delivery Photo (Optional)</label>
                  <div class="photo-field">
                    <div class="photo-row">
                      <div class="upload-area">
                        <label class="upload-box" for="photo-input">
                          <span class="upload-box-inner">
                            <span class="icon upload-box-icon" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 18a5 5 0 0 1-1-9.9A6 6 0 0 1 17.7 7 4.5 4.5 0 0 1 17 16"/><path d="M12 12v8M9 15l3-3 3 3"/></svg></span>
                            <br/>
                            <span class="upload-box-text"><strong>Upload Photo</strong> <span>JPG, PNG, WEBP up to 5MB</span></span>
                          </span>
                        </label>
                        <input type="file" id="photo-input" accept="image/*" hidden />
                      </div>
                      <div class="photo-preview paila-hidden" id="photo-preview">
                        <img id="photo-preview-img" src="" alt="Delivery location preview" />
                        <button type="button" class="remove-x" id="photo-remove" aria-label="Remove photo">
                          <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M18 6 6 18M6 6l12 12"/></svg>
                        </button>
                      </div>
                    </div>
                    <div class="upload-hint">Add a photo to help the rider find you. Example: House front, main gate, building entrance, landmark</div>
                  </div>
                </div>
              </div>
            </form>

            <div class="callout">
              <span class="icon" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3-8.7A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .3 2 .7 3a2 2 0 0 1-.5 2L8 10a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2-.5c1 .4 2 .6 3 .7a2 2 0 0 1 1.7 2Z"/></svg></span>
              We may call you to confirm your order and location.
            </div>
          </section>
        </div>

        <!-- RIGHT COLUMN -->
        <div class="col-right">
          <section class="card">
            <div class="card-head" style="margin-bottom:6px;">
              <div class="card-title">Order Summary</div>
              <a href="./cart.php" class="btn-link" id="edit-cart-link">
                <span class="icon" aria-hidden="true"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg></span>
                Edit Cart
              </a>
            </div>

            <div id="order-items"><!-- filled from the database cart --></div>

            <div id="order-empty" class="order-empty paila-hidden">
              <div class="order-empty-icon icon" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
              </div>
              <div class="order-empty-title">Your cart is empty</div>
              <div class="order-empty-sub">Add a product from the shop to see it here.</div>
              <a href="./shop.html" class="btn btn-outline" style="margin-top:12px;">Browse Products</a>
            </div>

            <div class="totals" id="order-totals">
              <div class="totals-row label-blue"><span id="subtotal-label">Subtotal (0 items)</span><span id="subtotal-value">Rs. 0.00</span></div>
              <div class="totals-row label-blue"><span>Delivery Fee</span><span class="free">FREE</span></div>
              <div class="totals-row final"><span>Total Amount</span><span id="total-value">Rs. 0.00</span></div>
            </div>

            <div class="delivery-est" id="order-delivery-est">
              <span class="icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/><path d="M3 18V9a2 2 0 0 1 2-2h6l4 4h3a1 1 0 0 1 1 1v6h-2"/><path d="M9 18H5"/></svg></span>
              <div>
                <strong>Estimated Delivery</strong>
                <div class="when">Tomorrow, 2:00 PM – 5:00 PM</div>
                <div class="where" id="delivery-where">(Kathmandu Valley)</div>
              </div>
            </div>
          </section>

          <section class="card" style="margin-bottom:0;">
            <div class="card-title" style="margin-bottom:14px;">Payment Method</div>

            <label class="pay-option selected" id="pay-cod">
              <input type="radio" name="payment" value="cod" checked />
              <span class="pay-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="13" rx="2"/><circle cx="12" cy="12.5" r="3"/></svg></span>
              <span class="pay-text">
                <span class="t">Cash on Delivery (COD)</span>
                <span class="s">Pay when you receive your order.</span>
              </span>
            </label>

            <label class="pay-option" id="pay-esewa">
              <input type="radio" name="payment" value="esewa" />
              <span class="pay-icon pay-icon-esewa" aria-hidden="true">e</span>
              <span class="pay-text">
                <span class="t">eSewa</span>
                <span class="s">Pay securely with your eSewa wallet.</span>
              </span>
            </label>

            <p class="ssl-sub" id="payment-instructions">Pay the exact final amount in cash to the delivery rider.</p>
            <button class="place-order-btn" id="place-order" type="button">
              <span class="icon" aria-hidden="true"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg></span>
              <span id="place-order-label">Place Order (Cash on Delivery)</span>
            </button>

            <div class="ssl-row">
              <span class="icon" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2 4 5v6c0 5 3.4 8.7 8 11 4.6-2.3 8-6 8-11V5Z"/></svg></span>
              SSL Secured Checkout
            </div>
            <div class="ssl-sub">Your payment and information are protected.</div>
          </section>
        </div>
      </div>

      <div class="es-ok-overlay hide" id="esok-overlay" role="dialog" aria-modal="true" aria-labelledby="esok-title">
        <div class="es-ok-card">
          <button type="button" class="es-ok-x" id="esok-close" aria-label="Close"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
          <div class="es-ok-logo-row">
            <span class="es-ok-logo"><span class="e" aria-hidden="true">e</span><span class="word">Sewa</span></span>
          </div>
          <div class="es-ok-icon-wrap" aria-hidden="true">
            <span class="es-ok-spark" style="left:11px;top:11px;width:11px;height:3px;transform:rotate(-45deg);"></span>
            <span class="es-ok-spark" style="left:93px;top:11px;width:11px;height:3px;transform:rotate(45deg);"></span>
            <span class="es-ok-spark dot" style="left:-18px;top:52px;width:6px;height:6px;"></span>
            <span class="es-ok-spark dot" style="left:122px;top:52px;width:6px;height:6px;"></span>
            <span class="es-ok-spark" style="left:11px;top:93px;width:11px;height:3px;transform:rotate(45deg);"></span>
            <span class="es-ok-spark" style="left:93px;top:93px;width:11px;height:3px;transform:rotate(-45deg);"></span>
            <span class="es-ok-halo"></span>
            <span class="es-ok-circle"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
          </div>
          <div class="es-ok-title" id="esok-title">Payment Successful!</div>
          <p class="es-ok-sub">Your payment has been completed successfully via eSewa.</p>
          <div class="es-ok-details">
            <div class="es-ok-row">
              <span class="es-ok-row-icon" aria-hidden="true"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v11a2 2 0 0 1-2 2Z"/><path d="M9 13h6M9 17h6"/></svg></span>
              <span class="es-ok-row-label">Transaction ID</span>
              <span class="es-ok-row-value" id="esok-txn">—</span>
            </div>
            <div class="es-ok-row">
              <span class="es-ok-row-icon" aria-hidden="true">Rs.</span>
              <span class="es-ok-row-label">Amount</span>
              <span class="es-ok-row-value" id="esok-amount">—</span>
            </div>
            <div class="es-ok-row">
              <span class="es-ok-row-icon brand" aria-hidden="true">e</span>
              <span class="es-ok-row-label">Payment Method</span>
              <span class="es-ok-row-value">eSewa Wallet</span>
            </div>
            <div class="es-ok-row">
              <span class="es-ok-row-icon" aria-hidden="true"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>
              <span class="es-ok-row-label">Date &amp; Time</span>
              <span class="es-ok-row-value" id="esok-date">—</span>
            </div>
          </div>
          <button type="button" class="es-ok-btn" id="esok-continue">Continue Shopping <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
          <div class="es-ok-progress-track"><div class="es-ok-progress-fill" id="esok-progress"></div></div>
        </div>
      </div>

      <div class="toast-card hide" id="order-toast" role="status" aria-live="polite">
        <span class="toast-icon" aria-hidden="true">
          <svg class="toast-tick" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
          <svg class="toast-x" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </span>
        <div class="toast-body">
          <div class="toast-title" id="toast-title"></div>
          <div class="toast-text" id="toast-text"></div>
        </div>
        <button type="button" class="toast-close" id="toast-close" aria-label="Dismiss"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
      </div>

      <div class="esewa-modal-overlay paila-hidden" id="esewa-modal">
        <div class="esewa-modal">
          <div class="esewa-modal-icon" aria-hidden="true">e</div>
          <div class="esewa-modal-title" id="esewa-modal-title">Connecting to eSewa…</div>
          <div class="esewa-modal-amount" id="esewa-modal-amount">Rs. 0.00</div>
          <div class="esewa-modal-spinner" id="esewa-modal-spinner"></div>
          <div class="esewa-modal-check paila-hidden" id="esewa-modal-check">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
          </div>
        </div>
      </div>

      <div class="pm-overlay paila-hidden" id="save-modal">
        <div class="pm" role="dialog" aria-modal="true" aria-labelledby="save-modal-title">
          <button type="button" class="pm-x" data-close aria-label="Close"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
          <div class="pm-head"><span class="pm-badge" aria-hidden="true"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg></span><span id="save-modal-title">Save address</span></div>
          <p class="pm-sub">Give this address a name so you can easily use it for future orders.</p>
          <label class="pm-label" for="save-label">Label</label>
          <input type="text" id="save-label" class="pm-input" placeholder="e.g. Home, Office, Mom's House" maxlength="30" autocomplete="off" />
          <p class="pm-warn paila-hidden" id="save-warn" role="alert"></p>
          <div class="pm-actions">
            <button type="button" class="pm-btn" data-close>Cancel</button>
            <button type="button" class="pm-btn primary" id="save-confirm">Save Address</button>
          </div>
        </div>
      </div>

      <div class="pm-overlay paila-hidden" id="use-modal">
        <div class="pm" role="dialog" aria-modal="true" aria-labelledby="use-modal-title">
          <button type="button" class="pm-x" data-close aria-label="Close"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
          <div class="pm-head"><span class="pm-badge" aria-hidden="true"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg></span><span id="use-modal-title">Use Saved Address</span></div>
          <p class="pm-sub">Choose from your saved addresses for this delivery location<span id="use-district"></span>.</p>
          <div id="use-list"></div>
          <button type="button" class="pm-add" id="use-new">+ Add New Address</button>
        </div>
      </div>

      <div class="features">
        <div class="feature">
          <span class="feature-icon blue"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="5.5" cy="18.5" r="2"/><circle cx="17.5" cy="18.5" r="2"/><path d="M3.5 18.5h1"/><path d="M7.5 18.5h6l2-4.3a1.3 1.3 0 0 1 1.2-.7h1.3"/><path d="M13.5 13.5H10l1.3 2"/><path d="M13.8 18.5 12 13.5"/><path d="M14.5 6.5h2.2"/><path d="M15.6 6.5v3"/></svg></span>
          <div>
            <div class="feature-title">Fast &amp; Reliable Delivery</div>
            <div class="feature-sub">On-time delivery you can trust.</div>
          </div>
        </div>
        <div class="feature">
          <span class="feature-icon green"><svg width="30" height="30" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C7.6 2 4 5.6 4 10c0 6 8 12 8 12s8-6 8-12c0-4.4-3.6-8-8-8Zm0 11a3 3 0 1 1 0-6 3 3 0 0 1 0 6Z"/></svg></span>
          <div>
            <div class="feature-title">Exact Pinpoint Navigation</div>
            <div class="feature-sub">We deliver to your exact location.</div>
          </div>
        </div>
        <div class="feature">
          <span class="feature-icon blue"><svg width="30" height="30" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2 4 5v6c0 5 3.4 8.7 8 11 4.6-2.3 8-6 8-11V5Z"/><path d="m9 12.3 2 2 4-4.4" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
          <div>
            <div class="feature-title">Live Order Tracking</div>
            <div class="feature-sub">Track your order in real-time from store to your door.</div>
          </div>
        </div>
        <div class="feature">
          <span class="feature-icon purple"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15v-3a8 8 0 0 1 16 0v3"/><rect x="2" y="14.5" width="5" height="6.5" rx="1.8"/><rect x="17" y="14.5" width="5" height="6.5" rx="1.8"/><path d="M20 21a4 4 0 0 1-4 2h-2"/></svg></span>
          <div>
            <div class="feature-title">24/7 Customer Support</div>
            <div class="feature-sub">We are here to help you anytime you need.</div>
          </div>
        </div>
      </div>
    </div>
  </main>

<script src="assets/js/paila-field-errors.js?v=20261230f"></script>
<script>
  // Real data from the DB for the logged-in user (see checkout.php bootstrap above).
  window.PAILA_DRAFT = <?php echo json_encode((($_SESSION['checkout_draft']['user'] ?? 0) === $userId) ? $_SESSION['checkout_draft']['fields'] : null, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
  window.PAILA_DATA = <?php echo json_encode([
      'cart'      => $cartForJs,
      'addresses' => $addressesForJs,
      'user'      => $userForJs,
      'area'      => ['name' => $area, 'lat' => $pinRule[0], 'lng' => $pinRule[1], 'km' => $pinRule[2]],
  ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;

  // Prefill contact fields for the logged-in user (simple text inputs only —
  // location fields stay blank until "Use a saved address" or the map pin sets them).
  document.addEventListener('DOMContentLoaded', function(){
    var u = window.PAILA_DATA.user;
    var setVal = function(id, v){ var el = document.getElementById(id); if (el && !el.value && v) el.value = v; };
    setVal('field-fullname', u.full_name);
    setVal('field-phone', u.phone);
    setVal('field-email', u.email);
  });
</script>
<script src="https://unpkg.com/maplibre-gl@3.6.2/dist/maplibre-gl.js"></script>
<script>
(function(){
  // ---------- Order Summary ----------
  function fmtRs(n){
    return 'Rs. ' + (Number(n) || 0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  }
  function escapeHtml(s){
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
      return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c];
    });
  }
  function readCart(){ return window.PAILA_DATA.cart; } // straight from the database

  var GENERIC_ITEM_ICON = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 8H4l-1 12h18Z"/><path d="M8 8V6a4 4 0 0 1 8 0v2"/></svg>';
  var currentOrderTotal = 0;

  function renderOrderSummary(){
    var items = readCart();
    var listEl = document.getElementById('order-items');
    var emptyEl = document.getElementById('order-empty');
    var totalsEl = document.getElementById('order-totals');
    var deliveryEl = document.getElementById('order-delivery-est');
    var placeOrderBtn = document.getElementById('place-order');
    var placeOrderLabelEl = document.getElementById('place-order-label');

    if (!items.length){
      listEl.innerHTML = '';
      emptyEl.classList.remove('paila-hidden');
      totalsEl.classList.add('paila-hidden');
      if (deliveryEl) deliveryEl.classList.add('paila-hidden');
      if (placeOrderBtn){
        placeOrderBtn.disabled = true;
        placeOrderBtn.title = 'Add a product to your cart first — there\'s nothing to order yet.';
      }
      if (placeOrderLabelEl) placeOrderLabelEl.textContent = 'Your cart is empty';
      return;
    }

    emptyEl.classList.add('paila-hidden');
    totalsEl.classList.remove('paila-hidden');
    if (deliveryEl) deliveryEl.classList.remove('paila-hidden');
    if (placeOrderBtn){
      placeOrderBtn.disabled = false;
      placeOrderBtn.removeAttribute('title');
    }
    if (typeof updatePlaceOrderLabel === 'function') updatePlaceOrderLabel();

    var subtotal = 0, unitCount = 0;
    listEl.innerHTML = items.map(function(it){
      var price = Number(it.price) || 0;
      var qty = Math.max(1, Number(it.qty) || 1);
      subtotal += price * qty;
      unitCount += qty;
      var thumb = it.img
        ? '<img src="' + escapeHtml(it.img) + '" alt="' + escapeHtml(it.title) + '" />'
        : GENERIC_ITEM_ICON;
      return (
        '<div class="order-item">' +
          '<div class="item-thumb">' + thumb + '</div>' +
          '<div class="item-info">' +
            '<div class="item-name">' + escapeHtml(it.title) + '</div>' +
            (it.color ? '<div class="item-variant">' + escapeHtml(it.color) + '</div>' : '') +
            '<div class="item-qty">Qty: ' + qty + '</div>' +
          '</div>' +
          '<div class="item-price">' + fmtRs(price * qty) + '</div>' +
        '</div>'
      );
    }).join('');

    // Broken product image -> neutral icon. (Done with a listener: an inline onerror can't safely carry the SVG markup.)
    Array.prototype.forEach.call(listEl.querySelectorAll('.item-thumb img'), function(im){
      function fallback(){ if (im.parentNode) im.parentNode.innerHTML = GENERIC_ITEM_ICON; }
      im.addEventListener('error', fallback);
      if (im.complete && im.naturalWidth === 0) fallback();
    });

    var subtotalLabel = document.getElementById('subtotal-label');
    var subtotalValue = document.getElementById('subtotal-value');
    var totalValue = document.getElementById('total-value');
    if (subtotalLabel) subtotalLabel.textContent = 'Subtotal (' + unitCount + (unitCount === 1 ? ' item)' : ' items)');
    if (subtotalValue) subtotalValue.textContent = fmtRs(subtotal);
    if (totalValue) totalValue.textContent = fmtRs(subtotal);
    currentOrderTotal = subtotal;
  }

  renderOrderSummary();

  var DEFAULT_CENTER = [window.PAILA_DATA.area.lng, window.PAILA_DATA.area.lat]; // [lng, lat] of the Deliver-to city
  var map = null;
  var pinCard1 = document.getElementById('pin-line1');
  var pinCard2 = document.getElementById('pin-line2');
  var pinEl = document.getElementById('map-pin');
  var mapHint = document.getElementById('map-hint');

  function dropPinAnim(){
    pinEl.classList.remove('dropping');
    void pinEl.offsetWidth;
    pinEl.classList.add('dropping');
  }

  // Fills Province / District / City / Ward from a reverse-geocode result.
  // Only overwrites a field when we actually have a value for it, and only
  // ever runs after the user explicitly confirms a location (see mapHint click).
  var NEPAL_PROVINCE_NAMES = [
    'Koshi Province','Madhesh Province','Bagmati Province','Gandaki Province',
    'Lumbini Province','Karnali Province','Sudurpashchim Province'
  ];
  function setProvinceField(text){
    if (!text) return;
    var match = NEPAL_PROVINCE_NAMES.find(function(p){
      return p.toLowerCase().indexOf(text.toLowerCase()) !== -1 || text.toLowerCase().indexOf(p.toLowerCase().replace(' province','')) !== -1;
    });
    var root = document.getElementById('dropdown-province');
    if (!root) return;
    var valueEl = root.querySelector('.dropdown-value');
    var hidden = root.querySelector('input[type="hidden"]');
    var finalText = match || text;
    valueEl.textContent = finalText;
    valueEl.classList.remove('placeholder');
    if (hidden) hidden.value = finalText;
  }
  function setComboField(comboId, text){
    if (!text) return;
    var root = document.getElementById(comboId);
    if (!root) return;
    var input = root.querySelector('.combo-input');
    if (input) input.value = text;
    pailaRecheck(root.closest('form'));
  }
  function applyLocationToForm(data){
    if (!data) return null;
    setProvinceField(data.province);
    setComboField('combo-district', data.district);
    setComboField('combo-city', data.municipality);
    if (data.ward){
      var wardNum = String(data.ward).replace(/\D/g, '');
      if (wardNum) setComboField('combo-ward', 'Ward No. ' + parseInt(wardNum, 10));
    }
    return updateServiceStatus(data.district, data.municipality);
  }

  // ---------- Service area (MVP / testing phase: 5 cities only) ----------
  var SERVICE_AREAS = ['Kathmandu', 'Pokhara', 'Butwal', 'Chitwan', 'Biratnagar'];
  var serviceBar = document.getElementById('service-bar');
  var serviceMsg = document.getElementById('service-msg');
  var deliveryWhereEl = document.getElementById('delivery-where');
  var SERVICE_DEFAULT_MSG = serviceMsg.textContent;
  var hintTimer;
  // Matches on district / municipality names, so the whole Kathmandu district counts
  // but Bhairahawa (Rupandehi) doesn't count as Butwal.
  function updateServiceStatus(district, city){
    if (!district && !city){ serviceBar.classList.remove('unavailable'); serviceMsg.textContent = SERVICE_DEFAULT_MSG; return null; } // unknown: don't block
    var text = ((district || '') + ' ' + (city || '')).toLowerCase();
    var matched = SERVICE_AREAS.filter(function(a){ return text.indexOf(a.toLowerCase()) !== -1; });
    var ok = matched.indexOf(AREA.name) !== -1;
    serviceBar.classList.toggle('unavailable', !ok);
    serviceMsg.textContent = ok ? SERVICE_DEFAULT_MSG :
      (city || district) + ' is outside ' + AREA.name + ', your "Deliver to" city. Change "Deliver to" to order to another city.';
    // Order-summary "Estimated Delivery (…)" — name the area actually being delivered to.
    if (deliveryWhereEl) deliveryWhereEl.textContent = '(' + (ok ? AREA.name : city || district) + ')';
    return ok;
  }
  // Checks the district/city currently in the form; if outside the service area, shows the red
  // banner and returns true so the caller can stop (used by Save address and Place Order).
  var pinOutside = false;
  function warnPinOutside(){
    showToast('err', 'Outside ' + AREA.name, 'Move the pin inside ' + AREA.name + ' first, or change "Deliver to".');
  }
  function blockIfOutOfArea(){
    if (pinOutside){ warnPinOutside(); return true; }
    var loc = collectCurrentAddressFromForm();
    if (updateServiceStatus(loc.district, loc.municipality) !== false) return false;
    serviceBar.scrollIntoView({ behavior: 'smooth', block: 'center' });
    return true;
  }
  // The map pill after "Confirm this location": a brief green tick when we deliver there.
  // Out of area (or unknown) it just hides; the red banner under the map carries that message.
  function showHintResult(ok){
    clearTimeout(hintTimer);
    mapHint.classList.remove('confirm-ready', 'ok');
    if (ok !== true){ mapHint.style.opacity = '0'; return; }
    mapHint.classList.add('ok');
    mapHint.textContent = '\u2713 We deliver here';
    mapHint.style.opacity = '1';
    hintTimer = setTimeout(function(){ mapHint.style.opacity = '0'; }, 2500);
  }

  // ---------- Saved addresses ----------
  var selectedSavedAddressId = null;
  var savedAddresses = window.PAILA_DATA.addresses; // from the database
  var AREA = window.PAILA_DATA.area;                // the "Deliver to" city
  function loadSavedAddresses(){ return savedAddresses; }
  function persistSavedAddresses(list){ savedAddresses = list; }
  function pinInArea(lat, lng){
    return !AREA.km || Math.hypot((lat - AREA.lat) * 111, (lng - AREA.lng) * 111 * Math.cos(AREA.lat * Math.PI / 180)) <= AREA.km;
  }
  function applySavedAddress(a){
    var byId = function(id){ return document.getElementById(id); };
    if (byId('field-fullname')) byId('field-fullname').value = a.fullName || '';
    if (byId('field-phone')) byId('field-phone').value = a.phone || '';
    if (byId('field-email')) byId('field-email').value = a.email || '';
    if (byId('field-street')) byId('field-street').value = a.street || '';
    if (byId('field-landmark')) byId('field-landmark').value = a.landmark || '';
    if (byId('note')){
      byId('note').value = a.note || '';
      byId('note').dispatchEvent(new Event('input'));
    }
    setProvinceField(a.province);
    setComboField('combo-district', a.district);
    setComboField('combo-city', a.municipality);
    setComboField('combo-ward', a.ward);
  }
  function collectCurrentAddressFromForm(){
    var byId = function(id){ return document.getElementById(id); };
    var val = function(id){ var el = byId(id); return el ? el.value.trim() : ''; };
    var comboVal = function(comboId){
      var root = byId(comboId);
      var input = root && root.querySelector('.combo-input');
      return input ? input.value.trim() : '';
    };
    var provinceEl = document.querySelector('#dropdown-province .dropdown-value');
    return {
      fullName: val('field-fullname'),
      phone: val('field-phone'),
      email: val('field-email'),
      street: val('field-street'),
      landmark: val('field-landmark'),
      note: val('note'),
      province: provinceEl && !provinceEl.classList.contains('placeholder') ? provinceEl.textContent : '',
      district: comboVal('combo-district'),
      municipality: comboVal('combo-city'),
      ward: comboVal('combo-ward')
    };
  }

  // Keeps the sticky right column (Order Summary + Payment) from ever visually
  // extending past the bottom of the left column (map + delivery form) — a hard
  // guarantee via measured height, not just relying on sticky's default bounding.
  function capRightColumnHeight(){
    var leftCol = document.querySelector('.col-left');
    var rightCol = document.querySelector('.col-right');
    if (!leftCol || !rightCol) return;
    if (window.innerWidth <= 980){ rightCol.style.maxHeight = ''; return; } // columns stack on mobile
    rightCol.style.maxHeight = leftCol.offsetHeight + 'px';
  }
  window.addEventListener('resize', capRightColumnHeight);
  window.addEventListener('load', capRightColumnHeight);

  // ---------- Save address / Use saved address ----------
  var saveAddressCheck = document.getElementById('save-address-check');
  var saveModal = document.getElementById('save-modal');
  var useModal = document.getElementById('use-modal');
  var labelInput = document.getElementById('save-label');
  var deliveryForm = document.getElementById('delivery-form');
  var PIN_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>';

  function openModal(m){ m.classList.remove('paila-hidden'); }
  function closeModal(m){
    m.classList.add('paila-hidden');
    if (m === saveModal) saveAddressCheck.checked = false;
  }
  [saveModal, useModal].forEach(function(m){
    m.addEventListener('click', function(e){
      if (e.target === m || e.target.closest('[data-close]')) closeModal(m);
    });
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape') [saveModal, useModal].forEach(closeModal);
  });

  function updateAddressRow(){
    var a = loadSavedAddresses().find(function(x){ return x.id === selectedSavedAddressId; });
    document.getElementById('addr-current').textContent = a ? [a.label, a.district].filter(Boolean).join(' \u00b7 ') : 'Use a saved address';
  }

  // Checkbox = "Save address": opens the label modal (needs a street first).
  saveAddressCheck.addEventListener('change', function(){
    if (!saveAddressCheck.checked) return;
    if (!pailaValidate(deliveryForm) || blockIfOutOfArea()){ saveAddressCheck.checked = false; return; }
    labelInput.value = '';
    labelInput.dispatchEvent(new Event('input'));   // clear any leftover warning
    openModal(saveModal);
    labelInput.focus();
  });
  // Same label already saved? Say so up front; saving then replaces that entry (nothing is overwritten silently).
  function labelExists(l){
    return loadSavedAddresses().some(function(x){ return (x.label || '').toLowerCase() === l.toLowerCase(); });
  }
  labelInput.addEventListener('input', function(){
    var v = labelInput.value.trim(), dup = v && labelExists(v);
    var warn = document.getElementById('save-warn');
    warn.textContent = dup ? '\u201c' + v + '\u201d already exists. Saving will replace it.' : '';
    warn.classList.toggle('paila-hidden', !dup);
    document.getElementById('save-confirm').textContent = dup ? 'Replace Address' : 'Save Address';
  });
  labelInput.addEventListener('keydown', function(e){
    if (e.key === 'Enter') document.getElementById('save-confirm').click();
  });
  document.getElementById('save-confirm').addEventListener('click', function(){
    var label = labelInput.value.trim();
    if (!label){ labelInput.focus(); return; }
    var addr = collectCurrentAddressFromForm();
    addr.label = label;
    addr.id = 'addr_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7);
    if (lastConfirmedCenter){ addr.lng = lastConfirmedCenter[0]; addr.lat = lastConfirmedCenter[1]; }
    addr.area = AREA.name;
    addr.pin = [pinCard1.textContent, pinCard2.textContent];
    var list = loadSavedAddresses().filter(function(x){ return (x.label || '').toLowerCase() !== label.toLowerCase(); });
    list.push(addr);
    persistSavedAddresses(list);
    selectedSavedAddressId = addr.id;
    updateAddressRow();
    closeModal(saveModal);

    // Persist to the real addresses table (same endpoint the account dashboard uses).
    fetch('user/api-address-save.php', { method: 'POST', credentials: 'same-origin', body: JSON.stringify({
      label: label, recipient_name: addr.fullName, recipient_phone: addr.phone,
      street_address: [addr.street, addr.landmark].filter(Boolean).join(', '),
      city: addr.municipality || addr.district || '',
      province: addr.province, district: addr.district, ward: addr.ward, landmark: addr.landmark, delivery_note: addr.note,
      latitude: addr.lat, longitude: addr.lng
    })}).then(function(r){ return r.json(); }).then(function(res){
      if (res && res.ok){
        var l = loadSavedAddresses();
        var row = l.find(function(x){ return x.id === addr.id; });
        if (row){
          row.id = res.address_id;
          persistSavedAddresses(l);
          if (selectedSavedAddressId === addr.id) selectedSavedAddressId = res.address_id;
        }
      }
    }).catch(function(){});
  });

  // Row under "Delivery Address" = "Use Saved Address": pick one to fill the form + pin.
  // Rough centres of the service cities — used when a saved address has no pin yet
  // (e.g. added from the dashboard), so a Pokhara address never sits on a Kathmandu pin.
  var CITY_CENTERS = { pokhara:[83.9856,28.2096], kathmandu:[85.3240,27.7172], lalitpur:[85.3188,27.6588],
                       bhaktapur:[85.4298,27.6710], butwal:[83.4484,27.7006] };
  function cityCenter(name){
    var t = (name || '').toLowerCase();
    for (var k in CITY_CENTERS){ if (t.indexOf(k) !== -1) return CITY_CENTERS[k]; }
    return null;
  }
  function placePin(lng, lat){
    pinOutside = !pinInArea(lat, lng);
    if (map) map.flyTo({ center: [lng, lat], zoom: 17 });
    lastConfirmedCenter = pinInArea(lat, lng) ? [lng, lat] : null;
    dropPinAnim();
  }
  function useAddress(a){
    selectedSavedAddressId = a.id;
    applySavedAddress(a);
    var cityName = a.municipality || a.district || '';
    if (a.pin){ pinCard1.textContent = a.pin[0]; pinCard2.textContent = a.pin[1]; }
    else {
      pinCard1.textContent = [a.street, cityName].filter(Boolean).join(', ') || 'Saved address';
      pinCard2.textContent = cityName ? cityName + ', Nepal' : 'Nepal';
    }
    if (a.lat != null && a.lng != null){
      placePin(a.lng, a.lat);
    } else {
      var c = cityCenter(cityName);
      if (c) placePin(c[0], c[1]);            // instant: move to the right city…
      var q = [a.street, cityName, 'Nepal'].filter(Boolean).join(', ');
      fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=np&q=' + encodeURIComponent(q))
        .then(function(r){ return r.json(); })
        .then(function(r){ if (r && r[0]) placePin(parseFloat(r[0].lon), parseFloat(r[0].lat)); })   // …then refine to the street
        .catch(function(){});
    }
    updateServiceStatus(a.district, a.municipality);
    updateAddressRow();
    closeModal(useModal);
  }
  document.getElementById('addr-open').addEventListener('click', function(){
    var addrs = loadSavedAddresses();
    var list = document.getElementById('use-list');
    list.innerHTML = addrs.length ? '' : '<p class="pm-empty">No saved addresses yet.</p>';
    addrs.forEach(function(a){
      var row = document.createElement('div');
      row.className = 'pm-item';
      row.innerHTML = '<span class="icon" aria-hidden="true">' + PIN_SVG + '</span>' +
        '<span class="pm-item-body"><b>' + escapeHtml(a.label || 'Saved address') + '</b><small>' + escapeHtml(a.district || '') + '</small></span>' +
        '<button type="button" class="pm-use">Use</button>';
      var use = row.querySelector('.pm-use');
      if (a.area !== AREA.name){
        use.disabled = true; use.textContent = 'Other city'; row.style.opacity = '.5';
        row.querySelector('small').textContent = (a.municipality || a.district || '') + ' · you are delivering to ' + AREA.name;
      } else use.addEventListener('click', function(){ useAddress(a); });
      list.appendChild(row);
    });
    var d = collectCurrentAddressFromForm().district;
    document.getElementById('use-district').textContent = d ? ' (' + d + ')' : '';
    openModal(useModal);
  });
  document.getElementById('use-new').addEventListener('click', function(){
    pinOutside = false;
    deliveryForm.reset();                                              // blank slate: every field
    document.getElementById('note').dispatchEvent(new Event('input')); // refresh 0/250 counter
    var pv = document.querySelector('#dropdown-province .dropdown-value');
    pv.textContent = 'Select province'; pv.classList.add('placeholder');
    document.querySelector('#dropdown-province input[type="hidden"]').value = '';
    if (!document.getElementById('photo-preview').classList.contains('paila-hidden')) document.getElementById('photo-remove').click();
    selectedSavedAddressId = null;
    updateServiceStatus('', '');
    updateAddressRow();
    closeModal(useModal);
    document.getElementById('field-fullname').focus();
  });
  setTimeout(capRightColumnHeight, 0);

  ['focusin', 'click'].forEach(function(type){
    deliveryForm.addEventListener(type, function(e){
      if (!pinOutside) return;
      e.preventDefault(); e.stopPropagation();
      if (document.activeElement) document.activeElement.blur();
      warnPinOutside();
    }, true);
  });

  // ---------- Keep the typed form on the server (PHP session) ----------
  var draftTimer, draftSent = '';
  function saveDraft(){
    var body = JSON.stringify(collectCurrentAddressFromForm());
    if (body === draftSent) return;
    draftSent = body;
    fetch('user/api-checkout-draft.php', { method: 'POST', credentials: 'same-origin', keepalive: true,
      headers: { 'Content-Type': 'application/json' }, body: body }).catch(function(){ draftSent = ''; });
  }
  setTimeout(function(){
    if (window.PAILA_DRAFT){
      applySavedAddress(window.PAILA_DRAFT);
      updateServiceStatus(window.PAILA_DRAFT.district, window.PAILA_DRAFT.municipality);
    }
    ['input', 'change', 'click'].forEach(function(type){
      document.addEventListener(type, function(){ clearTimeout(draftTimer); draftTimer = setTimeout(saveDraft, 400); }, true);
    });
    window.addEventListener('pagehide', saveDraft);
  }, 0);

  // Ward from a geocoder value: "Ward 5", "Ward No. 5" or "Butwal-11".
  function wardFrom(values){
    for (var i = 0; i < values.length; i++){
      var m = String(values[i] || '').match(/(?:ward(?:\s*no\.?)?\s*[-:]?\s*|^[A-Za-z ]+-)(\d{1,2})\b/i);
      if (m) return m[1];
    }
    return '';
  }
  // A new pin replaces the old street and ward, so nothing stale is left behind.
  function fillFromPin(street, ward){
    document.getElementById('field-street').value = street || '';
    document.querySelector('#combo-ward .combo-input').value = ward ? 'Ward No. ' + parseInt(ward, 10) : '';
    pailaRecheck(document.getElementById('delivery-form'));
    if (!street || !ward) showToast('err', 'Check your address', 'The map has no ' + (!street && !ward ? 'street or ward' : !street ? 'street' : 'ward number') + ' for this spot. Please type it in.');
  }

  function reverseGeocode(lat, lng, done){
    if (!pinInArea(lat, lng)){
      pinOutside = true;
      lastConfirmedCenter = null;
      pinCard1.textContent = 'Outside ' + AREA.name;
      pinCard2.textContent = 'Move the pin inside ' + AREA.name;
      showToast('err', 'Outside ' + AREA.name, 'You are delivering to ' + AREA.name + '. Change "Deliver to" to order to another city.');
      if (done) done(false);
      return;
    }
    pinOutside = false;
    var hasGalliKey = typeof GALLI_API_KEY !== 'undefined' && GALLI_API_KEY.indexOf('YOUR_') !== 0;
    if (hasGalliKey){
      var galliUrl = 'https://route-init.gallimap.com/api/v1/reverse/generalReverse?accessToken=' +
        encodeURIComponent(GALLI_API_KEY) + '&lat=' + lat + '&lng=' + lng;
      fetch(galliUrl)
        .then(function(res){ return res.json(); })
        .then(function(res){
          if (!res || !res.success || !res.data) throw new Error('Galli reverse geocode returned no data');
          var d = res.data;
          var line1 = d.generalName || d.roadName || d.place || 'Pinned Location';
          var line2 = [d.municipality, d.district, d.province].filter(Boolean).join(', ') || 'Nepal';
          pinCard1.textContent = line1;
          pinCard2.textContent = line2;
          fillFromPin(d.roadName || d.generalName || d.place, String(d.ward || '').replace(/\D/g, '') || wardFrom([d.generalName, d.place]));
          d.ward = '';
          if (done) done(applyLocationToForm(d));
        })
        .catch(function(){ reverseGeocodeNominatim(lat, lng, done); });
      return;
    }
    reverseGeocodeNominatim(lat, lng, done);
  }

  function reverseGeocodeNominatim(lat, lng, done){
    fetch('https://nominatim.openstreetmap.org/reverse?format=json&lat=' + lat + '&lon=' + lng + '&zoom=18&addressdetails=1&accept-language=en')
      .then(function(res){ return res.json(); })
      .then(function(data){
        if(!data || !data.address) throw new Error('no address');
        var a = data.address;
        var line1 = a.road || a.suburb || a.neighbourhood || a.quarter || (data.display_name ? data.display_name.split(',')[0] : 'Pinned Location');
        var area = a.suburb || a.city_district || a.city || a.town || '';
        line1 = area && area !== line1 ? (line1 + ', ' + area) : line1;
        var line2 = [a.state, a.country].filter(Boolean).join(', ') || 'Nepal';
        pinCard1.textContent = line1;
        pinCard2.textContent = line2;
        fillFromPin([a.road, a.neighbourhood || a.suburb || a.quarter].filter(Boolean).join(', '),
                    wardFrom([a.city_district, a.suburb, a.quarter, a.neighbourhood, a.village, a.hamlet, data.display_name]));
        var ok = applyLocationToForm({
          province: a.state,
          district: a.county || a.state_district,
          municipality: a.city || a.town || a.municipality
        });
        if (done) done(ok);
      })
      .catch(function(){
        pinCard1.textContent = 'Pinned Location';
        pinCard2.textContent = lat.toFixed(4) + ', ' + lng.toFixed(4);
        if (done) done(null);
      });
  }

  // Normalizes a Galli "search/currentLocation" GeoJSON response into the same
  // {display_name, lat, lon} shape Nominatim returns, so the rest of the search
  // code doesn't need to know which provider answered. Falls back gracefully —
  // any feature missing usable coordinates is simply skipped, never thrown.
  function normalizeGalliFeatures(res){
    try {
      var features = res && res.data && res.data.features;
      if (!Array.isArray(features)) return [];
      return features.map(function(f){
        var props = (f && f.properties) || {};
        var coords = f && f.geometry && f.geometry.coordinates;
        if (!coords || coords.length < 2) return null;
        var name = props.generalName || props.name || props.place || props.roadName || props.title || 'Unnamed location';
        var area = [props.municipality, props.district, props.province].filter(Boolean).join(', ');
        return {
          display_name: area ? (name + ', ' + area) : name,
          lat: coords[1],
          lon: coords[0]
        };
      }).filter(Boolean);
    } catch(e){ return []; }
  }
  function galliSearchUrl(q){
    return 'https://route-init.gallimap.com/api/v1/search/currentLocation?accessToken=' + encodeURIComponent(GALLI_API_KEY) +
      '&name=' + encodeURIComponent(q) + '&currentLat=' + DEFAULT_CENTER[1] + '&currentLng=' + DEFAULT_CENTER[0];
  }
  function hasGalliSearchKey(){
    return typeof GALLI_API_KEY !== 'undefined' && GALLI_API_KEY.indexOf('YOUR_') !== 0;
  }

  // ---------- Layer stack (first 3 from the reference console, plus Galli) ----------
  // Baato and Galli are both Nepal-specific vector map providers that publish a
  // MapLibre-compatible style URL, so all four layers plug into the same map
  // instance the same way — no separate plugin/container needed for either.
  //   Baato:  https://docs.baato.io            (key format: bpk.xxxxx)
  //   Galli:  https://gallimaps.com/documentation (key via their dashboard)
  var BAATO_API_KEY = 'bpk.DoucpQ9nIsMXIJCFlBW72VH4_TqKqYH-_2ExSB83eCEP';
  var GALLI_API_KEY = '68a78409-b235-4588-b6a9-5eb318211c61';

  var RASTER_ATTRIBUTION = {
    osm: '&copy; OpenStreetMap contributors &copy; CARTO',
    satellite: 'Tiles &copy; Esri'
  };
  function rasterStyle(tileUrl, attribution){
    return {
      version: 8,
      sources: {
        'raster-tiles': { type: 'raster', tiles: [tileUrl], tileSize: 256, attribution: attribution }
      },
      layers: [{ id: 'raster-layer', type: 'raster', source: 'raster-tiles', minzoom: 0, maxzoom: 19 }]
    };
  }

  var MAP_STYLES = {
    // Uses CARTO's free basemap CDN (same underlying OpenStreetMap data) instead of
    // OSM's own raw tile.openstreetmap.org server — that server is meant for light,
    // casual use only and actively 403-blocks apps/embeds per its usage policy
    // (osm.wiki/Blocked). CARTO's tiles are explicitly free to embed, no key needed.
    osm: rasterStyle('https://basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}.png', RASTER_ATTRIBUTION.osm),
    satellite: rasterStyle('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', RASTER_ATTRIBUTION.satellite),
    baato: 'https://api.baato.io/api/v1/styles/breeze?key=' + BAATO_API_KEY,
    galli: 'https://map-init.gallimap.com/styles/light/style.json?accessToken=' + GALLI_API_KEY
  };
  var LAYER_NEEDS_KEY = { baato: BAATO_API_KEY, galli: GALLI_API_KEY };
  var currentLayer = 'baato';

  if(window.maplibregl){
    map = new maplibregl.Map({
      container: 'map',
      style: MAP_STYLES.baato,
      center: DEFAULT_CENTER,
      zoom: 16,
      attributionControl: true
    });

    // Bug fix: MapLibre's 'error' event also fires for harmless partial failures
    // (a missing sprite icon, one 404'd glyph range) that don't stop the map from
    // rendering — reacting to the FIRST such event was bouncing every load straight
    // back to OSM before Baato's tiles had a real chance to paint. A missed 'load'
    // within a few seconds is a much more honest signal that the style truly failed.
    var initialLayerSettled = false;
    function fallbackToOSM(reason){
      if (initialLayerSettled || currentLayer !== 'baato') return;   // only guards the first, default load
      initialLayerSettled = true;
      console.warn('Baato layer failed to load, falling back to OSM.', reason);
      currentLayer = 'osm';
      map.setStyle(MAP_STYLES.osm);
      document.querySelectorAll('.map-layer-btn').forEach(function(b){ b.classList.toggle('active', b.getAttribute('data-layer') === 'osm'); });
      document.getElementById('map-layers-current').textContent = 'OSM';
    }
    var baatoLoadTimeout = setTimeout(function(){ fallbackToOSM('timed out waiting for load'); }, 6000);
    map.on('load', function(){ initialLayerSettled = true; clearTimeout(baatoLoadTimeout); });
    map.on('error', function(e){ console.warn('Map error:', e && e.error); });   // logged, but no longer switches layers

    // The pin stays fixed at the center of the box; the tiles pan underneath it.
    // The address lookup (and the delivery-form auto-fill) only happens when the
    // user explicitly confirms — not on every drag/zoom, to avoid noisy lookups
    // while someone is just casually browsing the map.
    var pendingConfirm = false;
    var lastConfirmedCenter = null; // only a pin the customer chose is sent
    map.on('movestart', function(){
      clearTimeout(hintTimer);
      mapHint.textContent = 'Drag the map to move the pin';
      mapHint.classList.remove('confirm-ready', 'ok');
      mapHint.style.opacity = '1';
    });
    map.on('dragend', onMapSettle);
    map.on('zoomend', onMapSettle);
    function onMapSettle(){
      dropPinAnim();
      pendingConfirm = true;
      mapHint.innerHTML = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> Confirm this location';
      mapHint.classList.add('confirm-ready');
      mapHint.style.opacity = '1';
    }
    mapHint.addEventListener('click', function(){
      if (!pendingConfirm) return;
      var c = map.getCenter();
      lastConfirmedCenter = [c.lng, c.lat];
      pendingConfirm = false;
      mapHint.classList.remove('confirm-ready');
      mapHint.textContent = 'Checking location\u2026';
      reverseGeocode(c.lat, c.lng, showHintResult);
    });

    document.getElementById('zoom-in').addEventListener('click', function(){ map.zoomIn(); });
    document.getElementById('zoom-out').addEventListener('click', function(){ map.zoomOut(); });
    var expandBtn = document.getElementById('expand-map');
    var expandIcon = document.getElementById('expand-map-icon');
    var mapExpanded = false;
    expandBtn.addEventListener('click', function(){
      mapExpanded = !mapExpanded;
      document.getElementById('map-wrap').classList.toggle('expanded', mapExpanded);
      expandIcon.innerHTML = mapExpanded
        ? '<path d="M4 14v4a2 2 0 0 0 2 2h4M20 10V6a2 2 0 0 0-2-2h-4M4 10V6a2 2 0 0 1 2-2h4M20 14v4a2 2 0 0 1-2 2h-4"/>'
        : '<path d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M8 21H5a2 2 0 0 1-2-2v-3M16 21h3a2 2 0 0 0 2-2v-3"/>';
      expandBtn.setAttribute('aria-label', mapExpanded ? 'Collapse map' : 'Expand map');
      setTimeout(function(){ map.resize(); }, 260);
    });

    // Layer switcher — collapsed into a single toggle + popover panel
    var layerButtons = document.querySelectorAll('.map-layer-btn');
    var LAYER_LABELS = { baato: 'Baato Maps', galli: 'Galli Maps' };
    var LAYER_SHORT_LABELS = { baato: 'Baato', satellite: 'Satellite', osm: 'OSM', galli: 'Galli' };
    var mapLayersRoot = document.getElementById('map-layers');
    var mapLayersToggle = document.getElementById('map-layers-toggle');
    var mapLayersPanel = document.getElementById('map-layers-panel');
    var mapLayersCurrent = document.getElementById('map-layers-current');

    function openLayersPanel(){
      mapLayersPanel.classList.remove('paila-hidden');
      mapLayersRoot.classList.add('open');
    }
    function closeLayersPanel(){
      mapLayersPanel.classList.add('paila-hidden');
      mapLayersRoot.classList.remove('open');
    }
    mapLayersToggle.addEventListener('click', function(){
      if (mapLayersRoot.classList.contains('open')) closeLayersPanel(); else openLayersPanel();
    });
    document.addEventListener('click', function(e){
      if (!mapLayersRoot.contains(e.target)) closeLayersPanel();
    });

    layerButtons.forEach(function(btn){
      btn.addEventListener('click', function(){
        var key = btn.getAttribute('data-layer');
        if (key === currentLayer){ closeLayersPanel(); return; }
        if (LAYER_NEEDS_KEY.hasOwnProperty(key) && LAYER_NEEDS_KEY[key].indexOf('YOUR_') === 0){
          alert(LAYER_LABELS[key] + ' needs an API key — add yours near the top of the script to enable this layer.');
          return;
        }
        currentLayer = key;
        layerButtons.forEach(function(b){ b.classList.toggle('active', b === btn); });
        mapLayersCurrent.textContent = LAYER_SHORT_LABELS[key] || key;
        map.setStyle(MAP_STYLES[key]);
        closeLayersPanel();
      });
    });

    setTimeout(function(){ map.resize(); }, 200);
  }

  document.getElementById('change-pin').addEventListener('click', function(){
    document.getElementById('map-wrap').scrollIntoView({behavior:'smooth', block:'center'});
  });

  // ---------- Place search (Nominatim, live animated suggestions as you type) ----------
  var searchInput = document.getElementById('place-search');
  var searchBtn = document.getElementById('search-btn');
  var locationCombo = document.getElementById('combo-location');
  var locationPanel = locationCombo.querySelector('.combo-panel');
  var searchDebounce = null;
  var searchResults = [];
  var searchActiveIndex = -1;

  function shortenPlaceName(name){
    var parts = name.split(',').map(function(p){ return p.trim(); }).filter(Boolean);
    return { main: parts[0] || name, sub: parts.slice(1, 3).join(', ') };
  }
  function closeLocationPanel(){ locationCombo.classList.remove('open'); searchActiveIndex = -1; }
  function openLocationPanel(){
    document.querySelectorAll('.combo.open,.dropdown.open').forEach(function(c){ if (c !== locationCombo) c.classList.remove('open'); });
    locationCombo.classList.add('open');
  }
  function renderLocationPanel(state){
    locationPanel.innerHTML = '';
    if (state === 'loading'){
      var l = document.createElement('div');
      l.className = 'combo-empty';
      l.textContent = 'Searching…';
      locationPanel.appendChild(l);
      return;
    }
    if (!searchResults.length){
      var e = document.createElement('div');
      e.className = 'combo-empty';
      e.textContent = 'No matches found';
      locationPanel.appendChild(e);
      return;
    }
    searchResults.forEach(function(item, i){
      var parts = shortenPlaceName(item.display_name);
      var el = document.createElement('div');
      el.className = 'combo-option' + (i === searchActiveIndex ? ' active' : '');
      el.setAttribute('role', 'option');
      el.innerHTML = escapeHtml(parts.main) + (parts.sub ? '<span class="combo-option-sub">' + escapeHtml(parts.sub) + '</span>' : '');
      el.addEventListener('mousedown', function(e){
        e.preventDefault();
        pickLocationResult(item);
      });
      locationPanel.appendChild(el);
    });
  }
  function pickLocationResult(item){
    searchInput.value = shortenPlaceName(item.display_name).main;
    closeLocationPanel();
    var lat = parseFloat(item.lat), lon = parseFloat(item.lon);
    if (map) map.flyTo({ center: [lon, lat], zoom: 17 });
    dropPinAnim();
    reverseGeocode(lat, lon);
  }
  function fetchSuggestions(q){
    renderLocationPanel('loading');
    openLocationPanel();
    if (hasGalliSearchKey()){
      fetch(galliSearchUrl(q)).then(function(r){ return r.json(); }).then(function(res){
        var normalized = normalizeGalliFeatures(res);
        if (normalized.length){
          searchResults = normalized;
          searchActiveIndex = -1;
          renderLocationPanel();
        } else {
          fetchSuggestionsNominatim(q);
        }
      }).catch(function(){ fetchSuggestionsNominatim(q); });
      return;
    }
    fetchSuggestionsNominatim(q);
  }
  function fetchSuggestionsNominatim(q){
    var url = 'https://nominatim.openstreetmap.org/search?format=json&limit=6&q=' + encodeURIComponent(q + ', Nepal');
    fetch(url).then(function(r){ return r.json(); }).then(function(results){
      searchResults = results || [];
      searchActiveIndex = -1;
      renderLocationPanel();
    }).catch(function(){
      searchResults = [];
      renderLocationPanel();
    });
  }
  function runSearch(){
    var q = searchInput.value.trim();
    if(!q || !map) return;
    closeLocationPanel();
    searchBtn.textContent = 'Searching…';
    if (hasGalliSearchKey()){
      fetch(galliSearchUrl(q)).then(function(r){ return r.json(); }).then(function(res){
        var normalized = normalizeGalliFeatures(res);
        searchBtn.textContent = 'Search';
        if (normalized.length){
          jumpToSearchResult(normalized[0]);
        } else {
          runSearchNominatim(q);
        }
      }).catch(function(){ runSearchNominatim(q); });
      return;
    }
    runSearchNominatim(q);
  }
  function jumpToSearchResult(item){
    var lat = parseFloat(item.lat), lon = parseFloat(item.lon);
    map.flyTo({ center: [lon, lat], zoom: 17 });
    if (typeof lastConfirmedCenter !== 'undefined') lastConfirmedCenter = [lon, lat];
    dropPinAnim();
    reverseGeocode(lat, lon);
  }
  function runSearchNominatim(q){
    var url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q + ', Nepal');
    fetch(url).then(function(r){ return r.json(); }).then(function(results){
      searchBtn.textContent = 'Search';
      if(!results || !results.length){
        pinCard1.textContent = 'No results found';
        pinCard2.textContent = 'Try a different search term';
        return;
      }
      jumpToSearchResult(results[0]);
    }).catch(function(){ searchBtn.textContent = 'Search'; });
  }
  searchBtn.addEventListener('click', runSearch);

  // Same rule as the other fields: the animated list only appears once the user
  // is actually searching (typing) — not just from clicking/focusing the box.
  searchInput.addEventListener('input', function(){
    var q = searchInput.value.trim();
    clearTimeout(searchDebounce);
    if (q.length < 3){ closeLocationPanel(); return; }
    searchDebounce = setTimeout(function(){ fetchSuggestions(q); }, 350);
  });
  searchInput.addEventListener('keydown', function(e){
    if (e.key === 'Enter'){
      e.preventDefault();
      if (locationCombo.classList.contains('open') && searchActiveIndex >= 0 && searchResults[searchActiveIndex]){
        pickLocationResult(searchResults[searchActiveIndex]);
      } else {
        runSearch();
      }
    } else if (e.key === 'ArrowDown' && locationCombo.classList.contains('open')){
      e.preventDefault();
      searchActiveIndex = Math.min(searchActiveIndex + 1, searchResults.length - 1);
      renderLocationPanel();
    } else if (e.key === 'ArrowUp' && locationCombo.classList.contains('open')){
      e.preventDefault();
      searchActiveIndex = Math.max(searchActiveIndex - 1, 0);
      renderLocationPanel();
    } else if (e.key === 'Escape'){
      closeLocationPanel();
    }
  });

  // ---------- Searchable combobox (District / City / Ward) ----------
  // Province stays a plain native <select> (short, fixed list of 7).
  // These three get a type-to-filter animated list since the real lists are long.
  var NEPAL_DISTRICTS = [
    'Bhaktapur','Chitwan','Dhading','Dolakha','Kathmandu','Kavrepalanchok','Lalitpur','Makwanpur','Nuwakot','Ramechhap','Rasuwa','Sindhuli','Sindhupalchok',
    'Bhojpur','Dhankuta','Ilam','Jhapa','Khotang','Morang','Okhaldhunga','Panchthar','Sankhuwasabha','Solukhumbu','Sunsari','Taplejung','Terhathum','Udayapur',
    'Bara','Dhanusha','Mahottari','Parsa','Rautahat','Saptari','Sarlahi','Siraha',
    'Baglung','Gorkha','Kaski','Lamjung','Manang','Mustang','Myagdi','Nawalpur','Parbat','Syangja','Tanahun',
    'Arghakhanchi','Banke','Bardiya','Dang','Nawalparasi (West)','Gulmi','Kapilvastu','Palpa','Pyuthan','Rolpa','Rukum East','Rupandehi',
    'Dailekh','Dolpa','Humla','Jajarkot','Jumla','Kalikot','Mugu','Rukum West','Salyan','Surkhet',
    'Achham','Baitadi','Bajhang','Bajura','Dadeldhura','Darchula','Kailali','Kanchanpur','Doti'
  ];
  var NEPAL_MUNICIPALITIES = [
    'Kathmandu Metropolitan City','Lalitpur Metropolitan City','Bhaktapur Municipality','Madhyapur Thimi Municipality','Kirtipur Municipality',
    'Budhanilkantha Municipality','Tokha Municipality','Gokarneshwor Municipality','Chandragiri Municipality','Nagarjun Municipality',
    'Tarakeshwar Municipality','Kageshwori Manohara Municipality','Suryabinayak Municipality','Changunarayan Municipality',
    'Pokhara Metropolitan City','Biratnagar Metropolitan City','Birgunj Metropolitan City','Dharan Sub-Metropolitan City','Bharatpur Metropolitan City',
    'Janakpur Sub-Metropolitan City','Hetauda Sub-Metropolitan City','Nepalgunj Sub-Metropolitan City','Butwal Sub-Metropolitan City',
    'Dhangadhi Sub-Metropolitan City','Itahari Sub-Metropolitan City','Ghorahi Sub-Metropolitan City','Tulsipur Sub-Metropolitan City',
    'Siddharthanagar Municipality','Tikapur Municipality','Ilam Municipality','Damak Municipality','Mechinagar Municipality',
    'Rajbiraj Municipality','Lahan Municipality','Gaur Municipality','Kalaiya Sub-Metropolitan City','Malangwa Municipality',
    'Baglung Municipality','Gorkha Municipality','Waling Municipality','Putalibazar Municipality','Beni Municipality',
    'Tansen Municipality','Siddharthanagar (Bhairahawa)','Gulariya Municipality','Musikot Municipality',
    'Birendranagar Municipality','Dipayal Silgadhi Municipality','Amargadhi Municipality','Bhimdatta Municipality'
  ];
  var NEPAL_WARDS = (function(){
    var a = [];
    for (var i = 1; i <= 33; i++) a.push('Ward No. ' + i);
    return a;
  })();

  function initCombo(root, options){
    if (!root) return;
    var input = root.querySelector('.combo-input');
    var panel = root.querySelector('.combo-panel');
    var filtered = options.slice();
    var activeIndex = -1;

    function renderOptions(){
      panel.innerHTML = '';
      if (!filtered.length){
        var empty = document.createElement('div');
        empty.className = 'combo-empty';
        empty.textContent = 'No matches found';
        panel.appendChild(empty);
        return;
      }
      filtered.forEach(function(opt, i){
        var el = document.createElement('div');
        el.className = 'combo-option' + (i === activeIndex ? ' active' : '');
        el.setAttribute('role', 'option');
        el.textContent = opt;
        el.addEventListener('mousedown', function(e){
          e.preventDefault();
          selectOption(opt);
        });
        panel.appendChild(el);
      });
    }
    function openPanel(){
      document.querySelectorAll('.combo.open').forEach(function(c){ if (c !== root) c.classList.remove('open'); });
      root.classList.add('open');
    }
    function closePanel(){
      root.classList.remove('open');
      activeIndex = -1;
    }
    function selectOption(val){
      input.value = val;
      closePanel();
      input.dispatchEvent(new Event('change'));
    }
    function filterList(){
      var q = input.value.trim().toLowerCase();
      filtered = !q ? options.slice() : options.filter(function(o){ return o.toLowerCase().indexOf(q) !== -1; });
      activeIndex = -1;
      renderOptions();
    }
    function scrollActiveIntoView(){
      var el = panel.querySelector('.combo-option.active');
      if (el) el.scrollIntoView({ block: 'nearest' });
    }

    // Dropdown only opens once the user actually types something to search —
    // clicking/focusing the field alone should not pop the list open.
    input.addEventListener('input', function(){
      var q = input.value.trim();
      if (!q){ closePanel(); return; }
      filterList();
      openPanel();
    });
    input.addEventListener('keydown', function(e){
      if (e.key === 'ArrowDown'){
        e.preventDefault();
        if (!root.classList.contains('open')){ filterList(); openPanel(); return; }
        activeIndex = Math.min(activeIndex + 1, filtered.length - 1);
        renderOptions(); scrollActiveIntoView();
      } else if (e.key === 'ArrowUp'){
        e.preventDefault();
        activeIndex = Math.max(activeIndex - 1, 0);
        renderOptions(); scrollActiveIntoView();
      } else if (e.key === 'Enter'){
        if (root.classList.contains('open') && activeIndex >= 0 && filtered[activeIndex]){
          e.preventDefault();
          selectOption(filtered[activeIndex]);
        }
      } else if (e.key === 'Escape'){
        closePanel();
      }
    });

    filterList();
  }

  function initDropdown(root, options){
    if (!root) return;
    var face = root.querySelector('.dropdown-face');
    var valueEl = root.querySelector('.dropdown-value');
    var panel = root.querySelector('.combo-panel');
    var hidden = root.querySelector('input[type="hidden"]');

    function renderOptions(){
      panel.innerHTML = '';
      options.forEach(function(opt){
        var el = document.createElement('div');
        el.className = 'combo-option' + (opt === valueEl.textContent ? ' active' : '');
        el.setAttribute('role', 'option');
        el.textContent = opt;
        el.addEventListener('mousedown', function(e){
          e.preventDefault();
          select(opt);
        });
        panel.appendChild(el);
      });
    }
    function select(opt){
      valueEl.textContent = opt;
      valueEl.classList.remove('placeholder');
      if (hidden) hidden.value = opt;
      closePanel();
      face.dispatchEvent(new Event('change'));
    }
    function openPanel(){
      document.querySelectorAll('.combo.open,.dropdown.open').forEach(function(c){ if (c !== root) c.classList.remove('open'); });
      renderOptions();
      root.classList.add('open');
    }
    function closePanel(){ root.classList.remove('open'); }

    face.addEventListener('click', function(e){
      e.preventDefault();
      if (root.classList.contains('open')) closePanel(); else openPanel();
    });
    face.addEventListener('keydown', function(e){
      if (e.key === 'Enter' || e.key === ' '){
        e.preventDefault();
        if (root.classList.contains('open')) closePanel(); else openPanel();
      } else if (e.key === 'Escape'){
        closePanel();
      }
    });
  }

  initCombo(document.getElementById('combo-district'), NEPAL_DISTRICTS);
  initCombo(document.getElementById('combo-city'), NEPAL_MUNICIPALITIES);
  initCombo(document.getElementById('combo-ward'), NEPAL_WARDS);
  initDropdown(document.getElementById('dropdown-province'), [
    'Bagmati Province','Koshi Province','Madhesh Province','Gandaki Province','Lumbini Province','Karnali Province','Sudurpashchim Province'
  ]);

  document.addEventListener('click', function(e){
    document.querySelectorAll('.combo.open,.dropdown.open').forEach(function(c){
      if (!c.contains(e.target)) c.classList.remove('open');
    });
  });

  // ---------- Character counter ----------
  var note = document.getElementById('note');
  var noteCount = document.getElementById('note-count');
  if(note && noteCount){
    var update = function(){ noteCount.textContent = note.value.length; };
    note.addEventListener('input', update);
    update();
  }

  // ---------- Delivery photo upload / preview ----------
  var input = document.getElementById('photo-input');
  var preview = document.getElementById('photo-preview');
  var previewImg = document.getElementById('photo-preview-img');
  var removeBtn = document.getElementById('photo-remove');
  if(input){
    input.addEventListener('change', function(){
      var file = input.files && input.files[0];
      if(!file) return;
      previewImg.src = URL.createObjectURL(file);
      preview.classList.remove('paila-hidden');
    });
  }
  if(removeBtn){
    removeBtn.addEventListener('click', function(){
      input.value = '';
      previewImg.src = '';
      preview.classList.add('paila-hidden');
    });
  }

  // ---------- Payment method visual state ----------
  var radios = document.querySelectorAll('input[name="payment"]');
  var placeOrderLabel = document.getElementById('place-order-label');
  function updatePlaceOrderLabel(){
    var checked = document.querySelector('input[name="payment"]:checked');
    var val = checked ? checked.value : 'cod';
    if (placeOrderLabel) placeOrderLabel.textContent = (val === 'esewa') ? 'Pay with eSewa' : 'Place Order (Cash on Delivery)';
    var instructions = document.getElementById('payment-instructions');
    if (instructions) instructions.textContent = val === 'esewa'
      ? 'You will be redirected to eSewa. Payment is confirmed only after secure server verification.'
      : 'Pay the exact final amount in cash to the delivery rider.';
  }
  radios.forEach(function(r){
    r.addEventListener('change', function(){
      radios.forEach(function(radio){
        radio.closest('.pay-option').classList.toggle('selected', radio.checked);
      });
      updatePlaceOrderLabel();
    });
  });
  updatePlaceOrderLabel();

  /* Legacy client-side eSewa signing code was removed. Payment forms and callback
     verification are now generated by payment/esewa-start.php on the server. */
  /*
  // Redirects to eSewa's own test payment portal, where the user logs in with an
  // eSewa test account and approves the payment — same flow as eSewa's documentation.
  // Uses a dependency-free HMAC-SHA256 implementation (no Web Crypto API) so it
  // works reliably even when opened as a local file, where crypto.subtle can be
  // unavailable or restricted.
  var esewaModal = document.getElementById('esewa-modal');
  var esewaModalTitle = document.getElementById('esewa-modal-title');
  var esewaModalAmount = document.getElementById('esewa-modal-amount');
  var esewaModalSpinner = document.getElementById('esewa-modal-spinner');
  var esewaModalCheck = document.getElementById('esewa-modal-check');

  var ESEWA_FORM_URL = 'https://rc-epay.esewa.com.np/api/epay/main/v2/form';
  var ESEWA_PRODUCT_CODE = 'EPAYTEST';
  var ESEWA_SECRET_KEY = ''; // Retired: eSewa signing now occurs server-side only.

  function esewaSha256(bytes){
    function rotr(n, x){ return (x >>> n) | (x << (32 - n)); }
    var k = [
      0x428a2f98,0x71374491,0xb5c0fbcf,0xe9b5dba5,0x3956c25b,0x59f111f1,0x923f82a4,0xab1c5ed5,
      0xd807aa98,0x12835b01,0x243185be,0x550c7dc3,0x72be5d74,0x80deb1fe,0x9bdc06a7,0xc19bf174,
      0xe49b69c1,0xefbe4786,0x0fc19dc6,0x240ca1cc,0x2de92c6f,0x4a7484aa,0x5cb0a9dc,0x76f988da,
      0x983e5152,0xa831c66d,0xb00327c8,0xbf597fc7,0xc6e00bf3,0xd5a79147,0x06ca6351,0x14292967,
      0x27b70a85,0x2e1b2138,0x4d2c6dfc,0x53380d13,0x650a7354,0x766a0abb,0x81c2c92e,0x92722c85,
      0xa2bfe8a1,0xa81a664b,0xc24b8b70,0xc76c51a3,0xd192e819,0xd6990624,0xf40e3585,0x106aa070,
      0x19a4c116,0x1e376c08,0x2748774c,0x34b0bcb5,0x391c0cb3,0x4ed8aa4a,0x5b9cca4f,0x682e6ff3,
      0x748f82ee,0x78a5636f,0x84c87814,0x8cc70208,0x90befffa,0xa4506ceb,0xbef9a3f7,0xc67178f2
    ];
    var h = [0x6a09e667,0xbb67ae85,0x3c6ef372,0xa54ff53a,0x510e527f,0x9b05688c,0x1f83d9ab,0x5be0cd19];
    var bitLen = bytes.length * 8;
    var msg = bytes.concat([0x80]);
    while (msg.length % 64 !== 56) msg.push(0);
    for (var i = 7; i >= 0; i--) msg.push(Math.floor(bitLen / Math.pow(2, i*8)) & 0xff);

    for (var chunkStart = 0; chunkStart < msg.length; chunkStart += 64){
      var w = new Array(64);
      for (var t = 0; t < 16; t++){
        w[t] = ((msg[chunkStart+t*4]<<24) | (msg[chunkStart+t*4+1]<<16) | (msg[chunkStart+t*4+2]<<8) | (msg[chunkStart+t*4+3])) >>> 0;
      }
      for (t = 16; t < 64; t++){
        var s0 = rotr(7, w[t-15]) ^ rotr(18, w[t-15]) ^ (w[t-15] >>> 3);
        var s1 = rotr(17, w[t-2]) ^ rotr(19, w[t-2]) ^ (w[t-2] >>> 10);
        w[t] = (w[t-16] + s0 + w[t-7] + s1) >>> 0;
      }
      var a=h[0],b=h[1],c=h[2],d=h[3],e=h[4],f=h[5],g=h[6],hh=h[7];
      for (t = 0; t < 64; t++){
        var S1 = rotr(6,e) ^ rotr(11,e) ^ rotr(25,e);
        var ch = (e & f) ^ ((~e) & g);
        var temp1 = (hh + S1 + ch + k[t] + w[t]) >>> 0;
        var S0 = rotr(2,a) ^ rotr(13,a) ^ rotr(22,a);
        var maj = (a & b) ^ (a & c) ^ (b & c);
        var temp2 = (S0 + maj) >>> 0;
        hh = g; g = f; f = e; e = (d + temp1) >>> 0;
        d = c; c = b; b = a; a = (temp1 + temp2) >>> 0;
      }
      h[0]=(h[0]+a)>>>0; h[1]=(h[1]+b)>>>0; h[2]=(h[2]+c)>>>0; h[3]=(h[3]+d)>>>0;
      h[4]=(h[4]+e)>>>0; h[5]=(h[5]+f)>>>0; h[6]=(h[6]+g)>>>0; h[7]=(h[7]+hh)>>>0;
    }
    var out = [];
    for (i = 0; i < 8; i++) out.push((h[i]>>>24)&0xff, (h[i]>>>16)&0xff, (h[i]>>>8)&0xff, h[i]&0xff);
    return out;
  }
  function esewaStrToBytes(str){
    var bytes = [];
    for (var i = 0; i < str.length; i++){
      var code = str.charCodeAt(i);
      if (code < 0x80) bytes.push(code);
      else if (code < 0x800){ bytes.push(0xc0 | (code >> 6), 0x80 | (code & 0x3f)); }
      else { bytes.push(0xe0 | (code >> 12), 0x80 | ((code >> 6) & 0x3f), 0x80 | (code & 0x3f)); }
    }
    return bytes;
  }
  function esewaHmacSha256(keyStr, msgStr){
    var blockSize = 64;
    var key = esewaStrToBytes(keyStr);
    if (key.length > blockSize) key = esewaSha256(key);
    while (key.length < blockSize) key.push(0);
    var oKeyPad = key.map(function(b){ return b ^ 0x5c; });
    var iKeyPad = key.map(function(b){ return b ^ 0x36; });
    var innerHash = esewaSha256(iKeyPad.concat(esewaStrToBytes(msgStr)));
    return esewaSha256(oKeyPad.concat(innerHash));
  }
  function esewaBytesToBase64(bytes){
    var binary = '';
    for (var i = 0; i < bytes.length; i++) binary += String.fromCharCode(bytes[i]);
    return btoa(binary);
  }

  function payWithEsewa(amount){
    esewaModalAmount.textContent = fmtRs(amount);
    esewaModalTitle.textContent = 'Connecting to eSewa…';
    esewaModalSpinner.classList.remove('paila-hidden');
    esewaModalCheck.classList.add('paila-hidden');
    esewaModal.classList.remove('paila-hidden');

    var uuid = Date.now() + '-' + Math.random().toString(36).slice(2, 8);
    var total = Math.max(1, Math.round(amount));
    var message = 'total_amount=' + total + ',transaction_uuid=' + uuid + ',product_code=' + ESEWA_PRODUCT_CODE;
    var signature = esewaBytesToBase64(esewaHmacSha256(ESEWA_SECRET_KEY, message));

    // eSewa requires success_url/failure_url to be real http(s) links — it rejects
    // file:// paths outright. When this page is opened as a local file (no real
    // hosting), fall back to a safe https destination so the request still goes
    // through and you can reach eSewa's actual login/payment screen. Once this
    // page is hosted on a real http(s) URL, it will correctly return here instead.
    var isWebProtocol = /^https?:$/.test(window.location.protocol);
    var baseUrl = window.location.href.split('#')[0].split('?')[0];
    var fields = {
      amount: String(total),
      tax_amount: '0',
      total_amount: String(total),
      transaction_uuid: uuid,
      product_code: ESEWA_PRODUCT_CODE,
      product_service_charge: '0',
      product_delivery_charge: '0',
      success_url: isWebProtocol ? (baseUrl + '?esewa=success') : 'https://esewa.com.np/',
      failure_url: isWebProtocol ? (baseUrl + '?esewa=failure') : 'https://esewa.com.np/',
      signed_field_names: 'total_amount,transaction_uuid,product_code',
      signature: signature
    };

    setTimeout(function(){
      var esewaForm = document.createElement('form');
      esewaForm.method = 'POST';
      esewaForm.action = ESEWA_FORM_URL;
      Object.keys(fields).forEach(function(key){
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = key;
        input.value = fields[key];
        esewaForm.appendChild(input);
      });
      document.body.appendChild(esewaForm);
      esewaForm.submit();
    }, 500);
  }

  */
  // ---------- eSewa Payment Successful modal ----------
  // Shown only from checkEsewaReturn() below, once eSewa's own redirect confirms
  // status === 'COMPLETE' — never on a bare redirect or a payment-initiation response.
  var esokOverlay = document.getElementById('esok-overlay');
  var esokProgress = document.getElementById('esok-progress');
  var esokTimer = null;           // the 5s auto-dismiss
  var esokRaf = null;             // reduced-motion fallback tick
  var prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function esokClearTimers(){
    if (esokTimer){ clearTimeout(esokTimer); esokTimer = null; }
    if (esokRaf){ cancelAnimationFrame(esokRaf); esokRaf = null; }
  }
  function esokHide(){
    esokClearTimers();
    esokOverlay.classList.add('hide');
  }
  function esokShow(info){
    esokClearTimers();                                  // guards against duplicate/overlapping shows
    document.getElementById('esok-txn').textContent = info.transaction_code || info.transaction_uuid || '—';
    document.getElementById('esok-amount').textContent = fmtRs(info.amount != null ? info.amount : 0);
    document.getElementById('esok-date').textContent = new Date().toLocaleString('en-US', {
      day: '2-digit', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true
    }).replace(',', ',');

    esokOverlay.classList.remove('hide');
    esokProgress.classList.remove('run');
    // eslint-disable-next-line no-unused-expressions
    esokProgress.offsetWidth;                            // restart the CSS transition on repeat opens

    if (prefersReducedMotion){
      esokProgress.style.transform = 'scaleX(0.02)';      // near-empty, static — no motion, still readable
      esokTimer = setTimeout(esokHide, 5000);
    } else {
      esokProgress.classList.add('run');                  // triggers the 5s right-to-left shrink (CSS transition)
      esokTimer = setTimeout(esokHide, 5000);
    }
  }
  document.getElementById('esok-close').addEventListener('click', esokHide);
  document.getElementById('esok-continue').addEventListener('click', function(){
    esokHide();
    window.location.href = './shop.html';
  });
  esokOverlay.addEventListener('click', function(e){ if (e.target === esokOverlay) esokHide(); });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && !esokOverlay.classList.contains('hide')) esokHide();
  });
  window.addEventListener('beforeunload', esokClearTimers);   // cleanup if the page navigates away mid-timer

  // ---------- Result card: shows for a few seconds, then fades out ----------
  var toast = document.getElementById('order-toast');
  var toastTimer;
  function showToast(kind, title, text){          // kind: 'ok' | 'err'
    clearTimeout(toastTimer);
    toast.className = 'toast-card ' + kind;
    document.getElementById('toast-title').textContent = title;
    document.getElementById('toast-text').textContent = text;
    toastTimer = setTimeout(hideToast, 7000);
  }
  function hideToast(){ toast.classList.add('hide'); }
  document.getElementById('toast-close').addEventListener('click', hideToast);

  /* eSewa used to send the user back here (success_url / failure_url) after paying.
  // eSewa appends "?data=<base64 json>" to that URL, so read the marker and data with regexes.
  (function checkEsewaReturn(){
    var qs = window.location.search;
    var failed = /esewa=failure/.test(qs);
    if (!failed && !/esewa=success/.test(qs)) return;
    var info = {}, m = qs.match(/[?&]data=([^&]+)/);
    if (m){ try { info = JSON.parse(atob(decodeURIComponent(m[1]))); } catch(e){} }
    if (info.status && info.status !== 'COMPLETE') failed = true;
    history.replaceState(null, '', window.location.pathname);   // so a refresh doesn't show it again

    if (failed){
      showToast('err', 'Payment not completed', 'Your eSewa payment did not go through. You can try again or choose Cash on Delivery.');
      return;
    }
    renderOrderSummary();                                        // cart is now empty
    var paid = parseFloat(String(info.total_amount || '').replace(/,/g, ''));
    esokShow({
      transaction_code: info.transaction_code,
      transaction_uuid: info.transaction_uuid,
      amount: paid || currentOrderTotal
    });
  })(); */

  // ---------- Use current location ----------
  var locateBtn = document.getElementById('locate-btn');
  if(locateBtn){
    locateBtn.addEventListener('click', function(){
      if(!navigator.geolocation){
        alert('Location services are not available on this device.');
        return;
      }
      var originalText = locateBtn.innerHTML;
      locateBtn.innerHTML = 'Locating…';
      navigator.geolocation.getCurrentPosition(function(pos){
        var lat = pos.coords.latitude, lng = pos.coords.longitude;
        if(map){ map.flyTo({ center: [lng, lat], zoom: 17 }); }
        if (typeof lastConfirmedCenter !== 'undefined') lastConfirmedCenter = [lng, lat];
        dropPinAnim();
        reverseGeocode(lat, lng);
        locateBtn.innerHTML = originalText;
      }, function(){
        locateBtn.innerHTML = originalText;
        alert('Could not detect your location. Please pin it manually on the map.');
      });
    });
  }

  // ---------- Place order (writes a real order via user/api-order-place.php) ----------
  var placeOrderBtn = document.getElementById('place-order');
  var form = document.getElementById('delivery-form');
  if(placeOrderBtn && form){
    // One id per page load: a retry after a lost reply returns the same order instead of a second one.
    var orderRequestId = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
    placeOrderBtn.addEventListener('click', function(){
      if(!pailaValidate(form)) return;
      if(blockIfOutOfArea()) return;
      if(!readCart().length) return;

      var checkedPayment = document.querySelector('input[name="payment"]:checked');
      var method = checkedPayment ? checkedPayment.value : 'cod';
      var addr = collectCurrentAddressFromForm();

      placeOrderBtn.disabled = true;
      if (placeOrderLabel) placeOrderLabel.textContent = (method === 'esewa') ? 'Preparing your order…' : 'Placing your order…';

      var file = document.getElementById('photo-input').files[0];
      new Promise(function(done, fail){
        if (!file) return done(null);
        if (file.size > 5 * 1024 * 1024) return fail(new Error('The delivery photo must be 5MB or smaller.'));
        var reader = new FileReader();
        reader.onload = function(){ done(reader.result); };
        reader.onerror = function(){ fail(new Error('Could not read the delivery photo.')); };
        reader.readAsDataURL(file);
      }).then(function(photo){ return fetch('user/api-order-place.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({
        payment_method: method,
        request_id: orderRequestId,
        expected_total: currentOrderTotal,
        cart_item_ids: window.PAILA_DATA.cart.map(function (c) { return c.id; }),
        address_id: (typeof selectedSavedAddressId === 'number') ? selectedSavedAddressId : null,
        label: addr.label || 'Home',
        recipient_name: addr.fullName,
        recipient_phone: addr.phone,
        street_address: [addr.street, addr.landmark].filter(Boolean).join(', '),
        city: addr.municipality || addr.district || '',
        province: addr.province, district: addr.district, ward: addr.ward, landmark: addr.landmark, delivery_note: addr.note,
        photo: photo,
        latitude: lastConfirmedCenter ? lastConfirmedCenter[1] : null,
        longitude: lastConfirmedCenter ? lastConfirmedCenter[0] : null
      })}); })
      .then(function(r){ return r.json(); })
      .then(function(res){
        if (!res || !res.ok){
          placeOrderBtn.disabled = false;
          if (placeOrderLabel) placeOrderLabel.textContent = (method === 'esewa') ? 'Pay with eSewa' : 'Place Order (Cash on Delivery)';
          showToast('err', 'Could not place order', (res && res.error) || 'Please try again.');
          return;
        }
        if (method === 'esewa'){
          // This page does not sign, trust, or interpret a payment response.
          // The server redirects to eSewa and verifies the signed callback + status API.
          window.location.assign(res.redirect_url);
          return;
        }
        window.location.assign('order-confirmation.php?order=' + encodeURIComponent(res.order_id));
      })
      .catch(function(e){
        placeOrderBtn.disabled = false;
        if (placeOrderLabel) placeOrderLabel.textContent = (method === 'esewa') ? 'Pay with eSewa' : 'Place Order (Cash on Delivery)';
        showToast('err', 'Could not place order', e && /delivery photo/.test(e.message) ? e.message : 'Network error — please try again.');
      });
    });
  }
})();
</script>
<script src="assets/js/paila-toast.js?v=20261230b"></script>
</body>
</html>
