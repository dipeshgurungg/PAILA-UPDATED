<?php
require_once __DIR__ . '/config/products.php';

$limit = isset($_GET['limit']) ? max(1, min(60, (int) $_GET['limit'])) : 0;
$items = paila_new_arrivals($limit);

if (isset($_GET['fragment'])) {            // cards only: the homepage carousel reuses this exact markup
    header('Content-Type: text/html; charset=utf-8');
    foreach ($items as $p) echo paila_card($p);
    exit;
}
$n = count($items);
?><!doctype html>
<html lang="en">
<head><script src="assets/js/paila-csrf.js"></script>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>New Arrivals | PAILA</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"><link rel="shortcut icon" href="assets/images/logos/paila.png" type="image/png">
<link rel="stylesheet" href="assets/css/paila-customer-mobile.css?v=20270117">
<link rel="stylesheet" href="assets/css/paila-cards.css?v=20270117">
</head>
<body class="pa-page">
<header class="pa-top">
  <a class="pa-brand" href="index.html" aria-label="PAILA home"><img src="assets/images/logos/paila-mark.png" alt="" width="30" height="34"><span>PAILA</span></a>
  <nav class="pa-links" aria-label="Quick links"><a href="wishlist.php">Wishlist</a><a href="cart.php">Cart</a></nav>
</header>
<main class="pa-main">
  <script src="assets/js/paila-from-home.js?v=20270101"></script><a class="paila-back paila-back-trail" href="index.html"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12H4m6-6-6 6 6 6"/></svg>Back to Home</a><nav class="pa-crumbs paila-trail" aria-label="Breadcrumb"><a href="index.html">Home</a> <span aria-hidden="true">/</span> <span aria-current="page">New Arrivals</span></nav>
  <h1 class="pa-h1">New Arrivals</h1>
  <p class="pa-count"><?= $n ?> product<?= $n === 1 ? '' : 's' ?></p>
  <?php if ($n === 0): ?>
    <p class="pa-empty">No new arrivals right now. <a href="index.html">Continue shopping</a></p>
  <?php else: ?>
    <div class="paila-grid"><?php foreach ($items as $p) echo paila_card($p); ?></div>
  <?php endif; ?>
  <a class="pa-back" href="index.html">&larr; Continue shopping</a>
</main>
<script src="assets/js/paila-auth-guard.js?v=20261221"></script>
<script src="assets/js/paila-toast.js?v=20261231e"></script>
<script src="assets/js/paila-shop.js?v=20261221"></script>
<script src="assets/js/paila-customer-shell.js?v=20261221"></script>
<script src="catalog-data.php"></script>
<script src="assets/js/paila-demo-catalog.js?v=20270102-price2"></script></body>
</html>
