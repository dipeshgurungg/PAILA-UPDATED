<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/esewa.php';
$payment = null;
try { $data = esewa_decode_return((string)($_GET['data'] ?? '')); $payment = db_row("SELECT p.payment_id,p.order_id,p.payment_status FROM payments p WHERE p.payment_method='esewa' AND p.transaction_id=? LIMIT 1", [(string)$data['transaction_uuid']]); } catch (Throwable $e) { }
if (!$payment && isset($_GET['order'], $_GET['token'])) {
    $candidate = db_row("SELECT p.payment_id,p.order_id,p.payment_status,p.transaction_id FROM payments p WHERE p.order_id=? AND p.payment_method='esewa' LIMIT 1", [(int)$_GET['order']]);
    if ($candidate && hash_equals(hash_hmac('sha256', $candidate['order_id'] . '|' . $candidate['transaction_id'], esewa_config()['secret_key']), (string)$_GET['token'])) $payment = $candidate;
}
// A return URL is not proof of anything: never cancel or restock here. Admin verifies with eSewa first.
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Payment not completed | PAILA</title></head><body><main><h1>Payment not completed</h1><p>Your eSewa payment was cancelled or was not completed. No successful payment has been recorded. Your order is held for 30 minutes, then cancelled if eSewa shows no payment.</p><p><a href="../checkout.php">Try again</a></p></main></body></html>
