<?php
require_once __DIR__ . '/config/session.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/order.php';
if (!is_logged_in()) { header('Location: login/index.php'); exit; }

$user    = get_session_user();
$orderId = (int) ($_GET['order'] ?? 0);

// Ownership is enforced in the query: a customer can only ever load their own order.
$order = db_row(
    'SELECT o.order_id, o.placed_at, o.subtotal, o.automatic_discount_amount, o.coupon_discount_amount,
            o.delivery_fee, o.total_amount, o.payment_method, o.order_status,
            a.recipient_name, a.recipient_phone, a.street_address, a.city, p.payment_status
       FROM orders o
       JOIN addresses a ON a.address_id = o.address_id
       JOIN payments  p ON p.order_id   = o.order_id
      WHERE o.order_id = ? AND o.user_id = ? LIMIT 1',
    [$orderId, (int) $user['user_id']]
);
if (!$order) { http_response_code(404); exit('Order not found.'); }
$order = paila_with_snapshots([$order])[0]; // address as ordered

$items = db_all(
    'SELECT product_name, color_name, size_value, quantity, unit_price, subtotal,
            (SELECT v.product_id FROM product_variants v WHERE v.variant_id=order_items.variant_id) AS product_id
       FROM order_items WHERE order_id = ?', [$orderId]
);

function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function npr($v): string {
    $v = (float) $v;
    return 'Rs. ' . number_format($v, 2);
}

$isCod     = $order['payment_method'] === 'cod';
$status    = $order['order_status'];
$payStatus = $order['payment_status'];
$cancelled = $status === 'cancelled';
$total     = npr($order['total_amount']);
$orderRef  = 'PAI-' . str_pad((string) $order['order_id'], 5, '0', STR_PAD_LEFT); // same ID format as My Orders

// Headline reflects what the backend actually knows. eSewa is only "confirmed" once payment_status = paid.
if ($cancelled) {
    $tone = 'bad';  $title = 'Order cancelled';
    $lead = 'This order was cancelled.'; $badge = $isCod ? 'Cash on Delivery' : 'eSewa';
} elseif ($isCod) {
    $tone = 'ok';   $title = 'Order Placed!';
    $lead = 'Thank you for shopping with us.'; $badge = 'Cash on Delivery';
} elseif ($payStatus === 'paid') {
    $tone = 'ok';   $title = 'Payment Confirmed!';
    $lead = 'Your eSewa payment was verified. Thank you for shopping with us.'; $badge = 'Paid with eSewa';
} elseif ($payStatus === 'failed') {
    $tone = 'bad';  $title = 'Payment failed';
    $lead = 'eSewa did not confirm this payment, so the order is not being processed.'; $badge = 'eSewa payment failed';
} else {
    $tone = 'wait'; $title = 'Order received';
    $lead = 'We have not received payment confirmation from eSewa yet.'; $badge = 'eSewa payment pending';
}

$amountLabel = ($isCod && $payStatus !== 'paid') ? 'Amount to Pay' : (($payStatus === 'paid') ? 'Amount Paid' : 'Order Total');

