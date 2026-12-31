<?php
require_once __DIR__ . '/auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$rider = current_rider();
if (!$rider) { http_response_code(401); exit(json_encode(['ok' => false, 'error' => 'Please sign in as a rider.'])); }

$orders = db_all(
    "SELECT o.order_id, o.order_status, o.total_amount, o.placed_at, o.assigned_at, o.accepted_at,
            o.out_for_delivery_at, o.delivered_at, p.payment_method, p.payment_status,
            a.recipient_name, a.recipient_phone, a.street_address, a.tole, a.city, a.landmark,
            a.delivery_note, a.latitude, a.longitude,
            COALESCE((SELECT SUM(rr.refund_amount) FROM return_requests rr
                      JOIN order_items i ON i.order_item_id = rr.order_item_id
                      WHERE i.order_id = o.order_id AND rr.refunded_at IS NOT NULL), 0) AS refunded
     FROM orders o
     LEFT JOIN payments p ON p.order_id = o.order_id
     LEFT JOIN order_address_snapshots a ON a.order_id = o.order_id
     WHERE o.rider_id = ?
     ORDER BY o.placed_at DESC",
    [$rider['rider_id']]
);

$items = [];
foreach (db_all(
    "SELECT i.order_id, i.product_name, i.color_name, i.size_value, i.quantity
     FROM order_items i JOIN orders o ON o.order_id = i.order_id WHERE o.rider_id = ?",
    [$rider['rider_id']]
) as $i) $items[$i['order_id']][] = $i;
foreach ($orders as &$o) $o['items'] = $items[$o['order_id']] ?? [];
unset($o);

echo json_encode(['ok' => true, 'rider' => $rider, 'orders' => $orders], JSON_UNESCAPED_UNICODE);
