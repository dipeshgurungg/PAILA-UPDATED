<?php
/**
 * PAILA — Unified Customer Dashboard
 * Server-side auth guard + real data fetching. All arrays the
 * front-end JS reads (orders, wishlist, addresses, complaints)
 * come straight from MySQL for the logged-in user — no sample/
 * fake data is ever injected. Empty tables render as the existing
 * clean empty states already built into this page.
 */
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/order.php';

if (!is_logged_in()) {
    header('Location: ../login/index.php?next=' . urlencode('user/dashboard.php'));
    exit;
}

$sessionUser = get_session_user();
$userId      = (int) $sessionUser['user_id'];

/**
 * Everything below reads from tables/columns that were added or
 * changed while building this dashboard (recipient_name/phone/zip
 * on addresses, the whole complaints table). A genuine missing-schema
 * error (unknown table/column) shows the "needs updating" page; a lost
 * connection or any other query error shows a different, honest message.
 * Details always go to the error log, never to the browser.
 */
try {

// ── Profile ──────────────────────────────────────────────────────
$profile = db_row('SELECT full_name, email, profile_image FROM users WHERE user_id = ?', [$userId]) ?: ['full_name' => $sessionUser['full_name'], 'email' => $sessionUser['email'], 'profile_image' => null];

$fullName      = $profile['full_name'];
$email         = $profile['email'];
$firstName     = trim(explode(' ', $fullName)[0]) ?: 'there';
$avatarInitial = mb_strtoupper(mb_substr($firstName, 0, 1));

// ── Orders (+ item count, + rider if assigned) ───────────────────
// DB status vocabulary -> dashboard UI status vocabulary.
// (placed/confirmed/assigned/accepted/out_for_delivery/delivered/cancelled)
//  the dashboard uses the same keys.
$statusMap = PAILA_CUSTOMER_STATUS;

$orderRows = db_all(
    "SELECT o.*,
            (SELECT py.payment_status FROM payments py WHERE py.order_id = o.order_id) AS payment_status,
            (SELECT CONCAT_WS(', ', a.recipient_name, a.recipient_phone, a.street_address, a.city) FROM addresses a WHERE a.address_id = o.address_id) AS ship_to,
            (SELECT CONCAT_WS('\n', CONCAT_WS(' · ', a.recipient_name, a.recipient_phone), a.street_address, a.city) FROM addresses a WHERE a.address_id = o.address_id) AS ship_lines,
            (SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi WHERE oi.order_id = o.order_id) AS item_count
     FROM orders o
     WHERE o.user_id = ?
     ORDER BY o.placed_at DESC",
    [$userId]
);
$lines = [];
foreach (db_all('SELECT oi.order_id, oi.product_name, oi.quantity, oi.unit_price,
        COALESCE(
          (SELECT pi.image_url FROM product_images pi WHERE pi.variant_id = oi.variant_id ORDER BY pi.is_primary DESC, pi.display_order ASC LIMIT 1),
          (SELECT pi.image_url FROM product_variants pv JOIN product_images pi ON pi.variant_id=pv.variant_id
             WHERE pv.product_id=ov.product_id ORDER BY pi.is_primary DESC, pi.display_order ASC LIMIT 1)
        ) AS image_url
    FROM order_items oi JOIN orders o ON o.order_id = oi.order_id JOIN product_variants ov ON ov.variant_id=oi.variant_id
    WHERE o.user_id = ? ORDER BY oi.order_item_id', [$userId]) as $l) {
    $img = trim((string)($l['image_url'] ?? ''));
    if ($img !== '' && !preg_match('#^(?:https?://|data:|/)#i', $img)) $img = '../' . ltrim($img, './');
    $lines[$l['order_id']][] = ['name' => $l['product_name'], 'qty' => (int) $l['quantity'], 'price' => 'Rs. ' . number_format($l['unit_price'], 0), 'image' => $img ?: '../assets/images/misc/card1.png'];
}
require_once __DIR__ . '/../config/rider_ratings.php';
$riders = paila_order_riders((int) $userId);
$snaps = paila_snapshots(array_column($orderRows, 'order_id'));
$orders = array_map(function ($o) use ($statusMap, $lines, $snaps, $riders) {
    $s = $snaps[$o['order_id']] ?? null;
    return [
        'order_id' => (int) $o['order_id'],
        'lines'    => $lines[$o['order_id']] ?? [],
        'payment'  => ($o['payment_method'] === 'cod' ? 'Cash on Delivery' : 'eSewa') . ($o['payment_status'] ? ' · ' . ucfirst($o['payment_status']) : ''),
        'address'  => $s ? implode(', ', array_filter([$s['recipient_name'], $s['recipient_phone'], paila_address_line($s)])) : ($o['ship_to'] ?? ''),
        // Delivery card: one line each for contact, street and city.
        'shipLines' => $s ? [implode(' · ', array_filter([$s['recipient_name'], $s['recipient_phone']])),
            paila_address_line(array_merge($s, ['city' => null, 'district' => null])),
            paila_address_line(['city' => $s['city'] ?? null, 'district' => $s['district'] ?? null])]
            : explode("\n", (string) ($o['ship_lines'] ?? '')),
        'id'       => 'PAI-' . str_pad($o['order_id'], 5, '0', STR_PAD_LEFT),
        'date'     => date('M d, Y', strtotime($o['placed_at'])),
        'items'    => (int) $o['item_count'],
        'total'    => 'Rs. ' . number_format($o['total_amount'], 0),
        'status'   => $statusMap[$o['order_status']] ?? 'placed',
        'rider'    => $riders[$o['order_id']] ?? null,
        'times'    => paila_order_times($o),
        // shortcut: fixed promise of next day 6 PM, replace when the store has a real delivery estimate.
        'eta'      => date('M d, Y', strtotime($o['placed_at'] . ' +1 day')),
    ];
}, $orderRows);

// ── Wishlist (real PAILA product card data) ──────────────────────
$wishRows = db_all(
    'SELECT p.product_id, p.product_name, p.price, v.variant_id,
            (SELECT pi.image_url FROM product_variants pv JOIN product_images pi ON pi.variant_id = pv.variant_id
              WHERE pv.product_id = p.product_id
              ORDER BY pv.is_active DESC, pi.is_primary DESC, pi.display_order ASC LIMIT 1) AS image_url
     FROM wishlist_items wi
     JOIN wishlists w      ON w.wishlist_id = wi.wishlist_id
     JOIN products p       ON p.product_id  = wi.product_id
     LEFT JOIN (SELECT product_id, MIN(variant_id) AS variant_id FROM product_variants GROUP BY product_id) v
            ON v.product_id = p.product_id
     WHERE w.user_id = ?
     ORDER BY wi.added_at DESC',
    [$userId]
);
$wishlist = array_map(function ($p) {
    $img = $p['image_url'] ? '../' . $p['image_url'] : '../assets/images/misc/card1.png';
    return [
        'product_id' => (int) $p['product_id'],
        'name'       => $p['product_name'],
        'price'      => 'Rs. ' . number_format($p['price'], 2),
        'image'      => $img,
        'reviews'    => 0, // no review system wired up yet — honest default, not fake
    ];
}, $wishRows);

// ── Addresses ──────────────────────────────────────────────────
$addrRows = db_all(
    'SELECT address_id, label, recipient_name, recipient_phone, street_address, city, zip, is_default
     FROM addresses WHERE user_id = ? ORDER BY is_default DESC, address_id DESC',
    [$userId]
);
// Cities the user can pick from (same active service areas as the navbar "Deliver to").
$cityRows = db_all("SELECT city_name FROM service_areas WHERE status = 'active' ORDER BY service_area_id");
$serviceCities = array_column($cityRows, 'city_name');
$addresses = array_map(function ($a) {
    $full = trim($a['street_address'] . ($a['city'] ? ', ' . $a['city'] : ''));
    return [
        'address_id' => (int) $a['address_id'],
        'type'       => $a['label'],
        'isDefault'  => (bool) $a['is_default'],
        'name'       => $a['recipient_name'],
        'phone'      => $a['recipient_phone'],
        'address'    => $full,
        'street'     => $a['street_address'],
        'city'       => $a['city'],
        'zip'        => $a['zip'],
    ];
}, $addrRows);

// ── Complaints ────────────────────────────────────────────────
$cmpRows = db_all(
    'SELECT complaint_id, order_id, issue, details, status, created_at
     FROM complaints WHERE user_id = ? ORDER BY created_at DESC',
    [$userId]
);
$complaints = array_map(function ($c) {
    return [
        'id'     => 'CMP-' . str_pad($c['complaint_id'], 5, '0', STR_PAD_LEFT),
        'date'   => date('M d, Y · h:i A', strtotime($c['created_at'])),
        'issue'  => $c['issue'],
        'details' => $c['details'] ?? '',
        'order_id' => (int) $c['order_id'],
        'status' => $c['status'],
    ];
}, $cmpRows);

// ── Cart count (for the topbar badge) ────────────────────────────
$cartCount = (int) db_val(
    'SELECT COALESCE(SUM(ci.quantity),0) FROM cart_items ci
     JOIN carts c ON c.cart_id = ci.cart_id WHERE c.user_id = ?',
    [$userId]
);

$dashboardData = [
    'orders'     => $orders,
    'cancelReasons' => PAILA_CANCEL_REASONS,
    'wishlist'   => $wishlist,
    'addresses'  => $addresses,
    'complaints' => $complaints,
    'cartCount'  => $cartCount,
];

} catch (Throwable $e) {
    db_log('dashboard.php', $e);
    $kind = db_error_kind($e);
    http_response_code($kind === 'connection' ? 503 : 500);
    if ($kind !== 'schema') {
        $problem = $kind === 'connection'
            ? ['Database unavailable', 'The database server could not be reached. Please try again in a moment.']
            : ['Something went wrong', 'A database query failed. The error has been logged; please try again or contact support.'];
        ?>
    <!DOCTYPE html>
    <html lang="en"><head><meta charset="UTF-8" /><title><?= htmlspecialchars($problem[0]) ?> — PAILA</title></head>
    <body style="font-family:'Segoe UI',system-ui,sans-serif;max-width:520px;margin:15vh auto;padding:0 20px;color:#111827">
      <h1 style="font-size:20px;color:#b91c1c">⚠ <?= htmlspecialchars($problem[0]) ?></h1>
      <p><?= htmlspecialchars($problem[1]) ?></p>
    </body></html>
    <?php
        exit;
    }
    ?>
    <!DOCTYPE html>
    <html lang="en"><head><meta charset="UTF-8" />
    <title>Database needs updating — PAILA</title>
    <style>
      body{font-family:'Segoe UI',system-ui,sans-serif;background:#f7f8fb;color:#111827;
           display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;}
      .box{max-width:560px;background:#fff;border-radius:16px;padding:36px 32px;
           box-shadow:0 12px 40px rgba(0,0,0,.08);}
      h1{font-size:20px;margin:0 0 12px;color:#b91c1c;}
      p{font-size:14px;line-height:1.6;color:#374151;margin:0 0 14px;}
      ol{font-size:14px;line-height:1.7;color:#374151;padding-left:20px;}
      code{background:#f3f4f6;padding:2px 6px;border-radius:4px;font-size:13px;}
      a{color:#1565c0;font-weight:600;text-decoration:none;}
    </style></head><body>
      <div class="box">
        <h1>⚠ Database needs updating</h1>
        <p>This page uses a column or table that doesn't exist in your
           MySQL database yet — most likely because
           <code>database/database.sql</code> was changed after you
           last imported it.</p>
      <p><strong>Safe fix:</strong> run the additive schema synchronizer. It
         checks what exists first and never drops or recreates existing data.</p>
        <ol>
          <li>Open a terminal in the PAILA project folder.</li>
          <li>Run <code>php database/migrations/2026_12_safe_schema_sync.php</code> to audit.</li>
          <li>If it lists required additions, run <code>php database/migrations/2026_12_safe_schema_sync.php --apply</code>.</li>
          <li>Refresh this page.</li>
        </ol>
        <p>Do not re-import <code>database/database.sql</code> into an
           existing database: it contains destructive reset statements.</p>
      </div>
    </body></html>
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
<title>My Account - PAILA</title>
<link rel="shortcut icon" href="../assets/images/logos/paila.png" type="image/png" />
<!-- Real PAILA stylesheets — needed so the Wishlist section's product
     cards (.product-single-item) render identically to every other
     product card on the site, not a dashboard-only look-alike. -->
<link rel="stylesheet" href="../assets/css/webflow.css" />
<link rel="stylesheet" href="../assets/css/paila-overrides.css?v=20261230" />
<link rel="stylesheet" href="../assets/css/paila-customer-mobile.css?v=20261230" />

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">

<!--
  ============================================================================
  PAILA — UNIFIED CUSTOMER DASHBOARD (polished pass)
  ============================================================================
  WHAT'S NEW IN THIS PASS
  --------------------------
  1. Everything is actually clickable now, not just styled to look clickable:
       - Wishlist heart removes the item; "Move to cart" / "Move All to Cart"
         move items out of the wishlist and bump the cart badge.
       - Saved Addresses: Set as Default / Delete work in place; Edit and
         "+ Add New Address" open a small modal form.
       - Complaints & Support: "+ New Complaint" opens a modal and adds a
         real entry (status "Open") to the top of the list.
       - Account Settings: "Change Password" opens a modal (cosmetic —
         wire the submit handler to your real endpoint).
       - Order Tracking now reflects the SPECIFIC order you clicked
         "View Details" on (steps/state are derived from that order's
         status), instead of always showing the same sample order.
  2. Toast confirmations for every action above (bottom-center, auto-dismiss).
  3. Motion/detail polish: cards lift slightly on hover, sections fade in on
     switch, focus-visible outlines for keyboard users, aria-current on the
     active sidebar item, aria-expanded on the account trigger, Escape closes
     both the modal and the account dropdown.
  4. Mobile: the top bar's wishlist/cart icons (with live badges) now also
     appear in the compact mobile header, so that functionality isn't lost
     on small screens — previously only the hamburger + title showed there.

  INTEGRATION POINTS (search "TODO")
  --------------------------
  - Swap ORDERS / WISHLIST / ADDRESSES / COMPLAINTS for real fetch() calls,
    same pattern as auth/check-session.php. The mutation functions here
    (addAddress, deleteAddress, setDefaultAddress, addComplaint, etc.) are
    where you'd add the matching POST/PUT/DELETE calls to your backend —
    they currently only mutate the in-memory arrays and re-render.
  - renderWishlistCard() is a placeholder card — swap for your real
    product-card component.
  - "Change Password" modal submit is cosmetic — wire it to your real
    change-password endpoint.
-->

<style>
  :root {
    --paila-navy-1: #0f2748;
    --paila-navy-2: #1a3d6e;
    --paila-blue: #1565c0;
    --paila-blue-hover: #0d4d99;
    --paila-bg: #f5f7fa;
    --paila-card-bg: #ffffff;
    --paila-border: #e6e9f0;
    --paila-text: #1f2937;
    --paila-text-muted: #6b7280;
    --paila-amber: #f59e0b;

    --status-open-bg: #ffedd5;   --status-open-fg: #c2410c;
    --status-progress-bg: #dbeafe; --status-progress-fg: #1d4ed8;
    --status-resolved-bg: #dcfce7; --status-resolved-fg: #15803d;
    --status-closed-bg: #f1f5f9;  --status-closed-fg: #64748b;
    --status-delivered-bg: #dcfce7; --status-delivered-fg: #15803d;
    --status-shipped-bg: #dbeafe;   --status-shipped-fg: #1d4ed8;
    --status-out_for_delivery-bg: #ffedd5; --status-out_for_delivery-fg: #c2410c;
    --status-placed-bg: #ffedd5; --status-placed-fg: #c2410c;
    --status-confirmed-bg: #ede9fe; --status-confirmed-fg: #6d28d9;
    --status-assigned-bg: #dbeafe; --status-assigned-fg: #1d4ed8;
    --status-accepted-bg: #dbeafe; --status-accepted-fg: #1d4ed8;
    --status-cancelled-bg: #fee2e2; --status-cancelled-fg: #b91c1c;

    --radius-lg: 14px;
    --radius-md: 10px;
    --radius-sm: 7px;
  }

  * { box-sizing: border-box; }
  body {
    margin: 0;
    font-family: "Inter", "Segoe UI", system-ui, -apple-system, sans-serif;
    background: var(--paila-bg);
    color: var(--paila-text);
  }
  a { color: inherit; }
  button { font-family: inherit; }

  /* ── Accessibility: focus rings for keyboard users ───────────── */
  .pd-nav-item:focus-visible, .pd-tab:focus-visible, .pd-btn:focus-visible,
  .pd-icon-btn:focus-visible, .pd-dd-item:focus-visible,
  .pd-card-product-heart:focus-visible, .pd-toggle:focus-visible,
  .pd-logout:focus-visible, .pd-account-trigger:focus-visible,
  .pd-addr-actions button:focus-visible {
    outline: 2px solid var(--paila-blue);
    outline-offset: 2px;
  }

  /* ── Shell layout ─────────────────────────────────────────── */
  .pd-shell {
    display: grid;
    grid-template-columns: 250px 1fr;
    min-height: 100vh;
  }

  /* ── Sidebar ──────────────────────────────────────────────── */
  .pd-sidebar {
    background: linear-gradient(180deg, var(--paila-navy-1) 0%, var(--paila-navy-2) 100%);
    color: #fff;
    display: flex;
    flex-direction: column;
    padding: 22px 16px;
    position: sticky;
    top: 0;
    height: 100vh;
  }
  .pd-logo { display: flex; align-items: center; padding: 4px 6px 26px 14px; text-decoration: none; }
  .pd-logo img { height: 40px; width: auto; display: block; }

  .pd-nav { flex: 1; display: flex; flex-direction: column; gap: 4px; }
  .pd-nav-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 14px;
    border-radius: var(--radius-md);
    color: rgba(255,255,255,0.82);
    text-decoration: none;
    font-size: 14.5px;
    font-weight: 500;
    cursor: pointer;
    transition: background .15s ease, color .15s ease;
    border: none;
    background: none;
    width: 100%;
    text-align: left;
  }
  .pd-nav-item:hover { background: rgba(255,255,255,0.08); color: #fff; }
  .pd-nav-item.is-active { background: rgba(255,255,255,0.16); color: #fff; font-weight: 700; }
  .pd-nav-item svg { width: 18px; height: 18px; flex-shrink: 0; }

  .pd-nav-divider { height: 1px; background: rgba(255,255,255,0.12); margin: 10px 4px; }

  .pd-logout {
    display: flex; align-items: center; gap: 12px;
    padding: 11px 14px; border-radius: var(--radius-md);
    color: #fca5a5; background: none; border: none;
    font-size: 14.5px; font-weight: 600; cursor: pointer;
  }
  .pd-logout:hover { background: rgba(220, 38, 38, 0.15); }
  .pd-logout svg { width: 18px; height: 18px; }

  /* ── Content column ───────────────────────────────────────── */
  .pd-content-col { display: flex; flex-direction: column; min-width: 0; }

  /* ── Top bar ──────────────────────────────────────────────── */
  .pd-topbar {
    display: flex; align-items: center; gap: 18px;
    padding: 16px 36px; background: #fff;
    border-bottom: 1px solid var(--paila-border);
    position: sticky; top: 0; z-index: 30;
  }
  .pd-search {
    flex: 1; max-width: 520px; display: flex; align-items: center; gap: 8px;
    background: var(--paila-bg); border: 1px solid var(--paila-border);
    border-radius: 999px; padding: 9px 16px; color: var(--paila-text-muted);
  }
  .pd-search svg { width: 16px; height: 16px; flex-shrink: 0; }
  .pd-search input {
    border: none; background: none; outline: none;
    font-size: 13.5px; width: 100%; color: var(--paila-text); font-family: inherit;
  }
  .pd-search input::placeholder { color: #9aa3b2; }

  .pd-topbar-icons { display: flex; align-items: center; gap: 20px; margin-left: auto; }
  .pd-icon-btn {
    position: relative; background: none; border: none; cursor: pointer;
    color: var(--paila-text); display: flex; align-items: center; justify-content: center;
    padding: 4px; border-radius: 8px; transition: background .15s ease;
  }
  .pd-icon-btn:hover { background: var(--paila-bg); }
  .pd-icon-btn svg { width: 21px; height: 21px; }
  .pd-icon-badge {
    position: absolute; top: -5px; right: -7px;
    min-width: 16px; height: 16px; padding: 0 4px;
    border-radius: 999px; background: var(--paila-amber); color: #fff;
    font-size: 10px; font-weight: 700; line-height: 16px; text-align: center;
    box-shadow: 0 0 0 1.5px #fff; transition: transform .15s ease;
  }
  .pd-icon-badge[hidden] { display: none; }
  .pd-icon-badge.pd-bump { animation: pdBump .25s ease; }
  @keyframes pdBump { 0% { transform: scale(1); } 40% { transform: scale(1.35); } 100% { transform: scale(1); } }

  .pd-account-area { position: relative; display: flex; align-items: center; }
  .pd-account-trigger {
    display: flex; align-items: center; gap: 8px;
    color: var(--paila-text); font-size: 14px; font-weight: 600;
    background: none; border: none; cursor: pointer; padding: 0; font-family: inherit;
  }
  .pd-account-avatar {
    width: 30px; height: 30px; border-radius: 50%; object-fit: cover; flex-shrink: 0;
    background: #dbe4f3; border: 1.5px solid var(--paila-border);
    display: flex; align-items: center; justify-content: center;
    color: var(--paila-navy-1); font-weight: 800; font-size: 12.5px;
  }
  .pd-account-chevron { width: 10px; height: 10px; transition: transform .2s ease; flex-shrink: 0; color: var(--paila-text-muted); }
  .pd-account-area.is-open .pd-account-chevron { transform: rotate(180deg); }

  .pd-account-dropdown {
    position: absolute; top: calc(100% + 14px); right: 0; width: 268px;
    background: #fff; border-radius: 14px;
    box-shadow: 0 18px 48px rgba(15, 23, 42, 0.18);
    padding: 8px 0; z-index: 60;
    opacity: 0; visibility: hidden; transform: translateY(-8px) scale(.98);
    transform-origin: top right;
    transition: opacity .18s ease, transform .18s cubic-bezier(0.22,1,0.36,1), visibility .18s;
  }
  .pd-account-area.is-open .pd-account-dropdown { opacity: 1; visibility: visible; transform: translateY(0) scale(1); }
  .pd-dd-header { display: flex; align-items: center; gap: 12px; padding: 14px 18px 12px; }
  .pd-dd-avatar { width: 44px; height: 44px; border-radius: 50%; flex-shrink: 0; background: #dbe4f3; display:flex;align-items:center;justify-content:center;color:var(--paila-navy-1);font-weight:800; }
  .pd-dd-name { font-size: 14px; font-weight: 700; color: #111827; line-height: 1.3; }
  .pd-dd-email { font-size: 12px; color: #6b7280; line-height: 1.3; margin-top: 1px; }
  .pd-dd-divider { height: 1px; background: #eef0f4; margin: 6px 0; }
  .pd-dd-item {
    display: flex; align-items: center; gap: 12px; padding: 10px 18px;
    font-size: 13.5px; font-weight: 500; color: #1f2937; text-decoration: none;
    cursor: pointer; border: none; background: none; width: 100%; text-align: left;
    transition: background .15s ease;
  }
  .pd-dd-item:hover { background: #f5f7fb; }
  .pd-dd-item svg { width: 17px; height: 17px; flex-shrink: 0; color: #4b5563; }
  .pd-dd-item.pd-dd-logout { color: #dc2626; }
  .pd-dd-item.pd-dd-logout svg { color: #dc2626; }
  .pd-dd-item.pd-dd-logout:hover { background: #fef2f2; }

  /* ── Mobile top bar ───────────────────────────────────────── */
  .pd-mobile-bar {
    display: none; align-items: center; gap: 10px;
    padding: 12px 14px; background: var(--paila-navy-1); color: #fff;
    position: sticky; top: 0; z-index: 40;
  }
  .pd-mobile-bar > button { background: none; border: none; color: #fff; cursor: pointer; display: flex; align-items: center; }
  .pd-mobile-bar .pd-mobile-title { font-weight: 700; font-size: 14.5px; }
  .pd-mobile-icons { display: flex; align-items: center; gap: 12px; margin-left: auto; }
  .pd-mobile-icons .pd-icon-btn { color: #fff; padding: 4px; }
  .pd-mobile-icons .pd-icon-btn:hover { background: rgba(255,255,255,0.1); }
  .pd-mobile-icons .pd-icon-btn svg { width: 19px; height: 19px; }

  .pd-scrim { display: none; position: fixed; inset: 0; background: rgba(15,23,42,0.45); z-index: 45; }

  /* ── Main content ─────────────────────────────────────────── */
  .pd-main { padding: 32px 36px; max-width: 1180px; }
  .pd-header-row {
    display: flex; align-items: baseline; justify-content: space-between;
    margin-bottom: 22px; flex-wrap: wrap; gap: 10px;
  }
  .pd-title { font-size: 24px; font-weight: 800; margin: 0; }
  .pd-subtle { color: var(--paila-text-muted); font-size: 13.5px; }

  .pd-btn {
    display: inline-flex; align-items: center; gap: 6px;
    background: var(--paila-blue); color: #fff; border: none;
    padding: 9px 16px; border-radius: var(--radius-sm);
    font-size: 13.5px; font-weight: 600; cursor: pointer;
    text-decoration: none; transition: background .15s ease, transform .1s ease;
  }
  .pd-btn:hover { background: var(--paila-blue-hover); }
  .pd-btn:active { transform: scale(.97); }
  .pd-btn:disabled { opacity: .45; cursor: not-allowed; transform: none; }
  .pd-btn:disabled:hover { background: var(--paila-blue); }
  .pd-btn-outline { background: #fff; color: var(--paila-blue); border: 1.5px solid var(--paila-blue); }
  .pd-btn-outline:hover { background: #eff6ff; }
  .pd-btn-cancel { background: #fff; color: var(--paila-text-muted); border: 1.5px solid var(--paila-border); }
  .pd-btn-cancel:hover { background: var(--paila-bg); }

  .pd-tabs {
    display: flex; gap: 6px; margin-bottom: 20px; border-bottom: 1px solid var(--paila-border);
    overflow-x: auto;
  }
  .pd-tab {
    padding: 9px 4px; margin-right: 20px;
    font-size: 13.5px; font-weight: 600; color: var(--paila-text-muted);
    background: none; border: none; border-bottom: 2px solid transparent;
    cursor: pointer; white-space: nowrap;
  }
  .pd-tab.is-active { color: var(--paila-blue); border-bottom-color: var(--paila-blue); }

  .pd-card {
    background: var(--paila-card-bg); border: 1px solid var(--paila-border);
    border-radius: var(--radius-lg); padding: 18px 20px; margin-bottom: 14px;
    transition: box-shadow .15s ease;
  }
  .pd-card.pd-order-row:hover, .pd-card.pd-cmp-row:hover { box-shadow: 0 6px 18px rgba(15,23,42,0.07); }
  .pd-addr-grid .pd-card:hover { box-shadow: 0 6px 18px rgba(15,23,42,0.07); }

  .pd-status { display: inline-flex; align-items: center; padding: 4px 11px; border-radius: 999px; font-size: 12px; font-weight: 700; }

  .pd-empty {
    grid-column: 1 / -1; text-align: center; padding: 64px 20px;
    color: var(--paila-text-muted); border: 1.5px dashed var(--paila-border); border-radius: var(--radius-lg);
  }
  .pd-empty svg { width: 40px; height: 40px; margin-bottom: 12px; color: #c7cedb; }
  .pd-empty-title { font-weight: 700; color: var(--paila-text); font-size: 14.5px; margin-bottom: 4px; }
  .pd-empty-desc { font-size: 13px; max-width: 360px; margin: 0 auto; line-height: 1.5; }

  .pd-section { display: none; }
  .pd-section.is-active { display: block; animation: pdFadeIn .18s ease; }
  @keyframes pdFadeIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }

  /* ── My Orders ────────────────────────────────────────────── */
  .pd-order-thumb {
    width: 56px; height: 56px; border-radius: var(--radius-sm);
    background: #f1f5f9; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; color: #94a3b8;
  }
  .pd-order-info { min-width: 0; }
  .pd-order-id { font-weight: 700; font-size: 14.5px; white-space: nowrap; }
  .pd-order-meta { color: var(--paila-text-muted); font-size: 12.5px; margin-top: 2px; overflow-wrap: anywhere; }
  .pd-order-total { font-weight: 700; font-size: 14px; }
  /* Fixed side columns so every row lines up, with or without a Cancel button. */
  #ordersList { container-type: inline-size; }
  .pd-order-row { display: grid; align-items: center; gap: 12px 16px;
    grid-template-columns: 56px minmax(0, 1fr) 180px 130px 292px;
    grid-template-areas: "thumb info total status btn"; }
  .pd-order-row .pd-order-thumb { grid-area: thumb; }
  .pd-order-info { grid-area: info; }
  .pd-order-total { grid-area: total; }
  .pd-order-status { grid-area: status; }
  .pd-order-actions { display: flex; gap: 8px; grid-area: btn; justify-content: flex-end; }
  .pd-order-actions .pd-btn { width: 142px; min-height: 42px; justify-content: center; white-space: nowrap; }
  @container (max-width: 880px) {
    .pd-order-row { grid-template-columns: 56px minmax(0, 1fr) auto;
      grid-template-areas: "thumb info total" "status status btn"; }
    .pd-order-total { text-align: right; }
    .pd-order-status { justify-self: start; }
  }
  @container (max-width: 480px) {
    .pd-order-row { grid-template-areas: "thumb info info" "status status total" "btn btn btn"; }
    .pd-order-actions .pd-btn { flex: 1; width: auto; min-height: 44px; }
  }

  /* ── Order Tracking ───────────────────────────────────────── */
  .pd-track-grid { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr); gap: 14px; align-items: stretch; }
  .pd-track-grid > .pd-card { margin: 0; padding: 20px; border-radius: 16px; }
  [data-section="tracking"] .pd-title { font-size: 32px; color: var(--paila-text); }
  .pt-city { display: flex; align-items: center; gap: 8px; margin-right: 18px; font-weight: 700; font-size: 14px; color: var(--paila-text); text-decoration: none; white-space: nowrap; }
  .pt-city > svg:first-child { color: var(--paila-blue); }
  .pd-topbar-icons .paila-deliver-to-panel { z-index: 60; }
  .pd-sidebar { background-image: url("../assets/images/misc/sidebar-mountains.jpg"), linear-gradient(var(--paila-navy-1), var(--paila-navy-1)) !important; background-repeat: no-repeat !important; background-position: left bottom 80px, 0 0 !important; background-size: 100% auto, auto !important; }
  [data-section="tracking"] .pd-title { line-height: 1.2; margin: 0; }
  [data-section="tracking"] .pd-subtle { margin-top: 6px; font-size: 15px; }
  .pd-main:has([data-section="tracking"].is-active) { max-width: none; }
  .pt-title > b { font-size: 23px; }
  .pt-back { display: inline-block; margin-bottom: 12px; padding: 7px 16px; border: 1px solid #d6e2ff; border-radius: 999px; background: #fff; font-size: 13px; font-weight: 600; color: var(--paila-blue); text-decoration: none; }
  .pt-head { display: flex; flex-wrap: wrap; align-items: center; gap: 18px; padding-bottom: 18px; margin-bottom: 18px; border-bottom: 1px solid var(--paila-border); }
  .pt-head .pd-order-thumb { width: 88px; height: 82px; background: #eef3ff; border-radius: 10px; }
  .pt-title { flex: 1; min-width: 170px; font-size: 20px; }
  .pt-title .pd-order-meta { font-size: 14px; margin-top: 6px; }
  .pt-updated { display: flex; gap: 12px; background: #eef3ff; border-radius: 12px; padding: 12px 18px; font-size: 13px; }
  .pt-updated svg { width: 24px; height: 24px; color: var(--paila-blue); }
  .pt-updated b { display: block; font-size: 17px; }
  .pt-updated small, .pt-rider small { display: block; color: var(--paila-text-muted); font-size: 12.5px; }
  .pd-track-steps { list-style: none; margin: 0; padding: 0; }
  .pd-track-step { display: flex; align-items: center; gap: 18px; min-height: 58px; padding: 6px 10px; position: relative; border-radius: 10px; }
  .pd-track-step::before { content: ""; position: absolute; left: 29px; top: 50%; height: 100%; width: 3px; background: #dbe0ea; }
  .pd-track-step:last-child::before { display: none; }
  .pd-track-dot { width: 40px; height: 40px; border-radius: 50%; flex-shrink: 0; display: flex; align-items: center; justify-content: center; background: #dbe0ea; color: #fff; z-index: 1; }
  .pd-track-dot svg { width: 20px; height: 20px; }
  .pd-track-step.is-done .pd-track-dot, .pd-track-step.is-done::before { background: #27ae60; }
  .pd-track-step.is-current { background: #eef3ff; }
  .pd-track-step.is-current .pd-track-dot { background: #ff8a14; }
  .pd-track-step.is-cancelled { background: #fff1f3; }
  .pd-track-step.is-cancelled .pd-track-dot { background: #e11d48; }
  .pt-step { flex: 1; min-width: 0; }
  .pd-track-step-title { font-weight: 700; font-size: 15px; }
  .pd-track-step-time { font-size: 13px; color: var(--paila-text-muted); margin-top: 2px; }
  .pt-pill { padding: 6px 14px; border-radius: 999px; font-size: 12.5px; font-weight: 600; white-space: nowrap; background: #ffedd9; color: #c2570c; }
  .pt-pill::before { content: "\25CF"; margin-right: 8px; }
  .pd-track-step.is-done .pt-pill { background: #dcfce7; color: #15803d; }
  .pd-track-step.is-cancelled .pt-pill { background: #ffe4e8; color: #be123c; }
  .pt-cancel-order { display: flex; width: 100%; justify-content: center; margin-top: 16px; min-height: 46px; }
  .pd-track-step.is-new .pd-track-dot, .pd-track-step.is-new::before { background: var(--paila-blue); }
  .pd-track-step.is-new::before { height: 50%; }
  .pd-track-step.is-new .pt-pill { background: #eef3ff; color: var(--paila-blue); }
  .pt-cancel-order svg, .pt-map svg { width: 16px; height: 16px; }
  .pt-art { display: block; width: 100%; height: auto; border-radius: 10px; margin-bottom: 20px; }
  .pt-side h4 { margin: 0 0 16px; font-size: 20px; }
  .pt-addr, .pt-note { display: flex; gap: 14px; }
  .pt-addr > svg { width: 28px; height: 28px; flex-shrink: 0; }
  .pt-addr p { margin: 6px 0 16px; font-size: 14px; line-height: 1.6; color: var(--paila-text-muted); overflow-wrap: anywhere; }
  .pt-note { background: #eef3ff; border-radius: 10px; padding: 16px; font-size: 13.5px; }
  .pt-note > svg { width: 26px; height: 26px; flex-shrink: 0; color: var(--paila-blue); }
  .pt-note span { display: block; color: var(--paila-text-muted); }
  .pt-rider { display: flex; align-items: center; gap: 16px; border-top: 1px solid var(--paila-border); padding-top: 16px; }
  .pt-rider b { display: block; font-size: 15px; }
  .pt-avatar { width: 56px; height: 56px; border-radius: 50%; overflow: hidden; background: #dbe7ff; display: flex; align-items: center; justify-content: center; font-weight: 700; }
  .pt-avatar img { width: 100%; height: 100%; object-fit: cover; }
  .pt-avatar svg { width: 26px; height: 26px; color: var(--paila-blue); }
  .pd-track-grid > .pt-side { align-self: start; } /* card ends at its content, no empty space below */
  /* Navy runs the full page height even when the sticky sidebar stops short. */
  @media (min-width: 721px) { .pd-shell { background: linear-gradient(90deg, var(--paila-navy-1) 250px, transparent 250px); } }
  @media (min-width: 721px) and (max-width: 1024px) { .pd-shell { background: linear-gradient(90deg, var(--paila-navy-1) 210px, transparent 210px); } }
  .pt-map { width: 100%; justify-content: center; margin-top: 16px; min-height: 46px; }
  .pt-score { margin-left: auto; font-weight: 700; font-size: 15px; white-space: nowrap; }
  .pt-score i { font-style: normal; color: var(--paila-amber); font-size: 18px; }

  /* One font across the dashboard; shared stylesheets set Eina on some elements. */
  body, body * { font-family: "Inter", "Segoe UI", system-ui, sans-serif !important; }

  /* ── Rate your rider ──────────────────────────────────────── */
  #riderRate { text-align: center; }
  #riderRate h3 { font-size: 24px; margin: 0 0 8px; }
  #riderRate .pd-subtle { font-size: 15px; margin: 0; }
  .rr-art { width: 104px; height: 104px; margin: 0 auto 14px; border-radius: 50%; background: #e8f0ff url("../assets/images/misc/delivery-rider.jpg") center / auto 100px no-repeat; }
  .rr-who { font-size: 12.5px; color: var(--paila-text-muted); margin: 6px 0 14px; }
  .rr-stars button { border: 0; background: none; cursor: pointer; padding: 0 5px; font-size: 42px; line-height: 1.1; color: #d9deea; }
  .rr-stars button.is-on { color: #ffa914; }
  .rr-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 22px; }
  .rr-actions .pd-btn { justify-content: center; min-height: 48px; }
  .rr-send { background: var(--paila-blue); color: #fff; border-color: var(--paila-blue); }
  .rr-send:disabled { opacity: .5; cursor: default; }

  /* ── Wishlist ─────────────────────────────────────────────── */
  .pd-wishlist-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 20px; }
  .pd-card-product {
    border: 1px solid var(--paila-border); border-radius: var(--radius-md);
    overflow: hidden; background: #fff; transition: box-shadow .15s ease, transform .15s ease;
  }
  .pd-card-product:hover { box-shadow: 0 10px 24px rgba(15,23,42,0.09); transform: translateY(-2px); }
  .pd-card-product-img {
    height: 130px; background: #f1f5f9;
    display: flex; align-items: center; justify-content: center; color: #cbd5e1; position: relative;
  }
  .pd-card-product-heart {
    position: absolute; top: 8px; right: 8px;
    width: 26px; height: 26px; border-radius: 50%;
    background: #fff; display: flex; align-items: center; justify-content: center;
    color: #dc2626; border: none; cursor: pointer; transition: transform .1s ease;
  }
  .pd-card-product-heart:hover { transform: scale(1.1); }
  .pd-card-product-body { padding: 10px 12px 12px; }
  .pd-card-product-name { font-size: 13px; font-weight: 600; line-height: 1.3; margin: 0 0 4px; }
  .pd-card-product-price { font-size: 13.5px; font-weight: 700; margin-bottom: 8px; }
  /* .product-price is 800 !important site-wide (matches homepage cards);
     toned down specifically in this grid per feedback that it read too
     heavy here. */
  #wishlistGrid .product-price { font-weight: 600 !important; }
  .pd-card-product-actions { display: flex; gap: 6px; }
  .pd-card-product-actions .pd-btn { flex: 1; justify-content: center; padding: 7px 8px; font-size: 12px; }

  /* ── Saved Addresses ──────────────────────────────────────── */
  .pd-addr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px; }
  .pd-addr-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
  .pd-addr-type { font-weight: 700; font-size: 14px; }
  .pd-addr-default { font-size: 11px; font-weight: 700; color: #15803d; background: #dcfce7; padding: 2px 9px; border-radius: 999px; }
  .pd-addr-body { font-size: 13px; color: var(--paila-text-muted); line-height: 1.6; margin-bottom: 12px; }
  .pd-addr-actions { display: flex; gap: 14px; font-size: 12.5px; font-weight: 600; }
  .pd-addr-actions button { background: none; border: none; cursor: pointer; padding: 0; color: var(--paila-blue); display: flex; gap: 4px; align-items: center; }
  .pd-addr-actions button.danger { color: #dc2626; }

  /* ── Complaints & Support ─────────────────────────────────── */
  .pd-cmp-row { display: flex; align-items: center; gap: 16px; }
  .pd-cmp-id { font-weight: 700; font-size: 13.5px; width: 90px; flex-shrink: 0; }
  .pd-cmp-date { color: var(--paila-text-muted); font-size: 12.5px; width: 100px; flex-shrink: 0; }
  .pd-cmp-issue { flex: 1; font-size: 13.5px; }

  /* ── Account Settings ─────────────────────────────────────── */
  .pd-settings-block { display: flex; align-items: center; justify-content: space-between; padding: 14px 0; border-bottom: 1px solid var(--paila-border); }
  .pd-settings-block:last-child { border-bottom: none; }
  .pd-settings-label { font-weight: 700; font-size: 14px; }
  .pd-settings-desc { font-size: 12.5px; color: var(--paila-text-muted); margin-top: 2px; }
  .pd-toggle {
    width: 42px; height: 24px; border-radius: 999px; background: #cbd5e1;
    position: relative; border: none; cursor: pointer; flex-shrink: 0;
    transition: background .15s ease;
  }
  .pd-toggle::after {
    content: ""; position: absolute; top: 3px; left: 3px;
    width: 18px; height: 18px; border-radius: 50%; background: #fff;
    transition: transform .15s ease;
  }
  .pd-toggle.is-on { background: var(--paila-blue); }
  .pd-toggle.is-on::after { transform: translateX(18px); }

  /* ── Modal ────────────────────────────────────────────────── */
  .pd-modal-scrim {
    display: none; position: fixed; inset: 0; background: rgba(15,23,42,.5);
    z-index: 9000; align-items: center; justify-content: center; padding: 20px;
  }
  .pd-modal-scrim.is-open { display: flex; }
  .pd-modal {
    background: #fff; border-radius: 16px; width: 100%; max-width: 420px;
    padding: 24px; box-shadow: 0 30px 60px rgba(0,0,0,.25);
    max-height: 90vh; overflow-y: auto;
  }
  .pd-modal h3 { margin: 0 0 4px; font-size: 17px; font-weight: 800; }
  .pd-modal .pd-subtle { margin: 0 0 18px; }
  .pd-field { margin-bottom: 14px; }
  .pd-field label { display: block; font-size: 12.5px; font-weight: 600; margin-bottom: 5px; color: var(--paila-text-muted); }
  .pd-field input, .pd-field select, .pd-field textarea {
    width: 100%; border: 1px solid var(--paila-border); border-radius: 8px; padding: 9px 12px;
    font-size: 13.5px; font-family: inherit; color: var(--paila-text);
  }
  .pd-field input:focus, .pd-field select:focus, .pd-field textarea:focus {
    outline: 2px solid var(--paila-blue); outline-offset: 1px;
  }
  .pd-field textarea { resize: vertical; min-height: 70px; }
  .pd-modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 18px; }
  .pd-modal.pd-modal-wide { max-width: 520px; padding: 30px 30px 26px; }
  .pd-modal-wide h3 { font-size: 20px; }
  .pd-modal-wide .pd-subtle { margin-bottom: 22px; }
  .pd-modal-wide .pd-field { margin-bottom: 16px; }
  .pd-modal-wide .pd-field input, .pd-modal-wide .pd-field select { padding: 11px 13px; font-size: 14px; border-radius: 10px; background: #fff; }
  .pd-modal-wide .pd-modal-actions .pd-btn { padding: 11px 22px; }
  .pd-field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
  .pd-field .pd-opt { font-weight: 500; opacity: .7; }
  @media (max-width: 520px) { .pd-field-row { grid-template-columns: 1fr; gap: 0; } .pd-modal.pd-modal-wide { padding: 24px 20px; } }

  /* ── Cancel order dialog ─────────────────────────────────── */
  .pd-modal.pd-modal-cancel { max-width: 460px; padding: 24px 32px; position: relative; }
  .pc-x { position: absolute; top: 16px; right: 16px; width: 40px; height: 40px; border: 0; background: none; font-size: 28px; line-height: 1; cursor: pointer; color: var(--paila-text); }
  .pc-ico { width: 72px; height: 72px; margin: 0 auto 16px; border-radius: 50%; background: #ffe4e8; color: #e11d48; display: flex; align-items: center; justify-content: center; }
  .pd-modal-cancel h3 { text-align: center; font-size: 22px; }
  .pd-modal-cancel .pd-subtle { text-align: center; }
  .pc-label { display: block; font-size: 14px; font-weight: 700; margin: 0 0 8px; }
  .pc-label b { color: #e11d48; }
  .pc-select { position: relative; margin-bottom: 18px; }
  .pc-select summary { display: flex; align-items: center; gap: 12px; min-height: 48px; padding: 0 16px; border: 1.5px solid var(--paila-border); border-radius: 10px; list-style: none; cursor: pointer; font-size: 14px; color: var(--paila-text-muted); }
  .pc-select summary::-webkit-details-marker { display: none; }
  .pc-select summary::after { content: ""; margin-left: auto; width: 8px; height: 8px; border: solid var(--paila-text); border-width: 0 2px 2px 0; transform: rotate(45deg); }
  .pc-select[open] summary, .pc-select summary:focus-visible { border-color: var(--paila-blue); outline: 2px solid #bfd3ff; }
  .pc-select.has-value summary { color: var(--paila-text); }
  /* Floats over the fields below, so opening it never resizes or moves the dialog. */
  .pc-list { position: absolute; top: calc(100% + 4px); left: 0; right: 0; z-index: 2; padding: 4px; background: #fff; border: 1px solid var(--paila-border); border-radius: 10px; box-shadow: 0 12px 28px rgba(13,27,76,.16); transform-origin: top; transition: opacity .15s ease-out, transform .15s ease-out; }
  @starting-style { .pc-select[open] .pc-list { opacity: 0; transform: scale(.97); } }
  .pd-field .pc-list label, .pc-list label { display: flex; align-items: center; min-height: 36px; margin: 0; padding: 0 16px; border-radius: 7px; font-size: 14px; font-weight: 500; color: var(--paila-text); cursor: pointer; }
  .pc-list input { position: absolute; opacity: 0; width: 1px; height: 1px; }
  .pc-list label:hover, .pc-list label:focus-within, .pc-list label:has(:checked) { background: #dbe7ff; }
  /* ── Address form city list ───────────────────────────────── */
  .pa-label { display: block; font-size: 12.5px; font-weight: 600; margin-bottom: 5px; color: var(--paila-text-muted); }
  .pa-req { color: #e11d48; }
  .pa-city { margin: 0; }
  .pa-city summary { min-height: 46px; border-width: 1px; color: var(--paila-text); }
  .pa-city summary::after { content: "\25BC"; width: auto; height: auto; border: 0; transform: none; font-size: 9px; color: var(--paila-blue); }
  .pa-city[open] summary::after { content: "\25B2"; }
  .pa-city .pc-list { padding: 6px; border-radius: 14px; z-index: 5; }
  .pd-field .pa-city .pc-list label { min-height: 44px; padding: 0 12px; font-size: 14px; color: var(--paila-text); }
  .pd-field .pa-city .pc-list label:has(:checked) { background: #eaf2ff; color: var(--paila-blue); font-weight: 700; }
  .pa-city .pc-list label:has(:checked)::after { content: "\2713"; margin-left: auto; }
  @media (min-height: 720px) and (min-width: 521px) { .pd-modal.pd-modal-wide { overflow: visible; } }
  @media (max-width: 520px) {
    .pd-modal-scrim:has(#addressForm) { align-items: flex-end; padding: 0; }
    .pd-modal.pd-modal-wide { max-width: none; border-radius: 22px 22px 0 0; }
    .pd-modal-wide .pd-modal-actions .pd-btn { flex: 1; justify-content: center; }
  }
  /* Tall screens: never clip or scroll for the list. Short screens keep scrolling. */
  @media (min-height: 660px) { .pd-modal.pd-modal-cancel { overflow: visible; } }
  .pd-modal-cancel textarea { height: 136px; }
  .pd-modal-cancel .pd-modal-actions .pd-btn { flex: 1; justify-content: center; min-height: 48px; }
  @media (max-width: 520px) { .pd-modal.pd-modal-cancel { padding: 24px 20px calc(20px + env(safe-area-inset-bottom, 0px)); } }
  @media (prefers-reduced-motion: reduce) { .pc-list { transition: opacity .15s ease; transform: none; } }
  html { scrollbar-gutter: stable; }

  :root { --pt-top: 84px; }  /* PailaToast sits just below the sticky topbar */
  /* ── Toasts ───────────────────────────────────────────────── */
  .pd-toast-wrap {
    position: fixed; bottom: 24px; left: 50%; transform: translateX(-50%);
    z-index: 100; display: flex; flex-direction: column; gap: 8px; align-items: center;
    pointer-events: none;
  }
  .pd-toast {
    background: #111827; color: #fff; font-size: 13px; font-weight: 600;
    padding: 10px 18px; border-radius: 999px; box-shadow: 0 10px 30px rgba(0,0,0,.25);
    display: flex; align-items: center; gap: 8px; white-space: nowrap;
    animation: pdToastIn .18s ease, pdToastOut .18s ease 2.4s forwards;
  }
  .pd-toast svg { width: 14px; height: 14px; flex-shrink: 0; color: #4ade80; }
  .pd-order-thumb img { width: 100%; height: 100%; object-fit: cover; border-radius: inherit; }
  .pd-btn-danger { background: #e11d48; color: #fff; }
  .pd-btn:active { transform: scale(.97); }
  .pd-btn:disabled { opacity: .6; cursor: wait; }
  .pd-line { display: flex; gap: 12px; align-items: center; margin-bottom: 10px; }
  .pd-line .pd-order-thumb { width: 44px; height: 44px; flex-shrink: 0; }
  .pd-pw { display: flex; gap: 6px; } .pd-eye { min-width: 44px; border: 1px solid var(--paila-border); border-radius: 8px; background: #fff; cursor: pointer; }
  .pd-eye[aria-pressed="true"] { background: #dbeafe; }
  .pd-modal { transition: opacity .2s ease, transform .2s cubic-bezier(.23,1,.32,1); }
  @starting-style { .pd-modal-scrim.is-open .pd-modal { opacity: 0; transform: scale(.96); } }
  @media (prefers-reduced-motion: reduce) { .pd-modal { transition: opacity .2s ease; } }
  select { min-height: 40px; border-radius: 8px; }
  @media (max-width: 720px) {
    .pd-modal-scrim { align-items: flex-end; padding: 0; }
    .pd-modal, .pd-modal.pd-modal-wide { max-width: none; max-height: 90dvh; border-radius: 16px 16px 0 0; padding-bottom: calc(20px + env(safe-area-inset-bottom, 0px)); }
    .pd-btn, .pd-addr-actions button, .pd-dd-item { min-height: 44px; }
  }
  @media (pointer: coarse) { input, textarea, select { font-size: 16px !important; } button, a { touch-action: manipulation; -webkit-tap-highlight-color: transparent; } }
  .pd-mobile-bar { padding-top: max(12px, env(safe-area-inset-top, 0px)); }
  /* Reference-image theme */
  :root { --paila-navy-1: #0a1f52; --paila-navy-2: #123078; --paila-blue: #0b5cff; --paila-blue-hover: #0849d1; --paila-bg: #eef3ff; --paila-text: #0d1b4c; }
  .pd-nav-item { min-height: 48px; }
  .pd-nav-item.is-active { background: var(--paila-blue); box-shadow: 0 6px 16px rgba(11,92,255,.35); }
  .pd-logout { color: #fff; }
  .pd-card { border-radius: 14px; box-shadow: 0 4px 18px rgba(13,27,76,.06); }
  .pd-panel-head { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 16px; }
  .pd-panel-head > div { flex: 1; min-width: 180px; } .pd-panel-head h1, .pd-panel-head p { margin: 0; }
  .pd-panel-head h1 { font-size: 20px; } .pd-panel-head p { font-size: 13px; color: var(--paila-text-muted); }
  .pd-panel-ico svg { width: 32px; height: 32px; color: var(--paila-blue); }
  .pd-panel-head .pd-btn { border-radius: 999px; }
  .pd-panel-head .pd-btn-soft { background: #fff; color: var(--paila-blue); border: 1.5px solid #b9ccff; }
  .pd-addr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 290px), 1fr)); gap: 16px; }
  .pd-card.pd-addr { position: relative; padding: 0; display: flex; flex-direction: column; margin: 0; }
  .pd-addr .pd-addr-default { position: absolute; top: -9px; right: 16px; background: var(--paila-blue); color: #fff; border-radius: 999px; padding: 3px 12px; font-size: 12px; font-weight: 700; }
  .pd-addr-main { display: flex; gap: 14px; padding: 22px 18px 16px; flex: 1; font-size: 14px; line-height: 1.6; overflow-wrap: anywhere; }
  .pd-addr-ico svg { width: 28px; height: 28px; color: var(--paila-blue); }
  .pd-addr-name { font-weight: 800; } .pd-addr-name small { color: var(--paila-text-muted); font-weight: 500; }
  .pd-addr .pd-addr-actions { border-top: 1px solid var(--paila-border); background: #f7f9ff; justify-content: space-around; flex-wrap: wrap; gap: 4px; padding: 4px 8px; border-radius: 0 0 14px 14px; }
  .pd-addr .pd-addr-actions button { min-height: 44px; align-items: center; }
  .pd-addr-actions button:disabled { color: var(--paila-text-muted); cursor: default; }
  .pd-addr-actions svg { width: 14px; height: 14px; }
  .pd-cmp { background: #fff; border: 1px solid var(--paila-border); border-radius: 14px; margin-bottom: 12px; }
  .pd-cmp summary { display: flex; align-items: center; gap: 12px; padding: 14px 16px; cursor: pointer; list-style: none; }
  .pd-cmp summary::-webkit-details-marker { display: none; }
  .pd-cmp .pd-order-thumb { width: 52px; height: 52px; flex-shrink: 0; background: #eef3ff; border-radius: 10px; }
  .pd-cmp-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
  .pd-cmp-chev { width: 8px; height: 8px; border: solid var(--paila-blue); border-width: 0 2px 2px 0; transform: rotate(45deg); flex-shrink: 0; }
  .pd-cmp[open] .pd-cmp-chev { transform: rotate(225deg); }
  .pd-cmp-body { padding: 0 16px 14px 80px; font-size: 13.5px; line-height: 1.6; overflow-wrap: anywhere; }
  @media (max-width: 520px) { .pd-cmp-body { padding-left: 16px; } .pd-panel-head .pd-btn { width: 100%; justify-content: center; min-height: 44px; } }
  .pd-modal p { font-size: 13.5px; line-height: 1.6; }
  @media (max-width: 720px) {
    .pd-sidebar { z-index: 1100 !important; height: 100dvh !important; overflow-y: auto; }
    .pd-scrim.is-open { z-index: 1050 !important; }
  }
  @keyframes pdToastIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
  @keyframes pdToastOut { to { opacity: 0; transform: translateY(8px); } }

  /* ── Responsive ───────────────────────────────────────────── */
  @media (max-width: 1024px) {
    .pd-shell { grid-template-columns: 210px 1fr; }
    .pd-main { padding: 26px; }
    .pd-topbar { padding: 14px 26px; }
    .pd-track-grid { grid-template-columns: 1fr; }
  }

  @media (max-width: 720px) {
    .pd-shell { grid-template-columns: 1fr; }
    .pd-mobile-bar { display: flex; }
    .pd-topbar { display: none; }
    .pd-sidebar {
      position: fixed; left: 0; top: 0; height: 100vh; width: 260px;
      transform: translateX(-100%); transition: transform .22s ease; z-index: 50;
    }
    .pd-sidebar.is-open { transform: translateX(0); }
    .pd-scrim.is-open { display: block; }
    .pd-main { padding: 20px 16px 60px; }
    .pd-wishlist-grid { grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); }
  }
</style>
<script>
  window.PAILA_DATA = <?= json_encode($dashboardData, JSON_UNESCAPED_SLASHES) ?>;
</script>
</head>
<body>

<!-- Mobile top bar (shown < 720px) -->
<div class="pd-mobile-bar">
  <button id="pdDrawerOpen" aria-label="Open account menu">
    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
  </button>
  <span class="pd-mobile-title" id="pdMobileTitle">My Orders</span>

  <div class="pd-mobile-icons">
    <button class="pd-icon-btn" id="mobileWishlistBtn" title="Wishlist" aria-label="Wishlist">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.8 1-1a5.5 5.5 0 0 0 0-7.6Z"/></svg>
      <span class="pd-icon-badge" id="topbarWishlistBadgeM">0</span>
    </button>
    <button class="pd-icon-btn" id="mobileCartBtn" title="Cart" aria-label="Cart">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
      <span class="pd-icon-badge" id="topbarCartBadgeM">3</span>
    </button>
  </div>
</div>

<div class="pd-scrim" id="pdScrim"></div>

<div class="pd-shell">

  <!-- ══ SIDEBAR ══ -->
  <aside class="pd-sidebar" id="pdSidebar">
    <a class="pd-logo" href="../index.html" aria-label="PAILA home">
      <img src="../assets/images/logos/paila-cropped.png" alt="PAILA" />
    </a>

    <nav class="pd-nav" id="pdNav">
      <a class="pd-nav-item" data-section="orders" href="#orders">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/></svg>
        <span>My Orders</span>
      </a>
      <a class="pd-nav-item" data-section="tracking" href="#tracking">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M12 2v4M12 18v4M22 12h-4M6 12H2M19 5l-2.8 2.8M7.8 16.2 5 19M19 19l-2.8-2.8M7.8 7.8 5 5"/></svg>
        <span>Order Tracking</span>
      </a>
      <a class="pd-nav-item" data-section="wishlist" href="#wishlist">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.8 1-1a5.5 5.5 0 0 0 0-7.6Z"/></svg>
        <span>Wishlist</span>
      </a>
      <a class="pd-nav-item" data-section="addresses" href="#addresses">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
        <span>Saved Addresses</span>
      </a>
      <a class="pd-nav-item" data-section="support" href="#support">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3ZM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3Z"/></svg>
        <span>Complaints &amp; Support</span>
      </a>
      <div class="pd-nav-divider"></div>
      <a class="pd-nav-item" data-section="settings" href="#settings">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg>
        <span>Account Settings</span>
      </a>
    </nav>

    <button class="pd-logout" id="pdLogout">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
      <span>Logout</span>
    </button>
  </aside>

  <div class="pd-content-col">

    <!-- ══ TOP BAR ══ -->
    <div class="pd-topbar">
      <div class="pd-search">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
        <input type="text" placeholder="Search for products, brands and more..." />
      </div>

      <div class="pd-topbar-icons">
        <div class="paila-deliver-to">
          <a href="#" class="paila-deliver-to-trigger pt-city" aria-haspopup="true" aria-expanded="false">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-7.5 7-12a7 7 0 1 0-14 0c0 4.5 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg>
            <span class="paila-deliver-to-name">Kathmandu</span>
            <svg class="paila-deliver-to-chevron" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
          </a>
          <div class="paila-deliver-to-panel" hidden></div>
        </div>
        <button class="pd-icon-btn" id="topbarWishlistBtn" title="Wishlist" aria-label="Wishlist">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.8 1-1a5.5 5.5 0 0 0 0-7.6Z"/></svg>
          <span class="pd-icon-badge" id="topbarWishlistBadge">0</span>
        </button>
        <button class="pd-icon-btn" id="topbarCartBtn" title="Cart" aria-label="Cart">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
          <span class="pd-icon-badge" id="topbarCartBadge">3</span>
        </button>

        <div class="pd-account-area" id="pdAccountArea">
          <button type="button" class="pd-account-trigger" id="pdAccountTrigger" aria-expanded="false" aria-haspopup="true">
            <span class="pd-account-avatar" id="pdAvatarInitial"><?= htmlspecialchars($avatarInitial) ?></span>
            <span>Hi, <span id="pdFirstName"><?= htmlspecialchars($firstName) ?></span></span>
            <svg class="pd-account-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M6 9l6 6 6-6"/></svg>
          </button>

          <div class="pd-account-dropdown">
            <div class="pd-dd-header">
              <span class="pd-dd-avatar"><?= htmlspecialchars($avatarInitial) ?></span>
              <div>
                <div class="pd-dd-name" id="pdDdName"><?= htmlspecialchars($fullName) ?></div>
                <div class="pd-dd-email" id="pdDdEmail"><?= htmlspecialchars($email) ?></div>
              </div>
            </div>
            <div class="pd-dd-divider"></div>
            <a class="pd-dd-item" href="#orders">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/></svg>
              <span>My Orders</span>
            </a>
            <a class="pd-dd-item" href="#wishlist">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.8 1-1a5.5 5.5 0 0 0 0-7.6Z"/></svg>
              <span>Wishlist</span>
            </a>
            <a class="pd-dd-item" href="#addresses">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
              <span>Saved Addresses</span>
            </a>
            <a class="pd-dd-item" href="#support">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3ZM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3Z"/></svg>
              <span>Help &amp; Complaints</span>
            </a>
            <div class="pd-dd-divider"></div>
            <a class="pd-dd-item" href="#settings">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.6 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg>
              <span>Account Settings</span>
            </a>
            <div class="pd-dd-divider"></div>
            <button class="pd-dd-item pd-dd-logout" id="ddLogoutBtn">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
              <span>Logout</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- ══ MAIN CONTENT ══ -->
    <main class="pd-main">

      <!-- MY ORDERS -->
      <section class="pd-section" data-section="orders">
        <div class="pd-header-row"><h1 class="pd-title">My Orders</h1></div>
        <div class="pd-tabs" id="ordersTabs">
          <button class="pd-tab is-active" data-filter="all">All Orders</button>
          <button class="pd-tab" data-filter="placed">Placed</button>
          <button class="pd-tab" data-filter="confirmed">Confirmed</button>
          <button class="pd-tab" data-filter="assigned">Assigned</button>
          <button class="pd-tab" data-filter="accepted">Accepted</button>
          <button class="pd-tab" data-filter="out_for_delivery">Out for Delivery</button>
          <button class="pd-tab" data-filter="delivered">Delivered</button>
          <button class="pd-tab" data-filter="cancelled">Cancelled</button>
        </div>
        <div id="ordersList"></div>
      </section>

      <!-- ORDER TRACKING -->
      <section class="pd-section" data-section="tracking">
        <div class="pd-header-row"><div><a class="pt-back" href="#orders">&larr; Back to Orders</a><h1 class="pd-title">Order Tracking</h1><div class="pd-subtle">Track your order in real time</div></div></div>
        <div id="trackingContent"></div>
      </section>

      <!-- WISHLIST -->
      <section class="pd-section" data-section="wishlist">
        <div class="pd-header-row">
          <div>
            <h1 class="pd-title">Wishlist</h1>
            <div class="pd-subtle"><span id="wishlistCount">0</span> items</div>
          </div>
          <div style="display:flex;gap:10px;flex-wrap:wrap">
            <button class="pd-btn" id="wishlistClear" disabled style="background:#fff;color:#ef4444;border:1.5px solid #ef4444">Clear Wishlist</button>
            <button class="pd-btn" id="wishlistMoveAll" disabled>Move All to Cart</button>
          </div>
        </div>
        <div class="pd-wishlist-grid" id="wishlistGrid"></div>
      </section>

      <!-- SAVED ADDRESSES -->
      <section class="pd-section" data-section="addresses">
        <div class="pd-panel-head"><span class="pd-panel-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg></span><div><h1 class="pd-title">Saved Addresses</h1><p>Manage your delivery addresses</p></div><button class="pd-btn pd-btn-soft" id="addAddressBtn">+ Add New Address</button></div>
        <div class="pd-addr-grid" id="addressGrid"></div>
      </section>

      <!-- COMPLAINTS & SUPPORT -->
      <section class="pd-section" data-section="support">
        <div class="pd-panel-head"><span class="pd-panel-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-3v-7h5zM3 19a2 2 0 0 0 2 2h3v-7H3z"/></svg></span><div><h1 class="pd-title">Complaints &amp; Support</h1><p>Get help or track your complaints</p></div><button class="pd-btn " id="newComplaintBtn">Submit Complaint</button></div>
        <div class="pd-tabs" id="supportTabs">
          <button class="pd-tab is-active" data-filter="all">All</button>
          <button class="pd-tab" data-filter="open">Open</button>
          <button class="pd-tab" data-filter="progress">In Progress</button>
          <button class="pd-tab" data-filter="resolved">Resolved</button>
          <button class="pd-tab" data-filter="closed">Closed</button>
        </div>
        <div id="complaintsList"></div>
      </section>

      <!-- ACCOUNT SETTINGS -->
      <section class="pd-section" data-section="settings">
        <div class="pd-header-row"><h1 class="pd-title">Account Settings</h1></div>

        <div class="pd-card">
          <div class="pd-settings-block">
            <div>
              <div class="pd-settings-label">Change Password</div>
              <div class="pd-settings-desc">Ensure your account is secure with a strong password.</div>
            </div>
            <button class="pd-btn" id="changePasswordBtn">Change Password</button>
          </div>
        </div>

        <div class="pd-card">
          <h3 style="margin:0 0 4px;font-size:14.5px;">Notifications</h3>
          <div class="pd-settings-block">
            <div>
              <div class="pd-settings-label" style="font-size:13.5px;">Email notifications</div>
              <div class="pd-settings-desc">Order updates, offers and promotions</div>
            </div>
            <button class="pd-toggle is-on" data-setting="emailNotif"></button>
          </div>
          <div class="pd-settings-block">
            <div>
              <div class="pd-settings-label" style="font-size:13.5px;">SMS notifications</div>
              <div class="pd-settings-desc">Order delivery updates</div>
            </div>
            <button class="pd-toggle" data-setting="smsNotif"></button>
          </div>
        </div>

        <div class="pd-card">
          <h3 style="margin:0 0 4px;font-size:14.5px;">Privacy</h3>
          <div class="pd-settings-block">
            <div>
              <div class="pd-settings-label" style="font-size:13.5px;">Profile visibility</div>
              <div class="pd-settings-desc">Who can see your profile</div>
            </div>
            <select id="profileVisibility" style="border:1px solid var(--paila-border);border-radius:7px;padding:6px 10px;font-size:13px;">
              <option>Only me</option>
              <option>Friends</option>
              <option>Everyone</option>
            </select>
          </div>
          <div class="pd-settings-block">
            <div>
              <div class="pd-settings-label" style="font-size:13.5px;">Data sharing</div>
              <div class="pd-settings-desc">Allow sharing for better experience</div>
            </div>
            <button class="pd-toggle is-on" data-setting="dataSharing"></button>
          </div>
        </div>
      </section>

    </main>
  </div>
</div>

<!-- Shared modal -->
<div class="pd-modal-scrim" id="pdModalScrim">
  <div class="pd-modal" id="pdModalBody" role="dialog" aria-modal="true"></div>
</div>

<!-- Toasts -->
<div class="pd-toast-wrap" id="pdToastWrap" aria-live="polite"></div>
<script src="../assets/js/paila-toast.js?v=20261221"></script>
<script src="../assets/js/paila-field-errors.js"></script>

<script>
(function () {
  "use strict";

  /* ────────────────────────────────────────────────────────────────
     SAMPLE DATA — matches the reference image. TODO: replace with
     real fetch() calls to your backend (see top-of-file comment).
  ──────────────────────────────────────────────────────────────── */

  /* Real data, injected server-side by user/dashboard.php.
     No fake/placeholder records — empty arrays render as clean
     empty states (see emptyState() below) until real orders,
     wishlist items, addresses, or complaints exist for this user. */
  var ORDERS      = window.PAILA_DATA.orders;
  var WISHLIST    = window.PAILA_DATA.wishlist;
  var ADDRESSES   = window.PAILA_DATA.addresses;
  var COMPLAINTS  = window.PAILA_DATA.complaints;
  var CART_COUNT  = window.PAILA_DATA.cartCount;

  var STATUS_LABELS = {
    open: "Open", progress: "In Progress", resolved: "Resolved", closed: "Closed",
    placed: "Placed", confirmed: "Confirmed", assigned: "Assigned", accepted: "Accepted",
    out_for_delivery: "Out for Delivery", delivered: "Delivered", cancelled: "Cancelled"
  };
  var STAGE_ORDER = ["placed", "confirmed", "assigned", "accepted", "out_for_delivery", "delivered"];
  var TRACK_STAGE_LABELS = ["Placed", "Confirmed", "Assigned", "Accepted", "Out for Delivery", "Delivered"];

  function esc(s) {
    var d = document.createElement("div");
    d.textContent = s == null ? "" : s;
    return d.innerHTML;
  }

  function formatToday() {
    var months = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"];
    var d = new Date();
    var day = String(d.getDate()).padStart(2, "0");
    return months[d.getMonth()] + " " + day + ", " + d.getFullYear();
  }

  function statusBadge(statusKey) {
    return '<span class="pd-status" style="background:var(--status-' + statusKey + '-bg,#f1f5f9);color:var(--status-' + statusKey + '-fg,#64748b);">' +
      esc(STATUS_LABELS[statusKey] || statusKey) + '</span>';
  }

  function emptyState(iconSvg, title, desc) {
    return '<div class="pd-empty">' + iconSvg +
      '<div class="pd-empty-title">' + esc(title) + '</div>' +
      '<div class="pd-empty-desc">' + esc(desc) + '</div>' +
    '</div>';
  }

  /* ── Toasts ─────────────────────────────────────────────────── */
  function showToast(message, type) {
    type = type || (/could not|incorrect|match|failed|must|no longer|not found/i.test(message) ? "error" : "success");
    PailaToast.show({ type: type, title: message });
  }

  function bumpBadge(el) {
    if (!el) return;
    el.classList.remove("pd-bump");
    void el.offsetWidth; // restart animation
    el.classList.add("pd-bump");
  }

  /* ── Modal ──────────────────────────────────────────────────── */
  function openModal(html, focusSelector) {
    var body = document.getElementById("pdModalBody");
    body.innerHTML = html;
    body.classList.toggle("pd-modal-wide", !!body.querySelector("#addressForm"));
    body.classList.toggle("pd-modal-cancel", !!body.querySelector("#cancelForm"));
    document.getElementById("pdModalScrim").classList.add("is-open");
    if (focusSelector) {
      var el = body.querySelector(focusSelector);
      if (el) setTimeout(function () { el.focus(); }, 30);
    }
  }
  function closeModal() {
    document.getElementById("pdModalScrim").classList.remove("is-open");
    document.getElementById("pdModalBody").innerHTML = "";
  }
  document.getElementById("pdModalScrim").addEventListener("click", function (e) {
    if (e.target === this) closeModal();
  });

  /* ── My Orders ──────────────────────────────────────────────── */
  function renderOrders(filter) {
    filter = filter || "all";
    var list = document.getElementById("ordersList");
    var data = ORDERS.filter(function (o) { return filter === "all" || o.status === filter; });

    if (!data.length) {
      list.innerHTML = emptyState(
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/></svg>',
        "No orders yet", "Orders you place on PAILA will show up here."
      );
      return;
    }

    list.innerHTML = data.map(function (o) {
      var first = o.lines[0] || {};
      return '<div class="pd-card pd-order-row">' +
        '<div class="pd-order-thumb">' + thumb(first) + '</div>' +
        '<div class="pd-order-info"><div class="pd-order-id">#' + esc(o.id) + '</div>' +
          '<div class="pd-order-meta">' + esc(first.name || "") + (o.lines.length > 1 ? " +" + (o.lines.length - 1) + " more" : "") + '</div>' +
          '<div class="pd-order-meta">' + esc(o.date) + ' &middot; Qty ' + o.items + '</div></div>' +
        '<div class="pd-order-total">' + esc(o.total) + '<div class="pd-order-meta">' + esc(o.payment) + '</div></div>' +
        '<div class="pd-order-status">' + statusBadge(o.status) + '</div>' +
        '<div class="pd-order-actions">' +
          (o.status === "placed" ? '<button class="pd-btn pd-btn-danger" data-cancel="' + o.order_id + '">Cancel Order</button>' : '') +
          '<button class="pd-btn pd-btn-outline" data-view="' + o.order_id + '">View Details</button></div>' +
      '</div>';
    }).join("");
  }

  function thumb(l) { return '<img src="' + esc(l.image || "../assets/images/misc/card1.png").replace(/"/g, "&quot;") + '" alt="" onerror="this.onerror=null;this.src=\'../assets/images/misc/card1.png\'">'; }
  function findOrder(id) { return ORDERS.find(function (o) { return o.order_id === Number(id); }); }

  var VIEWING = null;
  function viewOrder(o) {
    VIEWING = o;
    openModal('<h3>Order #' + esc(o.id) + '</h3><p class="pd-subtle">' + esc(o.date) + ' ' + statusBadge(o.status) + '</p>' +
      o.lines.map(function (l) {
        return '<div class="pd-line"><div class="pd-order-thumb">' + thumb(l) + '</div><div>' + esc(l.name) +
          '<div class="pd-order-meta">' + l.qty + ' &times; ' + esc(l.price) + '</div></div></div>';
      }).join("") +
      '<p><b>Total:</b> ' + esc(o.total) + '<br><b>Payment:</b> ' + esc(o.payment) + '<br><b>Deliver to:</b> ' + esc(o.address) + '</p>' +
      '<div class="pd-modal-actions"><button class="pd-btn pd-btn-cancel" id="odClose">Close</button><button class="pd-btn" id="odTrack">Status Timeline</button></div>');
    document.getElementById("odClose").onclick = closeModal;
    document.getElementById("odTrack").onclick = function () { closeModal(); trackOrder(o); };
  }

  function cancelOrder(o) {
    var trash = '<svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14M10 11v6M14 11v6"/></svg>';
    openModal('<form id="cancelForm" role="dialog" aria-modal="true" aria-labelledby="pcTitle">' +
      '<button type="button" class="pc-x" aria-label="Close">&times;</button>' +
      '<div class="pc-ico">' + trash + '</div>' +
      '<h3 id="pcTitle">Cancel Order #' + esc(o.id) + '</h3><p class="pd-subtle">Please let us know the reason for cancellation.</p>' +
      '<span class="pc-label">Cancellation Reason <b>*</b></span>' +
      '<details class="pc-select"><summary><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M3 3h8l10 10-8 8L3 11zM7.5 7.5h.01"/></svg><span>Select a reason</span></summary><div class="pc-list" role="radiogroup" aria-label="Cancellation reason">' +
        window.PAILA_DATA.cancelReasons.map(function (r) { return '<label><input type="radio" name="reason" value="' + esc(r) + '">' + esc(r) + '</label>'; }).join("") +
      '</div></details>' +
      '<div class="pd-field"><label class="pc-label" for="pcRemarks">Additional Remarks (Optional)</label>' +
      '<textarea id="pcRemarks" maxlength="200" placeholder="Tell us more about your reason..."></textarea></div>' +
      '<div class="pd-modal-actions"><button type="button" class="pd-btn pd-btn-outline pc-keep">Keep Order</button>' +
      '<button type="submit" class="pd-btn pd-btn-danger" disabled>' + trash.replace(/30/g, "18") + 'Cancel Order</button></div></form>', "summary");

    var form = document.getElementById("cancelForm"), select = form.querySelector("details"),
        summary = select.querySelector("summary"), submit = form.querySelector("[type=submit]");
    form.querySelector(".pc-x").onclick = form.querySelector(".pc-keep").onclick = closeModal;
    form.addEventListener("change", function (e) {
      if (e.target.name !== "reason") return;
      summary.querySelector("span").textContent = e.target.value;
      select.classList.add("has-value");
      submit.disabled = false;
    });
    function shut() { select.open = false; summary.focus(); }
    form.addEventListener("click", function (e) {
      // detail > 0 = real pointer click; arrow keys on radios must not close the list
      if (e.target.name === "reason" && e.detail > 0) shut();
      else if (!select.contains(e.target)) select.open = false;
    });
    form.addEventListener("keydown", function (e) {
      if (e.key === "Enter" && e.target.name === "reason") { e.preventDefault(); e.target.checked = true; e.target.dispatchEvent(new Event("change", { bubbles: true })); shut(); }
      if (e.key === "Escape") { if (select.open) shut(); else closeModal(); }
    });
    form.onsubmit = function (e) {
      e.preventDefault();
      var picked = form.querySelector("[name=reason]:checked");
      if (!picked || submit.disabled) return;
      submit.disabled = true;
      fetch("api-order-cancel.php", { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ order_id: o.order_id, reason: picked.value, remarks: form.querySelector("textarea").value })
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) { submit.disabled = false; showToast(res.error || "Could not cancel the order.", "error"); return; }
        o.status = "cancelled";
        renderedOnce.tracking = false;
        if (location.hash === "#tracking") renderTracking();
        if (form.isConnected) closeModal();
        renderOrders((document.querySelector("#ordersTabs .is-active") || { dataset: {} }).dataset.filter);
        showToast("Order cancelled", "success");
      }).catch(function () { submit.disabled = false; showToast("Could not cancel the order.", "error"); });
    };
  }

  document.getElementById("ordersList").addEventListener("click", function (e) {
    var b = e.target.closest("button[data-view], button[data-cancel]");
    if (!b) return;
    var o = findOrder(b.dataset.view || b.dataset.cancel);
    if (b.dataset.view) viewOrder(o); else cancelOrder(o);
  });

  document.getElementById("ordersTabs").addEventListener("click", function (e) {
    var btn = e.target.closest(".pd-tab");
    if (!btn) return;
    this.querySelectorAll(".pd-tab").forEach(function (t) { t.classList.remove("is-active"); });
    btn.classList.add("is-active");
    renderOrders(btn.dataset.filter);
  });

  /* ── Order Tracking (built per-order from its status) ─────────── */
  var TRACKED_ORDER = null;

  function trackOrder(order) {
    TRACKED_ORDER = order;
    renderedOnce.tracking = false; // force a fresh render for this specific order
    navigateTo("tracking");
  }

  var IC = {
    check: '<path d="M20 6 9 17l-5-5"/>', x: '<path d="m7 7 10 10M17 7 7 17"/>',
    box: '<path d="M21 8 12 3 3 8v8l9 5 9-5zM3 8l9 5 9-5M12 13v8"/>', user: '<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
    truck: '<path d="M2 6h12v10H2zM14 10h4l4 4v2h-8"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>', pin: '<path d="M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>', map: '<path d="M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3zM9 3v15M15 6v15"/>'
  };
  function ic(name) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' + IC[name] + '</svg>'; }
  var STEP_ICON = { placed: "check", confirmed: "check", assigned: "user", accepted: "box", out_for_delivery: "truck", delivered: "check", cancelled: "x" };
  var STEP_PILL = { placed: "Order Placed", confirmed: "Order Confirmed", assigned: "Rider Assigned", accepted: "Rider Accepted", out_for_delivery: "In Transit", delivered: "Delivered", cancelled: "Cancelled" };

  function riderCard(rider) {
    if (!rider) {
      return '<div class="pt-rider"><span class="pt-avatar">' + ic("user") + '</span><span><small>Rider</small><b>Not assigned yet</b></span></div>';
    }
    var img = rider.image ? (/^(https?:|\/|data:)/.test(rider.image) ? rider.image : "../" + rider.image) : "";
    return '<div class="pt-rider"><span class="pt-avatar">' + (img ? '<img src="' + esc(img).replace(/"/g, "&quot;") + '" alt="">' : esc(rider.name.charAt(0))) + '</span>' +
      '<span><small>Rider</small><b>' + esc(rider.name) + '</b></span>' +
      '<span class="pt-score"><i aria-hidden="true">&#9733;</i> ' + (rider.rating ? Number(rider.rating).toFixed(1) : 'New') + '</span></div>';
  }

  function renderTracking() {
    var o = TRACKED_ORDER || ORDERS[0];
    var container = document.getElementById("trackingContent");
    if (!o) {
      container.innerHTML = '<div class="pd-card">You have no orders to track yet.</div>';
      return;
    }
    var times = o.times || {}, cancelled = o.status === "cancelled";
    // Cancelled is always listed, since Admin or the rider can cancel at a late stage.
    var keys = STAGE_ORDER.concat("cancelled");
    var current = cancelled ? keys.length - 1 : Math.max(0, STAGE_ORDER.indexOf(o.status));
    var steps = keys.map(function (key, i) {
      var label = key === "cancelled" ? "Cancelled" : TRACK_STAGE_LABELS[STAGE_ORDER.indexOf(key)];
      var reached = cancelled ? key === "cancelled" || key === "placed" || !!times[key] : i <= current;
      var state = !reached ? "" : key === "cancelled" ? "is-cancelled" : i < current || key === "delivered" ? "is-done" : "is-current";
      if (cancelled && state === "is-current") state = "is-done";
      var when = reached ? times[key] || "Time not recorded" : cancelled ? "Not reached" : key === "cancelled" ? "Not cancelled" : "Pending";
      var pill = i === current ? '<span class="pt-pill">' + STEP_PILL[key] + '</span>' : '';
      if (key === "placed" && o.status === "placed") state = "is-new";
      return '<li class="pd-track-step ' + state + '"><div class="pd-track-dot">' + ic(state === "is-done" ? "check" : STEP_ICON[key]) + '</div>' +
        '<div class="pt-step"><div class="pd-track-step-title">' + label + '</div><div class="pd-track-step-time">' + esc(when) + '</div></div>' + pill + '</li>';
    }).join("");
    var first = o.lines[0] || {};

    container.innerHTML =
      '<div class="pd-track-grid">' +
        '<div class="pd-card pt-main">' +
          '<div class="pt-head"><div class="pd-order-thumb">' + thumb(first) + '</div>' +
            '<div class="pt-title"><b>Order #' + esc(o.id) + '</b><div class="pd-order-meta">Placed on ' + esc(o.date) + ' &middot; Qty: ' + o.items + '</div></div>' +
            (cancelled ? '' : '<div class="pt-updated">' + ic("clock") + '<div><small>' + (o.status === "delivered" ? "Delivered" : "Estimated Delivery") + '</small>' +
              (o.status === "delivered" ? '<b>' + esc((times.delivered || "Time not recorded").split(" \u2022 ")[0]) + '</b>' : '<b>' + esc(o.eta) + '</b><small>by 6:00 PM</small>') + '</div></div>') + '</div>' +
          '<ul class="pd-track-steps">' + steps + '</ul>' +
          (o.status === "placed" ? '<button class="pd-btn pd-btn-outline pt-cancel-order">' + ic("x") + 'Cancel Order</button>' : '') +
        '</div>' +
        '<div class="pd-card pt-side">' +
          '<img class="pt-art" src="../assets/images/misc/delivery-rider.jpg" width="510" height="191" alt="">' +
          '<h4>Delivery Details</h4><div class="pt-addr">' + ic("pin") + '<div><b>Delivery Address</b><p>' + ((o.shipLines || []).filter(Boolean).map(esc).join("<br>") || esc(o.address || "\u2014")) + '</p></div></div>' +
          riderCard(o.rider) +
          (o.address ? '<a class="pd-btn pd-btn-outline pt-map" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent((o.shipLines || []).slice(1).filter(Boolean).join(", ") || o.address) + '">' + ic("map") + 'View on Map</a>' : '') +
        '</div>' +
      '</div>';
    var cancel = container.querySelector(".pt-cancel-order");
    if (cancel) cancel.onclick = function () { cancelOrder(o); };
  }

  /* ── Rate your rider: asks once after delivery ── */
  function askRiderRating() {
    if (document.getElementById("pdModalScrim").classList.contains("is-open")) return;
    var o = ORDERS.filter(function (x) {
      return x.status === "delivered" && x.rider && !x.rider.rated && !skipped(x.order_id);
    })[0];
    if (!o) return;
    var rating = 0, stars = "";
    for (var n = 1; n <= 5; n++) stars += '<button type="button" data-star="' + n + '" aria-pressed="false" aria-label="' + n + ' of 5 stars">&#9733;</button>';
    openModal('<div id="riderRate" role="dialog" aria-modal="true" aria-labelledby="rrTitle">' +
      '<button type="button" class="pc-x" data-skip aria-label="Close">&times;</button>' +
      '<div class="rr-art"></div><h3 id="rrTitle">Rate Your Rider</h3>' +
      '<p class="pd-subtle">How was your delivery experience?</p>' +
      '<p class="rr-who">Order #' + esc(o.id) + ' &middot; ' + esc(o.rider.name) + '</p>' +
      '<div class="rr-stars">' + stars + '</div>' +
      '<div class="rr-actions"><button type="button" class="pd-btn pd-btn-outline" data-skip>Cancel</button>' +
      '<button type="button" class="pd-btn rr-send" disabled>Submit Review</button></div></div>', "[data-star]");
    // Closing any way (button, Escape, backdrop) counts as "not now".
    try { localStorage.setItem("paila.rate.skip." + o.order_id, "1"); } catch (e) {}
    var box = document.getElementById("riderRate"), send = box.querySelector(".rr-send");
    box.onclick = function (e) {
      var b = e.target.closest("button");
      if (!b) return;
      if (b.hasAttribute("data-skip")) return closeModal();
      if (b.dataset.star) {
        rating = Number(b.dataset.star);
        box.querySelectorAll("[data-star]").forEach(function (s) {
          s.classList.toggle("is-on", Number(s.dataset.star) <= rating);
          s.setAttribute("aria-pressed", String(Number(s.dataset.star) === rating));
        });
        send.disabled = false;
        return;
      }
      send.disabled = true;
      fetch("api-rider-rate.php", { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ order_id: o.order_id, rating: rating }) })
        .then(function (r) { return r.json(); }).then(function (res) {
          if (!res.ok) { send.disabled = false; return showToast(res.error || "Could not save your rating.", "error"); }
          o.rider.rated = true;
          closeModal();
          showToast("Thanks for rating your rider.", "success");
        }).catch(function () { send.disabled = false; showToast("Could not save your rating.", "error"); });
    };
  }
  function skipped(id) { try { return !!localStorage.getItem("paila.rate.skip." + id); } catch (e) { return false; } }

  /* ── Wishlist ───────────────────────────────────────────────── */
  /* ── Live status: poll only while visible and an order can still change ── */
  var polling = false;
  function pollStatus() {
    var open = ORDERS.some(function (o) { return o.status !== "delivered" && o.status !== "cancelled"; });
    if (!open || polling || document.hidden) return;
    polling = true;
    fetch("api-order-status.php", { credentials: "same-origin", cache: "no-store" }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res.ok) return;
      var changed = [];
      ORDERS.forEach(function (o) {
        var d = res.details[o.order_id];
        if (!d) return;
        var moved = JSON.stringify(d.rider) !== JSON.stringify(o.rider);
        o.times = d.times; o.rider = d.rider;
        if (moved && TRACKED_ORDER === o) renderTracking();
      });
      ORDERS.forEach(function (o) { var s = res.statuses[o.order_id]; if (s && s !== o.status) { o.status = s; changed.push(o); } });
      if (!changed.length) return askRiderRating();
      renderOrders((document.querySelector("#ordersTabs .is-active") || { dataset: {} }).dataset.filter);
      changed.forEach(function (o) {
        if (VIEWING === o && document.getElementById("odTrack") && document.getElementById("pdModalScrim").classList.contains("is-open")) viewOrder(o);
        if ((TRACKED_ORDER || ORDERS[0]) === o) renderTracking();
      });
      askRiderRating();
    }).catch(function () {}).then(function () { polling = false; });
  }
  setInterval(pollStatus, 10000);
  document.addEventListener("visibilitychange", pollStatus);

  /* Real PAILA product card — same markup/classes as index.html's
     .product-single-item, so it looks and behaves identically to
     every other product card on the site (not a dashboard-only
     mockup card). Reuses webflow.css + paila-overrides.css, both
     loaded on this page. */
  function starsHtml(rating) {
    var full = Math.round(rating || 5);
    var html = "";
    for (var s = 0; s < 5; s++) {
      /* class="product-star" applies the same brightness(0)+hue-rotate
         filter the homepage cards use, so this matches their gold color
         instead of star.svg's own hardcoded green fill. */
      html += '<img src="../assets/icons/star.svg" class="product-star" alt="" style="width:12px;height:12px;opacity:' +
              (s < full ? "1" : ".25") + '" />';
    }
    return html;
  }

  function renderWishlistCard(p, idx) {
    return '<div class="product-single-item w100" data-idx="' + idx + '" data-product-id="' + p.product_id + '">' +
      '<div class="product-thumbnail-wrap cursor-off">' +
        '<img src="' + esc(p.image) + '" loading="lazy" alt="' + esc(p.name) + '" class="deal-image" />' +
        '<div class="product-wishlist active" data-action="remove" title="Remove from Wishlist" role="button" tabindex="0">' +
          '<img src="../assets/icons/icon-product.svg" loading="lazy" alt="" />' +
        '</div>' +
      '</div>' +
      '<div class="product-content">' +
        '<div class="product-title-wrap">' +
          '<h3 class="product-title">' + esc(p.name) + '</h3>' +
          '<div class="product-price">' + esc(p.price) + '</div>' +
        '</div>' +
        '<div class="product-rating mb-15">' + starsHtml(5) + '<div>(' + esc(p.reviews || 0) + ')</div></div>' +
        '<div class="is-magnetic">' +
          '<div class="btn-wrapper">' +
            '<a href="#" class="primary-button border cart-button w-inline-block" data-action="cart">' +
              '<div class="button-content"><div class="button-color color-black">Move to Cart</div></div>' +
            '</a>' +
          '</div>' +
        '</div>' +
      '</div>' +
    '</div>';
  }

  function updateWishlistBadges() {
    var count = WISHLIST.length;
    ["topbarWishlistBadge", "topbarWishlistBadgeM"].forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      el.textContent = count;
      el.hidden = count === 0;
    });
    document.getElementById("wishlistCount").textContent = count;
    document.getElementById("wishlistMoveAll").disabled = count === 0;
    document.getElementById("wishlistClear").disabled = count === 0;
  }

  function updateCartBadges() {
    ["topbarCartBadge", "topbarCartBadgeM"].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.textContent = CART_COUNT;
    });
    bumpBadge(document.getElementById("topbarCartBadge"));
    bumpBadge(document.getElementById("topbarCartBadgeM"));
  }

  function renderWishlist() {
    updateWishlistBadges();
    var grid = document.getElementById("wishlistGrid");
    if (!WISHLIST.length) {
      grid.innerHTML = emptyState(
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.6l-1-1a5.5 5.5 0 0 0-7.8 7.8l1 1L12 21l7.8-7.8 1-1a5.5 5.5 0 0 0 0-7.6Z"/></svg>',
        "Your wishlist is empty",
        "Products you save will appear here, using the same product card as the rest of PAILA."
      );
      return;
    }
    grid.innerHTML = WISHLIST.map(renderWishlistCard).join("");
  }

  document.getElementById("wishlistGrid").addEventListener("click", function (e) {
    var card = e.target.closest(".product-single-item");
    if (!card) return;
    var idx = parseInt(card.dataset.idx, 10);
    var actionEl = e.target.closest("[data-action]");
    if (!actionEl) return;
    e.preventDefault();

    var productId = parseInt(card.dataset.productId, 10);

    if (actionEl.dataset.action === "remove") {
      var removed = WISHLIST[idx];
      var pending = fetch("api-wishlist-remove.php", {
        method: "POST", credentials: "same-origin",
        body: JSON.stringify({ product_id: productId })
      }).then(function (r) { return r.json(); });
      pending.then(function (res) {
        if (!res.ok) { PailaToast.show({ type: "error", title: "Action failed", message: res.error || "Could not remove item." }); return; }
        WISHLIST.splice(idx, 1);
        renderWishlist();
        PailaToast.show({ type: "info", title: "Item removed from wishlist",
          message: "You can restore this item for a few seconds.",
          action: { label: "Undo", onClick: function () { restoreWishlistItem(removed, idx, pending); } } });
      }).catch(function () { PailaToast.show({ type: "error", title: "Action failed", message: "Something went wrong. Please try again." }); });
    } else if (actionEl.dataset.action === "cart") {
      var moved = WISHLIST[idx];
      fetch("api-wishlist-move-to-cart.php", {
        method: "POST", credentials: "same-origin",
        body: JSON.stringify({ product_id: productId })
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok || !res.moved) {
          PailaToast.show({ type: "error", title: "Unable to add to cart",
            message: res.moved === 0 ? "This item is out of stock at your selected location." : (res.error || "Something went wrong. Please try again.") });
          return;
        }
        WISHLIST.splice(idx, 1);
        CART_COUNT += 1;
        updateCartBadges();
        renderWishlist();
        PailaToast.show({ type: "success", title: "Added to cart",
          message: moved.name + " has been moved to your cart.",
          action: { label: "View Cart", href: "../cart.php" } });
      }).catch(function () { PailaToast.show({ type: "error", title: "Action failed", message: "Something went wrong. Please try again." }); });
    }
  });

  // Undo for a removed wishlist item: re-add it and put the card back where it was.
  function restoreWishlistItem(item, idx, pendingRemove) {
    pendingRemove.then(function () {
      return fetch("api-wishlist-add.php", {
        method: "POST", credentials: "same-origin",
        body: JSON.stringify({ product_id: item.product_id })
      }).then(function (r) { return r.json(); });
    }).then(function (res) {
      if (!res.ok) { PailaToast.show({ type: "error", title: "Unable to restore item", message: res.error || "Something went wrong. Please try again." }); return; }
      WISHLIST.splice(Math.min(idx, WISHLIST.length), 0, item);
      renderWishlist();
      PailaToast.show({ type: "success", title: "Item restored", message: item.name + " has been restored to your wishlist." });
    }).catch(function () { PailaToast.show({ type: "error", title: "Action failed", message: "Something went wrong. Please try again." }); });
  }

  document.getElementById("wishlistMoveAll").addEventListener("click", function () {
    if (!WISHLIST.length) return;
    fetch("api-wishlist-move-to-cart.php", {
      method: "POST", credentials: "same-origin", body: JSON.stringify({})
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res.ok || !res.moved) {
        PailaToast.show({ type: "error", title: "Unable to add to cart",
          message: res.moved === 0 ? "These items are out of stock at your selected location." : (res.error || "Something went wrong. Please try again.") });
        return;
      }
      var n = res.moved;
      var movedIds = res.moved_ids || [];
      CART_COUNT += n;
      WISHLIST = WISHLIST.filter(function (p) { return movedIds.indexOf(p.product_id) === -1; }); // out-of-stock ones stay
      updateCartBadges();
      renderWishlist();
      PailaToast.show({ type: "success", title: "Added to cart",
        message: n + " item" + (n === 1 ? " has" : "s have") + " been moved to your cart.",
        action: { label: "View Cart", href: "../cart.php" } });
    }).catch(function () { PailaToast.show({ type: "error", title: "Action failed", message: "Something went wrong. Please try again." }); });
  });

  // Bulk clear: confirmation modal, no Undo.
  document.getElementById("wishlistClear").addEventListener("click", function () {
    if (!WISHLIST.length) return;
    PailaToast.confirm({
      title: "Clear your wishlist?",
      message: "This will remove all " + WISHLIST.length + " item" + (WISHLIST.length === 1 ? "" : "s") + " from your wishlist.",
      confirmLabel: "Clear Wishlist"
    }).then(function (ok) {
      if (!ok) return;
      fetch("api-wishlist-remove.php", {
        method: "POST", credentials: "same-origin", body: JSON.stringify({ all: true })
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) { PailaToast.show({ type: "error", title: "Action failed", message: res.error || "Could not clear wishlist." }); return; }
        WISHLIST = [];
        renderWishlist();
        PailaToast.show({ type: "success", title: "Wishlist cleared", message: "All items have been removed from your wishlist." });
      }).catch(function () { PailaToast.show({ type: "error", title: "Action failed", message: "Something went wrong. Please try again." }); });
    });
  });

  /* ── Saved Addresses ────────────────────────────────────────── */
  function renderAddresses() {
    var grid = document.getElementById("addressGrid");
    if (!ADDRESSES.length) {
      grid.innerHTML = emptyState(
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>',
        "No saved addresses yet",
        "Addresses you add will appear here as cards, ready to select at checkout."
      );
      return;
    }
    grid.innerHTML = ADDRESSES.map(function (a, idx) {
      return '<div class="pd-card pd-addr" data-idx="' + idx + '">' +
        (a.isDefault ? '<span class="pd-addr-default">Default</span>' : '') +
        '<div class="pd-addr-main"><span class="pd-addr-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 11 9-8 9 8v10h-6v-6H9v6H3z"/></svg></span><div>' +
          '<div class="pd-addr-name">' + esc(a.name) + ' <small>' + esc(a.type) + '</small></div>' +
          '<div>' + esc(a.phone) + '</div><div class="pd-order-meta">' + esc(a.address) + (a.zip ? ', ' + esc(a.zip) : '') + '</div></div></div>' +
        '<div class="pd-addr-actions">' +
          '<button data-action="default"' + (a.isDefault ? ' disabled' : '') + '>&#9734; Set as Default</button>' +
          '<button data-action="edit">&#9998; Edit</button>' +
          '<button data-action="delete" class="danger"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/></svg> Delete</button>' +
        '</div>' +
      '</div>';
    }).join("");
  }

  var SERVICE_CITIES = <?= json_encode($serviceCities, JSON_UNESCAPED_UNICODE) ?>;

  function addressFormHtml(a, heading) {
    a = a || { type: "", name: "", phone: "", street: "", city: "", zip: "" };
    var cities = SERVICE_CITIES.slice();
    if (a.city && cities.indexOf(a.city) === -1) cities.unshift(a.city); // keep an old value editable
    var opts = [""].concat(cities).map(function (c) {
      return '<label><input type="radio" name="city" value="' + esc(c) + '"' + (c === (a.city || "") ? ' checked' : '') + '>' + esc(c || "Select city") + '</label>';
    }).join("");
    return '<h3>' + esc(heading) + '</h3>' +
      '<p class="pd-subtle">Delivery addresses appear on your Saved Addresses page and at checkout.</p>' +
      '<form id="addressForm" novalidate>' +
        '<div class="pd-field-row">' +
          '<div class="pd-field"><span class="pa-label" id="faCityLabel">City <b class="pa-req" aria-hidden="true">*</b></span>' +
            '<details class="pc-select pa-city"><summary aria-labelledby="faCityLabel faCityValue"><span id="faCityValue">' + esc(a.city || "Select city") + '</span></summary>' +
            '<div class="pc-list" role="radiogroup" aria-labelledby="faCityLabel">' + opts + '</div></details></div>' +
          '<div class="pd-field"><label for="faType">Label <b class="pa-req" aria-hidden="true">*</b></label><input id="faType" type="text" placeholder="Home, Office\u2026" value="' + esc(a.type) + '" required></div>' +
        '</div>' +
        '<div class="pd-field"><label for="faName">Full Name <b class="pa-req" aria-hidden="true">*</b></label><input id="faName" type="text" value="' + esc(a.name) + '" required></div>' +
        '<div class="pd-field"><label for="faAddress">Street / Area / Landmark <b class="pa-req" aria-hidden="true">*</b></label><input id="faAddress" type="text" placeholder="e.g. House 12, Lakeside Road" value="' + esc(a.street) + '" required></div>' +
        '<div class="pd-field-row">' +
          '<div class="pd-field"><label for="faPhone">Phone Number <b class="pa-req" aria-hidden="true">*</b></label><input id="faPhone" type="tel" placeholder="98XXXXXXXX" inputmode="numeric" pattern="9[78][0-9]{8}" title="10 digits, starting with 98 or 97" oninput="this.value=this.value.replace(/\\D/g,\'\').replace(/^977(?=9[78]\\d{8})/,\'\').slice(0,10)" value="' + esc(a.phone) + '" required></div>' +
          '<div class="pd-field"><label for="faZip">ZIP / Postal Code <span class="pd-opt">(optional)</span></label><input id="faZip" type="text" value="' + esc(a.zip) + '"></div>' +
        '</div>' +
        '<div id="faFormError"></div>' +
        '<div class="pd-modal-actions">' +
          '<button type="button" class="pd-btn pd-btn-cancel" id="addressCancel">Cancel</button>' +
          '<button type="submit" class="pd-btn">Save Address</button>' +
        '</div>' +
      '</form>';
  }

  function wireAddressForm(onSave) {
    document.getElementById("addressCancel").addEventListener("click", closeModal);
    var form = document.getElementById("addressForm"), city = form.querySelector(".pa-city"), summary = city.querySelector("summary");
    function picked() { var r = form.querySelector("[name=city]:checked"); return r ? r.value : ""; }
    function shut() { city.open = false; summary.focus(); }
    form.addEventListener("change", function (e) {
      if (e.target.name !== "city") return;
      document.getElementById("faCityValue").textContent = e.target.value || "Select city";
      if (e.target.value) pailaFieldError(city.parentNode, summary, "");
    });
    form.addEventListener("click", function (e) {
      // detail > 0 = real pointer click; arrow keys on radios must not close the list
      if (e.target.name === "city" && e.detail > 0) shut();
      else if (!city.contains(e.target)) city.open = false;
    });
    form.addEventListener("keydown", function (e) {
      if (!city.open) return;
      if (e.key === "Enter" && e.target.name === "city") { e.preventDefault(); shut(); }
      if (e.key === "Escape") { e.stopPropagation(); shut(); }
    });
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var fieldsOk = pailaValidate(form);
      pailaFieldError(city.parentNode, summary, picked() ? "" : "Please choose a city.");
      if (!picked()) summary.focus();
      if (!fieldsOk || !picked()) return;
      var data = {
        type: document.getElementById("faType").value.trim(),
        name: document.getElementById("faName").value.trim(),
        phone: document.getElementById("faPhone").value.trim(),
        street: document.getElementById("faAddress").value.trim(),
        city: picked(),
        zip: document.getElementById("faZip").value.trim()
      };
      data.address = data.street + ", " + data.city;
      onSave(data);
    });
  }

  function addressApiBody(data, addressId) {
    return JSON.stringify({
      address_id: addressId || null,
      label: data.type,
      recipient_name: data.name,
      recipient_phone: data.phone,
      street_address: data.street,
      city: data.city,
      zip: data.zip
    });
  }

  document.getElementById("addAddressBtn").addEventListener("click", function () {
    openModal(addressFormHtml(null, "Add New Address"), ".pa-city summary");
    wireAddressForm(function (data) {
      fetch("api-address-save.php", {
        method: "POST", credentials: "same-origin", body: addressApiBody(data)
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) { pailaFieldError(document.getElementById("faFormError"), document.getElementById("addressForm"), res.error || "Could not save address."); return; }
        ADDRESSES.push({
          address_id: res.address_id, type: data.type,
          isDefault: ADDRESSES.length === 0, name: data.name,
          phone: data.phone, address: data.address, street: data.street, city: data.city, zip: data.zip
        });
        renderAddresses();
        closeModal();
        showToast('Added "' + data.type + '" address');
      });
    });
  });

  document.getElementById("addressGrid").addEventListener("click", function (e) {
    var card = e.target.closest(".pd-card");
    if (!card) return;
    var idx = parseInt(card.dataset.idx, 10);
    var btn = e.target.closest("button[data-action]");
    if (!btn) return;
    var action = btn.dataset.action;
    var addr = ADDRESSES[idx];

    if (action === "delete") {
      PailaToast.confirm({ title: "Delete this address?", message: addr.address, confirmLabel: "Delete" }).then(function (yes) {
        if (!yes) return;
        fetch("api-address-delete.php", {
          method: "POST", credentials: "same-origin",
          body: JSON.stringify({ address_id: addr.address_id })
        }).then(function (r) { return r.json(); }).then(function (res) {
          if (!res.ok) { showToast(res.error || "Could not delete the address.", "error"); return; }
          ADDRESSES.splice(ADDRESSES.indexOf(addr), 1);
          if (addr.isDefault && ADDRESSES.length) ADDRESSES[0].isDefault = true;
          renderAddresses();
          showToast("Address removed", "success");
        }).catch(function () { showToast("Could not delete the address.", "error"); });
      });
    } else if (action === "default") {
      fetch("api-address-default.php", {
        method: "POST", credentials: "same-origin",
        body: JSON.stringify({ address_id: addr.address_id })
      }).then(function (r) { return r.json(); }).then(function () {
        ADDRESSES.forEach(function (a) { a.isDefault = false; });
        ADDRESSES[idx].isDefault = true;
        renderAddresses();
        showToast(addr.type + " set as default");
      });
    } else if (action === "edit") {
      openModal(addressFormHtml(addr, "Edit Address"), "#faType");
      wireAddressForm(function (data) {
        fetch("api-address-save.php", {
          method: "POST", credentials: "same-origin", body: addressApiBody(data, addr.address_id)
        }).then(function (r) { return r.json(); }).then(function (res) {
          if (!res.ok) { pailaFieldError(document.getElementById("faFormError"), document.getElementById("addressForm"), res.error || "Could not update address."); return; }
          ADDRESSES[idx].type = data.type;
          ADDRESSES[idx].name = data.name;
          ADDRESSES[idx].phone = data.phone;
          ADDRESSES[idx].address = data.address;
          ADDRESSES[idx].street = data.street;
          ADDRESSES[idx].city = data.city;
          ADDRESSES[idx].zip = data.zip;
          renderAddresses();
          closeModal();
          showToast(data.type + " address updated");
        });
      });
    }
  });

  /* ── Complaints & Support ──────────────────────────────────── */
  function renderComplaints(filter) {
    filter = filter || "all";
    var list = document.getElementById("complaintsList");
    var data = COMPLAINTS.filter(function (c) { return filter === "all" || c.status === filter; });

    if (!data.length) {
      list.innerHTML = emptyState(
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3ZM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3Z"/></svg>',
        "No complaints yet", "Complaints you raise will show up here with their status."
      );
      return;
    }

    list.innerHTML = data.map(function (c) {
      var o = c.order_id ? findOrder(c.order_id) : null;
      return '<details class="pd-cmp" open><summary>' +
        '<span class="pd-order-thumb">' + thumb((o && o.lines[0]) || {}) + '</span>' +
        '<span class="pd-cmp-main"><b>#' + esc(c.id) + '</b><span class="pd-order-meta">' + esc(c.date) + '</span></span>' +
        statusBadge(c.status) + '<span class="pd-cmp-chev" aria-hidden="true"></span></summary>' +
        '<div class="pd-cmp-body"><div><b>Issue:</b> ' + esc(c.issue) + '</div>' +
          (c.details ? '<div>' + esc(c.details) + '</div>' : '') +
          (o ? '<div class="pd-order-meta">Order #' + esc(o.id) + '</div>' : '') +
        '</div></details>';
    }).join("");
  }

  document.getElementById("supportTabs").addEventListener("click", function (e) {
    var btn = e.target.closest(".pd-tab");
    if (!btn) return;
    this.querySelectorAll(".pd-tab").forEach(function (t) { t.classList.remove("is-active"); });
    btn.classList.add("is-active");
    renderComplaints(btn.dataset.filter);
  });

  function resetComplaintsTabToAll() {
    var tabs = document.getElementById("supportTabs");
    tabs.querySelectorAll(".pd-tab").forEach(function (t) { t.classList.toggle("is-active", t.dataset.filter === "all"); });
  }

  document.getElementById("newComplaintBtn").addEventListener("click", function () {
    var orderOptions = ORDERS.map(function (o) { return '<option value="' + o.order_id + '">#' + esc(o.id) + '</option>'; }).join("");
    var html =
      '<h3>New Complaint</h3>' +
      '<p class="pd-subtle">Tell us what went wrong and we\u2019ll take a look.</p>' +
      '<form id="complaintForm">' +
        '<div class="pd-field"><label for="fcOrder">Related Order (optional)</label>' +
          '<select id="fcOrder"><option value="">\u2014 Select order \u2014</option>' + orderOptions + '</select></div>' +
        '<div class="pd-field"><label for="fcIssue">Issue</label><input id="fcIssue" type="text" placeholder="e.g. Damaged Product" required></div>' +
        '<div class="pd-field"><label for="fcDetails">Details</label><textarea id="fcDetails" placeholder="Describe the issue..."></textarea></div>' +
        '<div class="pd-modal-actions">' +
          '<button type="button" class="pd-btn pd-btn-cancel" id="complaintCancel">Cancel</button>' +
          '<button type="submit" class="pd-btn">Submit Complaint</button>' +
        '</div>' +
      '</form>';
    openModal(html, "#fcIssue");

    document.getElementById("complaintCancel").addEventListener("click", closeModal);
    document.getElementById("complaintForm").addEventListener("submit", function (e) {
      e.preventDefault();
      var issue   = document.getElementById("fcIssue").value.trim();
      var details = document.getElementById("fcDetails").value.trim();
      var orderSel = document.getElementById("fcOrder").value;
      if (!issue) return;

      fetch("api-complaint-add.php", {
        method: "POST", credentials: "same-origin",
        body: JSON.stringify({ issue: issue, details: details, order_id: orderSel || null })
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) { showToast(res.error || "Could not submit complaint."); return; }
        COMPLAINTS.unshift({
          id: "CMP-" + String(res.complaint_id).padStart(5, "0"),
          date: formatToday(), issue: issue, details: details, order_id: Number(orderSel), status: "open"
        });
        resetComplaintsTabToAll();
        renderComplaints("all");
        closeModal();
        showToast("Complaint submitted");
      });
    });
  });

  /* ── Settings toggles + Change Password ───────────────────────── */
  document.querySelectorAll(".pd-toggle").forEach(function (t) {
    t.addEventListener("click", function () { t.classList.toggle("is-on"); });
  });

  document.getElementById("changePasswordBtn").addEventListener("click", function () {
    var html =
      '<h3>Change Password</h3>' +
      '<p class="pd-subtle">Choose a strong password you don\u2019t use elsewhere.</p>' +
      '<form id="pwForm">' +
        '<div class="pd-field"><label for="pwCurrent">Current Password</label><span class="pd-pw"><input id="pwCurrent" type="password" required><button type="button" class="pd-eye" aria-label="Show password" aria-pressed="false">&#128065;</button></span></div>' +
        '<div class="pd-field"><label for="pwNew">New Password</label><span class="pd-pw"><input id="pwNew" type="password" required minlength="8"><button type="button" class="pd-eye" aria-label="Show password" aria-pressed="false">&#128065;</button></span></div>' +
        '<div class="pd-field"><label for="pwConfirm">Confirm New Password</label><span class="pd-pw"><input id="pwConfirm" type="password" required minlength="8"><button type="button" class="pd-eye" aria-label="Show password" aria-pressed="false">&#128065;</button></span></div>' +
        '<div class="pd-modal-actions">' +
          '<button type="button" class="pd-btn pd-btn-cancel" id="pwCancel">Cancel</button>' +
          '<button type="submit" class="pd-btn">Update Password</button>' +
        '</div>' +
      '</form>';
    openModal(html, "#pwCurrent");
    document.getElementById("pwCancel").addEventListener("click", closeModal);
    document.querySelectorAll(".pd-eye").forEach(function (b) {
      b.onclick = function () {
        var i = b.previousElementSibling, show = i.type === "password";
        i.type = show ? "text" : "password"; b.setAttribute("aria-pressed", show);
      };
    });
    var pwNew = document.getElementById("pwNew"), pwConf = document.getElementById("pwConfirm");
    pwNew.oninput = pwConf.oninput = function () {
      pwConf.setCustomValidity(pwConf.value && pwConf.value !== pwNew.value ? "Passwords don't match" : "");
    };
    document.getElementById("pwForm").addEventListener("submit", function (e) {
      e.preventDefault();
      var current    = document.getElementById("pwCurrent").value;
      var next       = document.getElementById("pwNew").value;
      var confirmVal = document.getElementById("pwConfirm").value;
      if (next !== confirmVal) {
        showToast("Passwords don't match");
        return;
      }
      var save = e.target.querySelector("[type=submit]");
      save.disabled = true; save.textContent = "Saving…";
      function retry() { save.disabled = false; save.textContent = "Update Password"; }
      fetch("api-change-password.php", {
        method: "POST", credentials: "same-origin",
        body: JSON.stringify({ current_password: current, new_password: next })
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) { retry(); showToast(res.error || "Could not update password.", "error"); return; }
        closeModal();
        showToast("Password updated successfully", "success");
      }).catch(function () { retry(); showToast("Could not update password. Please try again.", "error"); });
    });
  });

  /* ────────────────────────────────────────────────────────────────
     ROUTER
  ──────────────────────────────────────────────────────────────── */
  var VALID_SECTIONS = ["orders", "tracking", "wishlist", "addresses", "support", "settings"];
  var SECTION_TITLES = {
    orders: "My Orders", tracking: "Order Tracking", wishlist: "Wishlist",
    addresses: "Saved Addresses", support: "Complaints & Support", settings: "Account Settings"
  };

  var renderedOnce = {};

  function showSection(name) {
    if (VALID_SECTIONS.indexOf(name) === -1) name = "orders";

    document.querySelectorAll(".pd-section").forEach(function (s) {
      s.classList.toggle("is-active", s.dataset.section === name);
    });
    document.querySelectorAll(".pd-nav-item").forEach(function (n) {
      var active = n.dataset.section === name;
      n.classList.toggle("is-active", active);
      if (active) { n.setAttribute("aria-current", "page"); } else { n.removeAttribute("aria-current"); }
    });
    document.getElementById("pdMobileTitle").textContent = SECTION_TITLES[name];

    if (!renderedOnce[name]) {
      if (name === "orders") renderOrders("all");
      if (name === "tracking") renderTracking();
      if (name === "wishlist") renderWishlist();
      if (name === "addresses") renderAddresses();
      if (name === "support") renderComplaints("all");
      renderedOnce[name] = true;
    }

    closeMobileDrawer();
    closeAccountDropdown();
  }

  function navigateTo(name) {
    if (location.hash !== "#" + name) {
      location.hash = name;
    } else {
      showSection(name);
    }
  }

  function currentSectionFromHash() {
    return (location.hash || "#orders").replace("#", "");
  }

  window.addEventListener("hashchange", function () { showSection(currentSectionFromHash()); });

  document.body.addEventListener("click", function (e) {
    var link = e.target.closest('a[href^="#"]');
    if (!link) return;
    var name = link.getAttribute("href").replace("#", "");
    if (VALID_SECTIONS.indexOf(name) === -1) return;
    e.preventDefault();
    navigateTo(name);
  });

  document.getElementById("topbarWishlistBtn").addEventListener("click", function () { navigateTo("wishlist"); });
  document.getElementById("mobileWishlistBtn").addEventListener("click", function () { navigateTo("wishlist"); });
  document.getElementById("topbarCartBtn").addEventListener("click", function () { location.href = "../cart.php"; });
  document.getElementById("mobileCartBtn").addEventListener("click", function () { location.href = "../cart.php"; });

  /* ── Mobile drawer ──────────────────────────────────────────── */
  var sidebar = document.getElementById("pdSidebar");
  var scrim = document.getElementById("pdScrim");
  function openMobileDrawer() { sidebar.classList.add("is-open"); scrim.classList.add("is-open"); }
  function closeMobileDrawer() { sidebar.classList.remove("is-open"); scrim.classList.remove("is-open"); }
  document.getElementById("pdDrawerOpen").addEventListener("click", openMobileDrawer);
  scrim.addEventListener("click", closeMobileDrawer);

  /* ── Account dropdown ──────────────────────────────────────────── */
  var accountArea = document.getElementById("pdAccountArea");
  var accountTrigger = document.getElementById("pdAccountTrigger");
  function closeAccountDropdown() {
    accountArea.classList.remove("is-open");
    accountTrigger.setAttribute("aria-expanded", "false");
  }
  accountTrigger.addEventListener("click", function (e) {
    e.stopPropagation();
    var willOpen = !accountArea.classList.contains("is-open");
    accountArea.classList.toggle("is-open", willOpen);
    accountTrigger.setAttribute("aria-expanded", willOpen ? "true" : "false");
  });
  document.addEventListener("click", function (e) {
    if (!accountArea.contains(e.target)) closeAccountDropdown();
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") {
      closeAccountDropdown();
      closeModal();
    }
  });

  document.getElementById("pdLogout").addEventListener("click", doLogout);
  document.getElementById("ddLogoutBtn").addEventListener("click", doLogout);
  function doLogout() {
    // Real logout endpoint. dashboard.php lives in /user/, so the
    // path must go up one level to reach /auth/logout.php.
    location.href = "../auth/logout.php";
  }

  /* ── Init ───────────────────────────────────────────────────── */
  updateWishlistBadges();
  updateCartBadges();
  (function openTrackedOrderFromQuery() {
    var wanted = new URLSearchParams(location.search).get("track");
    if (!wanted) return;
    var match = ORDERS.filter(function (o) { return String(o.order_id) === wanted; })[0];
    if (!match) return;                       // unknown / not this customer's order: fall back to default view
    TRACKED_ORDER = match;
    if (location.hash !== "#tracking") location.hash = "tracking";
  })();
  showSection(currentSectionFromHash());
  askRiderRating();

  /*
    TODO: session check, matching your existing account-section.html pattern —
    swap the hardcoded "Dipesh Gurung" placeholder above for the real user:

    fetch("auth/check-session.php", { credentials: "same-origin" })
      .then(r => r.json())
      .then(function (data) {
        if (!data.loggedIn) { location.href = "login/index.php"; return; }
        var first = (data.fullName || "").trim().split(" ")[0] || "there";
        document.getElementById("pdFirstName").textContent = first;
        document.getElementById("pdDdName").textContent = data.fullName || "Account";
        document.getElementById("pdDdEmail").textContent = data.email || "";
      });
  */
})();
</script>

<script>window.PAILA_BASE='../';</script>
<script src="../assets/js/paila-location.js?v=20261231"></script>
<script src="../assets/js/paila-customer-shell.js?v=20261221"></script>
</body>
</html>