if ($isCod && !$cancelled): ?><!doctype html>
<html lang="en">
<head><script src="assets/js/paila-csrf.js"></script>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Order Confirmed! | PAILA</title>
<link rel="shortcut icon" href="assets/images/logos/paila.png" type="image/png">
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;display:grid;place-items:center;padding:16px;background:#f7fbfc;font:16px/1.45 Inter,system-ui,-apple-system,"Segoe UI",Arial,sans-serif;color:#1f2937}
.card{position:relative;overflow:hidden;width:100%;max-width:420px;background:#fff;border-radius:24px;padding:28px 18px 56px;text-align:center;box-shadow:0 12px 40px rgba(20,110,80,.14)}
svg{fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.x{position:absolute;top:14px;right:14px;width:36px;height:36px;display:grid;place-items:center;color:#7b7f8c;z-index:1}
.x svg{width:22px;height:22px}
.hero{display:block;width:100%;max-width:300px;height:auto;margin:0 auto 8px;stroke:none;overflow:visible}
.hero .o{transform-box:fill-box;transform-origin:center}
h1{margin:0 0 4px;font-size:29px;line-height:1.2;color:#05372a}
.lead{margin:0 0 20px;color:#6b7280}
.facts{display:grid;grid-template-columns:1fr 1fr;background:#f4fbf6;border:1px solid #e6f4ea;border-radius:18px;padding:14px 0;text-align:left}
.fact{display:flex;align-items:center;gap:10px;padding:0 12px;min-width:0}
.fact+.fact{border-left:1px solid #dbe3de}
.ic{flex:none;width:42px;height:42px;border-radius:50%;background:#ddf4e3;color:#15892f;display:grid;place-items:center}
.ic svg{width:22px;height:22px}
.fact small{display:block;font-size:12px;color:#6b7280;white-space:nowrap}
.fact strong{display:block;font-size:16px;white-space:nowrap}
.pill{display:inline-flex;align-items:center;gap:10px;margin:14px 0 20px;padding:10px 34px;border-radius:999px;background:#e9f9ed;color:#15892f;font-weight:700;font-size:14px}
.pill svg{width:22px;height:22px}
.btn{position:relative;display:flex;align-items:center;justify-content:center;gap:12px;min-height:50px;border:1.5px solid #178a32;border-radius:999px;font-weight:700;text-decoration:none;margin-top:10px;color:#178a32}
.btn svg{width:22px;height:22px}
.primary{background:linear-gradient(#24933a,#1b7f30);color:#fff}
.primary .go{position:absolute;right:16px}
@media (hover:hover){
.alt:hover{background:#f4fbf6}}
a:focus-visible{outline:3px solid #86d59a;outline-offset:2px}
.wave{position:absolute;left:0;bottom:0;width:100%;height:44px;stroke:none;pointer-events:none}
@media (max-width:360px){.facts{grid-template-columns:1fr;gap:12px}.fact+.fact{border-left:0}}
@media (prefers-reduced-motion:no-preference){
.halo{animation:pop .5s ease-out both,pulse 2s ease-out 1.2s infinite}
.disc{animation:pop .5s cubic-bezier(.2,.9,.3,1.5) .1s both}
.check{stroke-dasharray:1;animation:draw .45s ease-out .55s both}
.bit{animation:burst .6s cubic-bezier(.2,.9,.3,1.3) .6s both}
@keyframes pop{from{transform:scale(0);opacity:0}to{transform:scale(1);opacity:1}}
@keyframes pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.08)}}
@keyframes draw{from{stroke-dashoffset:1;opacity:0}1%{opacity:1}to{stroke-dashoffset:0}}
@keyframes burst{from{transform:translate(var(--x),var(--y)) scale(0);opacity:0}to{transform:none;opacity:1}}
}
</style>
</head>
<body>
<main class="card" aria-labelledby="ttl">
  <a class="x" href="index.html" aria-label="Close"><svg viewBox="0 0 24 24"><path d="M5 5l14 14M19 5L5 19"/></svg></a>
  <svg class="hero" viewBox="0 0 300 130" aria-hidden="true">
    <path fill="#f0fcf3" d="M10 100C10 55 90 18 150 20s140 30 140 62-80 8-140 18S10 135 10 100z"/>
    <g class="o halo"><circle cx="150" cy="62" r="60" fill="#e4f8e8"/><circle cx="150" cy="62" r="50" fill="#d3f2da"/></g>
    <circle class="o disc" cx="150" cy="62" r="41" fill="#2fac43"/>
    <path class="check" pathLength="1" d="M132 63l13 13 24-26" style="fill:none;stroke:#fff;stroke-width:9"/>
    <g style="stroke-width:7;stroke-linecap:round">
      <path class="bit" style="--x:60px;--y:30px;stroke:#2fac43" d="M61 24l9 10"/>
      <path class="bit" style="--x:70px;--y:8px;stroke:#fbc531" d="M40 48l14 7"/>
      <path class="bit" style="--x:50px;--y:-25px;stroke:#2fac43" d="M68 94l6-6"/>
      <path class="bit" style="--x:-50px;--y:40px;stroke:#2fac43" d="M221 20h.1"/>
      <path class="bit" style="--x:-70px;--y:12px;stroke:#fbc531" d="M237 54l15-9"/>
      <path class="bit" style="--x:-60px;--y:-20px;stroke:#37c653" d="M224 84l13 9"/>
    </g>
  </svg>
  <h1 id="ttl">Order Confirmed!</h1>
  <p class="lead">Thank you for shopping with us.</p>
  <div class="facts">
    <div class="fact">
      <span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 8h14l-1 12H6zM9 10V7a3 3 0 0 1 6 0v3"/></svg></span>
      <div><small>Order Number</small><strong>#<?= h($orderRef) ?></strong></div>
    </div>
    <div class="fact">
      <span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7l11-3v3M15 13.5h5"/></svg></span>
      <div><small><?= h($amountLabel) ?></small><strong><?= h($total) ?></strong></div>
    </div>
  </div>
  <span class="pill"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>Cash on Delivery</span>
  <a class="btn primary" href="user/dashboard.php?track=<?= (int) $order['order_id'] ?>#tracking">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-6.5 7-12a7 7 0 1 0-14 0c0 5.5 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg>Track My Order
    <svg class="go" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg></a>
  <a class="btn alt" href="index.html">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l-1 12H6zM9 10V7a3 3 0 0 1 6 0v3"/></svg>Continue Shopping</a>
  <svg class="wave" viewBox="0 0 420 44" preserveAspectRatio="none" aria-hidden="true"><path fill="#e3f7e8" d="M0 14C70-2 150 30 250 14s130-6 170-4v34H0z"/><path fill="#cdf0d6" opacity=".7" d="M0 30C80 6 180 44 280 30s100-16 140-10v24H0z"/></svg>
</main>
</body>
</html>
<?php exit; endif;

// "What's next" progress, driven by real order_status (placed → assigned/accepted → out_for_delivery → delivered).
$rank  = ['placed' => 0, 'confirmed' => 1, 'assigned' => 1, 'accepted' => 1, 'out_for_delivery' => 2, 'delivered' => 3][$status] ?? 0;
$steps = [
    ['Order placed',         'Your order has been received.',     true],
    ['Preparing your order', "We'll prepare your items.",         $rank >= 1],
    ['Out for delivery',     'Your rider will bring your order.', $rank >= 2],
];
$placedAt = date('M j, Y, g:i A', strtotime($order['placed_at']));
$discount = (float) $order['automatic_discount_amount'] + (float) $order['coupon_discount_amount'];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($title) ?> | PAILA</title>
<link rel="shortcut icon" href="assets/images/logos/paila.png" type="image/png">
<style>
:root{--blue:#0b47f5;--blue-dark:#0a37c4;--blue-soft:#eef3ff;--ink:#0b1b48;--muted:#5f6c8c;--line:#e3e9fb;
--ok:#16a34a;--ok-soft:#dcf7e5;--ok-ink:#0f7a38;--wait:#b45309;--wait-soft:#fef3c7;--bad:#dc2626;--bad-soft:#fee2e2}
*{box-sizing:border-box}
html{-webkit-text-size-adjust:100%}
body{margin:0;background:var(--blue-soft);color:var(--ink);font:16px/1.45 Inter,system-ui,-apple-system,"Segoe UI",Arial,sans-serif;
padding:max(16px,env(safe-area-inset-top)) 16px max(24px,env(safe-area-inset-bottom))}
.wrap{max-width:440px;margin:0 auto}
.brand{display:flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;color:var(--blue);margin:6px 0 14px}
.brand img{width:34px;height:34px;object-fit:contain}
.brand span{font-weight:900;font-size:26px;letter-spacing:-.01em}
.card{background:#fff;border:1px solid var(--line);border-radius:22px;padding:28px 22px 22px;box-shadow:0 12px 34px rgba(11,71,245,.09);position:relative;overflow:hidden}
.confetti i{position:absolute;width:8px;height:14px;border-radius:2px;opacity:.9}
.confetti i:nth-child(1){left:12%;top:34px;background:#fbbf24;transform:rotate(30deg)}
.confetti i:nth-child(2){left:24%;top:70px;background:#38bdf8;transform:rotate(-20deg)}
.confetti i:nth-child(3){left:6%;top:104px;background:#fb7185;transform:rotate(55deg)}
.confetti i:nth-child(4){right:14%;top:40px;background:#34d399;transform:rotate(-35deg)}
.confetti i:nth-child(5){right:26%;top:78px;background:#fbbf24;transform:rotate(20deg)}
.confetti i:nth-child(6){right:7%;top:112px;background:#60a5fa;transform:rotate(-50deg)}
.hero{text-align:center;position:relative}
.tick{width:84px;height:84px;margin:0 auto 14px;border-radius:50%;display:grid;place-items:center;background:var(--ok-soft)}
.tick b{width:62px;height:62px;border-radius:50%;display:grid;place-items:center;background:var(--ok)}
.tick svg{width:32px;height:32px;stroke:#fff;fill:none;stroke-width:3.4;stroke-linecap:round;stroke-linejoin:round}
.wait .tick{background:var(--wait-soft)}.wait .tick b{background:#f59e0b}
.bad .tick{background:var(--bad-soft)}.bad .tick b{background:var(--bad)}
h1{margin:0 0 4px;font-size:28px;line-height:1.15;font-weight:800;color:var(--ok)}
.wait h1{color:var(--wait)}.bad h1{color:var(--bad)}
.lead{margin:0 0 14px;color:var(--ink);font-size:15px}
.pill{display:inline-flex;align-items:center;gap:6px;background:var(--ok-soft);color:var(--ok-ink);border-radius:999px;padding:6px 14px;font-weight:700;font-size:14px}
.wait .pill{background:var(--wait-soft);color:var(--wait)}.bad .pill{background:var(--bad-soft);color:var(--bad)}
.pill svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.facts{display:grid;grid-template-columns:1fr 1fr;margin:22px 0 4px;background:var(--blue-soft);border:1px solid var(--line);border-radius:16px}
.fact{padding:14px 12px;display:flex;gap:8px;align-items:center;min-width:0}
.fact+.fact{border-left:1px solid var(--line)}
.fact .ic{flex:none;width:30px;height:30px;border-radius:10px;background:#dfe8ff;display:grid;place-items:center;color:var(--blue)}
.fact .ic svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.fact small{display:block;color:var(--muted);font-size:12px;white-space:nowrap}
.fact strong{display:block;font-size:16px;font-weight:800;color:var(--blue);white-space:nowrap}
h2{font-size:17px;margin:22px 0 12px}
ol{list-style:none;margin:0;padding:0}
.step{display:flex;gap:12px;padding-bottom:16px;position:relative}
.step:last-child{padding-bottom:0}
.step:not(:last-child)::before{content:"";position:absolute;left:15px;top:32px;bottom:2px;width:2px;background:var(--line)}
.dot{flex:none;width:32px;height:32px;border-radius:50%;display:grid;place-items:center;background:#e8edf9;color:#7b88a8}
.dot svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.step.done .dot{background:var(--ok);color:#fff}
.step b{display:block;font-size:15px}.step span{color:var(--muted);font-size:13.5px}
.btn{display:flex;align-items:center;justify-content:center;gap:8px;min-height:50px;border-radius:12px;font-weight:800;font-size:16px;text-decoration:none;margin-top:12px;border:1.5px solid var(--blue)}
.btn svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.primary{background:var(--blue);color:#fff}@media (hover:hover){.primary:hover{background:var(--blue-dark)}}
.alt{background:#fff;color:var(--blue)}@media (hover:hover){.alt:hover{background:var(--blue-soft)}}
.btn:focus-visible,summary:focus-visible,.brand:focus-visible{outline:3px solid #93b4ff;outline-offset:2px}
.note{display:flex;gap:8px;align-items:flex-start;justify-content:center;margin:16px 0 0;font-size:13px;color:var(--muted);text-align:left}
.note svg{flex:none;width:16px;height:16px;margin-top:1px;fill:none;stroke:var(--blue);stroke-width:2;stroke-linecap:round}
details{margin-top:14px;border-top:1px solid var(--line);padding-top:12px}
summary{cursor:pointer;font-weight:700;font-size:14px;color:var(--blue);list-style:none;display:flex;justify-content:space-between;min-height:32px;align-items:center}
summary::-webkit-details-marker{display:none}
summary::after{content:"+";font-size:20px;line-height:1}details[open] summary::after{content:"\2212"}
.line{display:flex;justify-content:space-between;gap:12px;padding:9px 0;border-bottom:1px solid #edf0f8;font-size:14px}
.line:last-child{border:0}.line small{display:block;color:var(--muted)}
.line.sum{font-weight:800;font-size:15px}.line .neg{color:var(--ok-ink)}
.addr{font-size:14px;color:var(--muted);padding:6px 0 0}.addr strong{color:var(--ink)}
@media (prefers-reduced-motion:no-preference){.tick{animation:pop .45s cubic-bezier(.2,.9,.3,1.3) both}@keyframes pop{from{transform:scale(.6);opacity:0}to{transform:none;opacity:1}}}
@media (max-width:360px){.facts{grid-template-columns:1fr}.fact+.fact{border-left:0;border-top:1px solid var(--line)}h1{font-size:25px}}
</style>
</head>
<body>
<main class="wrap">
  <a class="brand" href="index.html" aria-label="PAILA home"><img src="assets/images/logos/paila-full-dark.png" alt="PAILA" style="width:auto;height:42px"></a>

  <section class="card <?= h($tone) ?>" aria-labelledby="ttl">
    <?php if ($tone === 'ok'): ?><div class="confetti" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></div><?php endif; ?>
    <div class="hero">
      <div class="tick" aria-hidden="true"><b>
        <?php if ($tone === 'ok'): ?><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
        <?php elseif ($tone === 'wait'): ?><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>
        <?php else: ?><svg viewBox="0 0 24 24"><path d="M7 7l10 10M17 7L7 17"/></svg><?php endif; ?>
      </b></div>
      <h1 id="ttl"><?= h($title) ?></h1>
      <p class="lead"><?= h($lead) ?></p>
      <span class="pill">
        <?php if ($isCod): ?><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10h18M16 14.5h2"/></svg><?php endif; ?>
        <?= h($badge) ?>
      </span>
    </div>

    <div class="facts">
      <div class="fact">
        <span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h4"/></svg></span>
        <div><small>Order Number</small><strong>#<?= h($orderRef) ?></strong></div>
      </div>
      <div class="fact">
        <span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2zM4 7l11-3v3M16 14h2"/></svg></span>
        <div><small><?= h($amountLabel) ?></small><strong><?= h($total) ?></strong></div>
      </div>
    </div>

    <?php if (!$cancelled && ($isCod || $payStatus === 'paid' || $payStatus === 'pending')): ?>
    <h2>What&rsquo;s next?</h2>
    <ol>
      <?php foreach ($steps as $i => [$t, $d, $done]): ?>
      <li class="step<?= $done ? ' done' : '' ?>">
        <span class="dot" aria-hidden="true">
          <?php if ($done): ?><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
          <?php elseif ($i === 1): ?><svg viewBox="0 0 24 24"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9"/></svg>
          <?php else: ?><svg viewBox="0 0 24 24"><path d="M3 6h11v9H3zM14 9h4l3 3v3h-7M7 18.5a1.5 1.5 0 1 0 0 .01M17 18.5a1.5 1.5 0 1 0 0 .01"/></svg><?php endif; ?>
        </span>
        <div><b><?= h($t) ?></b><span><?= h($d) ?></span></div>
      </li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>

    <a class="btn primary" href="user/dashboard.php?track=<?= (int) $order['order_id'] ?>#tracking">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h11v9H3zM14 9h4l3 3v3h-7M7 18.5a1.5 1.5 0 1 0 0 .01M17 18.5a1.5 1.5 0 1 0 0 .01"/></svg>Track My Order</a>
    <a class="btn alt" href="index.html">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l-1 12H6zM9 8V6a3 3 0 0 1 6 0v2"/></svg>Continue Shopping</a>

    <?php if ($isCod && !$cancelled && $payStatus !== 'paid'): ?>
    <p class="note"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5v.01"/></svg>
      <span>Please pay <?= h($total) ?> in cash when your order arrives.</span></p>
    <?php endif; ?>

    <details>
      <summary>Order details</summary>
      <div class="addr"><strong>Placed:</strong> <?= h($placedAt) ?></div>
      <div class="addr"><strong>Deliver to:</strong> <?= h($order['recipient_name']) ?>, <?= h($order['recipient_phone']) ?><br>
        <?= h($order['street_address']) ?>, <?= h($order['city']) ?></div>
      <div style="margin-top:8px">
        <?php foreach ($items as $it): ?>
        <div class="line"><div><a href="product.php?id=<?= (int) $it['product_id'] ?>" style="color:inherit"><?= h($it['product_name']) ?></a> &times; <?= (int) $it['quantity'] ?>
          <?php $v = trim(($it['color_name'] ?? '') . ' ' . ($it['size_value'] ?? '')); if ($v !== ''): ?><small><?= h($v) ?></small><?php endif; ?></div>
          <div><?= h(npr($it['subtotal'])) ?></div></div>
        <?php endforeach; ?>
        <div class="line"><span>Subtotal</span><span><?= h(npr($order['subtotal'])) ?></span></div>
        <?php if ($discount > 0): ?><div class="line"><span>Discount</span><span class="neg">&minus;<?= h(npr($discount)) ?></span></div><?php endif; ?>
        <div class="line"><span>Delivery fee</span><span><?= h(npr($order['delivery_fee'])) ?></span></div>
        <div class="line sum"><span>Total</span><span><?= h($total) ?></span></div>
      </div>
    </details>
  </section>
</main>
</body>
</html>
