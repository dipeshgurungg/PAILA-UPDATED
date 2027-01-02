<?php
// Cancellations and manual eSewa refund records. No money is moved from here.
require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/../config/order.php';
require_once __DIR__ . '/../config/support.php';
require_once __DIR__ . '/includes/returns-data.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode(admin_safe($d), JSON_INVALID_UTF8_SUBSTITUTE); exit; }

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        admin_require_csrf();
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        if (!empty($b['return_id'])) {
            $error = admin_return_action((int) $u['user_id'], $b);
            reply($error ? ['ok' => false, 'error' => $error] : ['ok' => true], $error ? 409 : 200);
        }
        $id = (int) ($b['order_id'] ?? 0);
        $ref = trim((string) ($b['ref'] ?? ''));
        if (strlen($ref) < 4 || strlen($ref) > 150) reply(['ok' => false, 'error' => 'Enter the eSewa reference (4 to 150 characters).'], 422);
        $db = getDB();
        $db->begin_transaction();
        try {
            $p = db_row('SELECT p.*, o.order_status FROM payments p JOIN orders o ON o.order_id=p.order_id WHERE p.order_id=? FOR UPDATE', [$id]);
            $error = match (true) {
                !$p || $p['payment_method'] !== 'esewa' || $p['order_status'] !== 'cancelled' => 'Only a cancelled eSewa order can be refunded here.',
                $p['payment_status'] !== 'paid' || !$p['refund_due_at'] => 'No refund is due for this order.',
                round((float) ($b['amount'] ?? 0), 2) !== round((float) $p['amount'], 2) => 'Record the full amount. Partial refunds are not supported yet.',
                refund_reference_used($ref) => 'This reference is already recorded.',
                default => null,
            };
            if ($error) { $db->rollback(); reply(['ok' => false, 'error' => $error], 409); }
            db_exec("UPDATE payments SET payment_status='refunded', refunded_at=NOW(), refund_reference=? WHERE payment_id=?", [$ref, $p['payment_id']]);
            admin_log((int) $u['user_id'], 'refund recorded manually', 'order', $id, 'Rs. ' . $p['amount'] . ' ref ' . $ref);
            $db->commit();
        } catch (Throwable $e) { $db->rollback(); throw $e; }
        reply(['ok' => true]);
    }

    $orders = []; $cancels = []; $customers = [];
    foreach (db_all("SELECT o.order_id, o.user_id, o.placed_at, o.cancelled_at, o.cancellation_reason, o.rider_id, o.out_for_delivery_at, p.payment_method, p.payment_status, p.amount, p.refund_due_at, p.refunded_at, p.refund_reference,
        c.full_name, c.email, c.phone, a.street_address, a.city,
        (SELECT product_name FROM order_items i WHERE i.order_id=o.order_id ORDER BY order_item_id LIMIT 1) item,
        (SELECT COUNT(*) FROM order_items i WHERE i.order_id=o.order_id) n
        FROM orders o JOIN payments p ON p.order_id=o.order_id JOIN users c ON c.user_id=o.user_id LEFT JOIN addresses a ON a.address_id=o.address_id
        WHERE o.order_status='cancelled' ORDER BY o.cancelled_at DESC") as $o) {
        $iso = fn($v) => $v ? str_replace(' ', 'T', $v) : null;
        $oid = paila_order_no((int) $o['order_id']); $cid = 'CUS-' . $o['user_id']; $amt = (float) $o['amount'];
        $done = $o['payment_status'] === 'refunded'; $due = !$done && $o['refund_due_at'];
        $customers[$cid] = ['id' => $cid, 'name' => $o['full_name'], 'phone' => (string) $o['phone'], 'email' => $o['email'], 'address' => implode(', ', array_filter([$o['street_address'], $o['city']]))];
        $orders[$oid] = ['id' => $oid, 'customerId' => $cid, 'date' => $iso($o['placed_at']), 'payment' => $o['payment_method'] === 'esewa' ? 'eSewa' : 'COD',
            'payStatus' => $done || $o['payment_status'] === 'paid' ? 'Paid' : 'Unpaid', 'amount' => $amt,
            'item' => ['name' => $o['item'] . ($o['n'] > 1 ? ' + ' . ($o['n'] - 1) . ' more' : ''), 'variant' => '', 'qty' => 1, 'price' => $amt]];
        $at = $iso($o['cancelled_at'] ?? $o['placed_at']);
        // shortcut: no cancelled_by column yet, so infer it; an Admin cancel of an out-for-delivery order shows as Rider. Add the column to make it exact.
        $why = (string) $o['cancellation_reason'];
        $byCust = $why === 'Cancelled by customer' || preg_match('/^(' . implode('|', ['Changed my mind', 'Found a better price', 'Ordered by mistake', 'Delivery delay', 'Other']) . ')(: |$)/', $why);
        $by = $why === 'eSewa payment not completed' ? 'System' : ($byCust ? 'Customer' : (($o['rider_id'] && $o['out_for_delivery_at']) ? 'Rider' : 'Admin'));
        $cancels[] = ['id' => 'CAN-' . $o['order_id'], 'orderId' => $oid, 'source' => $by, 'reason' => $o['cancellation_reason'] ?: 'Not recorded', 'notes' => '', 'orderStatus' => 'Cancelled',
            'createdAt' => $at, 'status' => $done ? 'Refund Completed' : ($due ? 'Refund Pending' : 'Cancelled'), 'refundStatus' => $done ? 'Completed' : ($due ? 'Pending' : 'Not Applicable'),
            'refunds' => $done ? [['id' => 'RF-' . $o['order_id'], 'amount' => $amt, 'method' => 'eSewa', 'ref' => (string) $o['refund_reference'], 'at' => $iso($o['refunded_at']), 'by' => 'Admin']] : [],
            'hist' => [['at' => $at, 'by' => $by, 'ev' => 'Order cancelled', 'note' => '']]];
    }
    $returns = admin_returns($orders, $customers);
    reply(['ok' => true, 'csrf' => admin_csrf_token(), 'data' => ['v' => 1, 'orders' => (object) $orders, 'cancels' => $cancels, 'returns' => $returns, 'riders' => [], 'customers' => array_values($customers)]]);
} catch (Throwable $e) {
    error_log('PAILA returns: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Could not complete the request. Nothing was changed.'], 500);
}
