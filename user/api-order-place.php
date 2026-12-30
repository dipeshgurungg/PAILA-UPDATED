<?php
/** Customer order submission. Rules and SQL are in config/order.php. Needs the admin-operations schema. */
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/order.php';

function reply(int $code, array $body): never { http_response_code($code); echo json_encode($body); exit; }

// JSON-only POST: a cross-site form cannot send this content type.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) reply(405, ['ok' => false, 'error' => 'Invalid request.']);
if ($u['role'] !== 'customer') reply(403, ['ok' => false, 'error' => 'Only customer accounts can place orders.']);

$b = json_body();
if (!is_array($b['cart_item_ids'] ?? null)) $b['cart_item_ids'] = []; // never fall back to ordering the whole cart
$requestId = is_string($b['request_id'] ?? null) && preg_match('/^[A-Za-z0-9-]{8,64}$/', $b['request_id']) ? $b['request_id'] : '';
// PHP holds the session lock for the whole request, so a double click or retry waits and gets the first result.
if ($requestId && isset($_SESSION['orders_by_request'][$requestId])) reply(200, $_SESSION['orders_by_request'][$requestId]);

try {
    $result = ['ok' => true] + paila_place_order($userId, $b, paila_area_id());
    if (($b['payment_method'] ?? '') === 'cod') unset($_SESSION['checkout_draft']);
} catch (PailaOrderError $e) {
    reply($e->status, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    db_log('order-place', $e);
    reply(500, ['ok' => false, 'error' => 'Could not place the order. Please refresh and try again.']);
}

if ($requestId) $_SESSION['orders_by_request'] = array_slice(($_SESSION['orders_by_request'] ?? []) + [$requestId => $result], -20, null, true);
reply(200, $result);
