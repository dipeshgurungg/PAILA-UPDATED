<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/esewa.php';
if (!is_logged_in()) { header('Location: ../login/index.php'); exit; }
$orderId = (int)($_GET['order_id'] ?? 0); $user = get_session_user();
$row = db_row("SELECT o.order_id,o.total_amount,p.transaction_id,p.payment_status FROM orders o JOIN payments p ON p.order_id=o.order_id WHERE o.order_id=? AND o.user_id=? AND p.payment_method='esewa' LIMIT 1", [$orderId, (int)$user['user_id']]);
if (!$row || $row['payment_status'] !== 'pending' || !preg_match('/^[A-Za-z0-9-]+$/', (string)$row['transaction_id'])) { http_response_code(404); exit('This eSewa payment is no longer available.'); }
$cfg = esewa_config(); $amount = number_format((float)$row['total_amount'], 2, '.', '');
$failureToken = hash_hmac('sha256', $row['order_id'] . '|' . $row['transaction_id'], $cfg['secret_key']);
$fields = ['amount'=>$amount,'tax_amount'=>'0','total_amount'=>$amount,'transaction_uuid'=>$row['transaction_id'],'product_code'=>$cfg['product_code'],'product_service_charge'=>'0','product_delivery_charge'=>'0','success_url'=>esewa_public_url('/payment/esewa-success.php'),'failure_url'=>esewa_public_url('/payment/esewa-failure.php?order=' . $row['order_id'] . '&token=' . $failureToken),'signed_field_names'=>'total_amount,transaction_uuid,product_code'];
$fields['signature'] = esewa_signature($fields, $fields['signed_field_names'], $cfg['secret_key']);
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Redirecting to eSewa | PAILA</title></head><body><p>Redirecting securely to eSewa…</p><form id="esewa" method="post" action="<?= htmlspecialchars($cfg['form_url'], ENT_QUOTES) ?>"><?php foreach ($fields as $name=>$value): ?><input type="hidden" name="<?= htmlspecialchars($name, ENT_QUOTES) ?>" value="<?= htmlspecialchars($value, ENT_QUOTES) ?>"><?php endforeach; ?></form><script>document.getElementById('esewa').submit()</script></body></html>
