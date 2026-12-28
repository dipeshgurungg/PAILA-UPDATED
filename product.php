<?php
// Same template as product-detail.php; this URL is what the live catalogue links to.
if (!isset($_GET['demo'])) $_GET['id'] = (int) ($_GET['id'] ?? 0);
require __DIR__ . '/product-detail.php';
