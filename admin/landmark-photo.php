<?php
/** Delivery photos show a customer's home, so only a signed-in Admin can read them. */
require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/../config/order.php';
admin_user();
$id = (int) ($_GET['order'] ?? 0);
$file = basename((string) (paila_snapshots([$id])[$id]['landmark_photo'] ?? ''));
$type = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)] ?? null;
if (!$type || !is_file(PAILA_PHOTO_DIR . "/$file")) { http_response_code(404); exit('No photo.'); }
header("Content-Type: $type");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile(PAILA_PHOTO_DIR . "/$file");
