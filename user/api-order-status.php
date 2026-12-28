<?php
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/order.php';
header('Cache-Control: no-store');

// Only the signed-in customer's rows are ever read; nothing from the request is used.
$statuses = [];
foreach (db_all('SELECT order_id, order_status FROM orders WHERE user_id=?', [$userId]) as $o) {
    $statuses[$o['order_id']] = PAILA_CUSTOMER_STATUS[$o['order_status']] ?? 'placed';
}
echo json_encode(['ok' => true, 'statuses' => (object) $statuses]);
