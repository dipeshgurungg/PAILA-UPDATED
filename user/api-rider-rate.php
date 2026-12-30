<?php
/** PAILA — rate the rider of a delivered order (once per order). */
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/rider_ratings.php';

$fail = function (int $code, string $msg) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; };
// JSON-only, which also blocks cross-site form posts.
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) $fail(415, 'Unsupported request.');
$b = json_body();
$orderId = (int) ($b['order_id'] ?? 0);
$rating  = (int) ($b['rating'] ?? 0);
if ($rating < 1 || $rating > 5) $fail(422, 'Please choose a rating from 1 to 5.');

try {
    paila_ensure_rider_ratings();
    $order = db_row("SELECT rider_id FROM orders WHERE order_id = ? AND user_id = ? AND order_status = 'delivered' AND rider_id IS NOT NULL", [$orderId, $userId]);
    if (!$order) $fail(404, 'This delivery cannot be rated.');
    if (db_row('SELECT order_id FROM rider_ratings WHERE order_id = ?', [$orderId])) $fail(409, 'You have already rated this delivery.');
    db_exec('INSERT INTO rider_ratings (order_id, rider_id, rating) VALUES (?, ?, ?)', [$orderId, (int) $order['rider_id'], $rating]);
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    db_log('rider-rate', $e);
    $fail(500, 'Could not save your rating. Please try again.');
}
