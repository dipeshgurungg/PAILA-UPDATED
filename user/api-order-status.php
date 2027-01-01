<?php
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/order.php';
require_once __DIR__ . '/../config/rider_ratings.php';
header('Cache-Control: no-store');

// Only the signed-in customer's rows are ever read; nothing from the request is used.
$statuses = $details = [];
$riders = paila_order_riders($userId);
foreach (db_all('SELECT * FROM orders WHERE user_id=?', [$userId]) as $o) {
    $statuses[$o['order_id']] = PAILA_CUSTOMER_STATUS[$o['order_status']] ?? 'placed';
    $details[$o['order_id']] = ['times' => paila_order_times($o), 'rider' => $riders[$o['order_id']] ?? null,
        'code' => $o['order_status'] === 'out_for_delivery' ? paila_delivery_code((int) $o['order_id']) : null];
}
echo json_encode(['ok' => true, 'statuses' => (object) $statuses, 'details' => (object) $details]);
