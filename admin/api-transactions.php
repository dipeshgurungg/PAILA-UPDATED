<?php
// Read-only: payment state comes from the order and payment code, never from this page.
require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/../config/order.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode(admin_safe($d), JSON_INVALID_UTF8_SUBSTITUTE); exit; }

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);

try {
    // shortcut: every order in one response because the page filters in the browser; page server-side when this gets slow
    $rows = db_all("SELECT o.*, p.payment_method, p.payment_status, p.amount, p.transaction_id, p.paid_at, p.refund_due_at, p.refunded_at, p.refund_reference,
        c.full_name, c.email, c.phone, a.recipient_name, a.recipient_phone, a.street_address, a.city, ru.full_name rider_name, r.phone rider_phone
        FROM orders o JOIN payments p ON p.order_id=o.order_id JOIN users c ON c.user_id=o.user_id LEFT JOIN addresses a ON a.address_id=o.address_id
        LEFT JOIN riders r ON r.rider_id=o.rider_id LEFT JOIN users ru ON ru.user_id=r.user_id ORDER BY o.order_id DESC");
    $its = [];   // the real lines of every order, used on invoices and receipts
    foreach (db_all('SELECT order_id, product_name, color_name, size_value, quantity, unit_price FROM order_items ORDER BY order_item_id') as $i)
        $its[$i['order_id']][] = [(string) $i['product_name'], implode(' / ', array_filter([$i['color_name'], $i['size_value']])), (int) $i['quantity'], (float) $i['unit_price']];
    $tx = []; $rf = [];
    foreach ($rows as $o) {
        $iso = fn($v) => $v ? str_replace(' ', 'T', $v) : null;
        $made = $iso($o['placed_at']);
        $done = $iso($o['delivered_at']) ?? $made;
        $esewa = $o['payment_method'] === 'esewa';
        $paid = in_array($o['payment_status'], ['paid', 'refunded'], true);
        $ev = ['pl' => $made];
        if ($paid) $ev[$esewa ? 'pc' : 'cc'] = $iso($o['paid_at']) ?? $done;
        if ($esewa && $o['payment_status'] === 'failed') $ev['pf'] = $done;
        foreach (['pr' => 'accepted_at', 'of' => 'out_for_delivery_at', 'dl' => 'delivered_at', 'ca' => 'cancelled_at'] as $k => $col)
            if ($o[$col]) $ev[$k] = $iso($o[$col]);
        $id = 'TXN-' . $o['order_id'];
        $t = ['id' => $id, 'orderId' => paila_order_no((int) $o['order_id']), 'method' => $esewa ? 'eSewa' : 'COD', 'amount' => (float) $o['amount'], 'ev' => $ev,
            'cust' => ['id' => 'CUS-' . $o['user_id'], 'name' => $o['recipient_name'] ?: $o['full_name'], 'phone' => (string) ($o['recipient_phone'] ?: $o['phone']), 'email' => (string) $o['email']],
            'address' => implode(', ', array_filter([$o['street_address'], $o['city']])), 'esewaRef' => (string) $o['transaction_id'], 'why' => (string) ($o['cancellation_reason'] ?? ''), 'items' => $its[$o['order_id']] ?? []];
        if ($o['rider_name']) $t['rider'] = ['id' => 'RDR-' . $o['rider_id'], 'name' => $o['rider_name'], 'phone' => (string) $o['rider_phone']];
        $tx[] = $t;
        if ($o['payment_status'] === 'refunded' || $o['refund_due_at'])
            $rf[] = ['id' => 'RFD-' . $o['order_id'], 'tx' => $id, 'amount' => (float) $o['amount'], 'method' => $esewa ? 'eSewa' : 'COD', 'ref' => $o['refund_reference'],
                'at' => $iso($o['refunded_at'] ?? $o['refund_due_at']) ?? $done, 'status' => $o['payment_status'] === 'refunded' ? 'Completed' : 'Pending'];
    }
    reply(['ok' => true, 'tx' => $tx, 'rf' => $rf]);
} catch (Throwable $e) {
    error_log('PAILA transactions: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Could not load transactions.'], 500);
}
