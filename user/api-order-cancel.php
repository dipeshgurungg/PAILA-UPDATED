<?php
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/esewa.php';
require_once __DIR__ . '/../config/order.php';
function out(int $code, array $body): never { http_response_code($code); echo json_encode($body); exit; }
// JSON-only POST: a cross-site form cannot send this content type.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) out(405, ['ok' => false, 'error' => 'Invalid request.']);
$body = json_body();
$id = (int) ($body['order_id'] ?? 0);
$reason = $body['reason'] ?? '';
$remarks = is_string($body['remarks'] ?? null) ? trim($body['remarks']) : '';
if (!in_array($reason, PAILA_CANCEL_REASONS, true)) out(422, ['ok' => false, 'error' => 'Please select a cancellation reason.']);
try {
    paila_cancel_order($id, $userId, $remarks === '' ? $reason : "$reason: $remarks");
    out(200, ['ok' => true]);
} catch (PailaOrderError $e) {
    out($e->status, ['ok' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    db_log('api-order-cancel', $e);
    out(500, ['ok' => false, 'error' => 'Could not cancel the order. Please try again.']);
}
