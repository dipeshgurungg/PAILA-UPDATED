<?php
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/esewa.php';
require_once __DIR__ . '/../config/order.php';
function out(int $code, array $body): never { http_response_code($code); echo json_encode($body); exit; }
// JSON-only POST: a cross-site form cannot send this content type.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) out(405, ['ok' => false, 'error' => 'Invalid request.']);
$id = (int) (json_body()['order_id'] ?? 0);
try {
    paila_cancel_order($id, $userId);
    out(200, ['ok' => true]);
} catch (PailaOrderError $e) {
    out($e->status, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    db_log('api-order-cancel', $e);
    out(500, ['ok' => false, 'error' => 'Could not cancel the order. Please try again.']);
}
