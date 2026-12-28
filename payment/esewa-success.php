<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/esewa.php';
require_once __DIR__ . '/../config/order.php';
function payment_error(string $message): never { http_response_code(400); exit('<!doctype html><title>Payment verification</title><p>' . htmlspecialchars($message) . '</p><p><a href="../checkout.php">Return to checkout</a></p>'); }
try {
    $data = esewa_decode_return((string)($_GET['data'] ?? ''));
    $payment = db_row("SELECT p.payment_id,p.order_id,p.payment_status,p.transaction_id,p.amount,o.total_amount,o.order_status FROM payments p JOIN orders o ON o.order_id=p.order_id WHERE p.payment_method='esewa' AND p.transaction_id=? LIMIT 1", [(string)$data['transaction_uuid']]);
    if (!$payment) payment_error('The payment reference was not found.');
    $amount = (float)str_replace(',', '', (string)$data['total_amount']);
    if ($data['status'] !== 'COMPLETE' || $data['product_code'] !== esewa_config()['product_code'] || abs($amount - (float)$payment['total_amount']) > 0.01) payment_error('eSewa payment details did not match this order.');
    $status = esewa_status($payment, (float)$payment['total_amount']);
    if (($status['status'] ?? '') !== 'COMPLETE' || ($status['product_code'] ?? '') !== esewa_config()['product_code'] || ($status['transaction_uuid'] ?? '') !== $payment['transaction_id'] || abs((float)($status['total_amount'] ?? -1) - (float)$payment['total_amount']) > 0.01) payment_error('eSewa could not confirm this payment yet. Please contact support with your transaction reference.');
    getDB()->begin_transaction();
    db_exec("UPDATE payments SET payment_status='paid', paid_at=NOW() WHERE payment_id=? AND payment_status IN ('pending','failed')", [(int)$payment['payment_id']]); // transaction_id stays: status checks need it
    getDB()->commit();
    // Paid after the order was cancelled: record the refund separately, so a failure here keeps the payment.
    try {
        getDB()->begin_transaction();
        $payment['order_status'] = db_val('SELECT order_status FROM orders WHERE order_id=? FOR UPDATE', [(int)$payment['order_id']]);
        if ($payment['order_status'] === 'cancelled') paila_flag_refund((int)$payment['order_id']);
        getDB()->commit();
    } catch (Throwable $e) { getDB()->rollback(); error_log('PAILA late payment refund: ' . $e->getMessage()); }
    if ($payment['order_status'] === 'cancelled') payment_error('Payment received, but this order is cancelled. Please contact support with your transaction reference.');
    header('Location: ../order-confirmation.php?order=' . (int)$payment['order_id']); exit;
} catch (Throwable $e) { if (getDB()->errno === 0) { } payment_error('Payment verification failed. No order was marked as paid.'); }
