<?php
require_once __DIR__ . '/../../config/order.php';
// Product returns for admin/api-returns.php.

function refund_reference_used(string $ref): bool {
    if (db_val('SELECT 1 FROM payments WHERE refund_reference=?', [$ref])) return true;
    // the return tables may not be migrated yet; cancellations must keep working
    try { return (bool) db_val('SELECT 1 FROM return_requests WHERE refund_reference=?', [$ref]); }
    catch (Throwable $e) { error_log('PAILA returns: ' . $e->getMessage()); return false; }
}

/** Adds each return's order and customer to $orders / $customers and returns the request list. */
function admin_returns(array &$orders, array &$customers): array {
    $iso = fn($v) => $v ? str_replace(' ', 'T', $v) : null;
    try {
        $rows = db_all('SELECT r.*, i.order_id, i.product_name, i.color_name, i.size_value, i.quantity ordered, ROUND(i.subtotal - o.coupon_discount_amount * i.subtotal / (SELECT SUM(x.subtotal) FROM order_items x WHERE x.order_id=o.order_id), 2) net, o.user_id, o.placed_at, o.delivered_at,
            p.payment_method, p.payment_status, p.amount, c.full_name, c.email, c.phone, a.street_address, a.city
            FROM return_requests r JOIN order_items i ON i.order_item_id=r.order_item_id JOIN orders o ON o.order_id=i.order_id JOIN payments p ON p.order_id=o.order_id
            JOIN users c ON c.user_id=o.user_id LEFT JOIN addresses a ON a.address_id=o.address_id ORDER BY r.return_id DESC');
    } catch (Throwable $e) { error_log('PAILA returns: ' . $e->getMessage()); return []; }
    $list = [];
    foreach ($rows as $x) {
        $key = paila_order_no((int) $x['order_id']) . '#' . $x['order_item_id']; $cid = 'CUS-' . $x['user_id'];
        $total = min((float) $x['net'], (float) $x['amount']); // item price less its share of the coupon
        $customers[$cid] = ['id' => $cid, 'name' => $x['full_name'], 'phone' => (string) $x['phone'], 'email' => $x['email'], 'address' => implode(', ', array_filter([$x['street_address'], $x['city']]))];
        $orders[$key] = ['id' => paila_order_no((int) $x['order_id']), 'customerId' => $cid, 'date' => $iso($x['placed_at']), 'deliveredAt' => $iso($x['delivered_at']),
            'payment' => $x['payment_method'] === 'esewa' ? 'eSewa' : 'COD', 'payStatus' => $x['payment_status'] === 'pending' || $x['payment_status'] === 'failed' ? 'Unpaid' : 'Paid', 'amount' => (float) $x['amount'],
            'item' => ['name' => $x['product_name'], 'variant' => implode(' · ', array_filter([$x['color_name'], $x['size_value']])), 'qty' => (int) $x['ordered'], 'price' => $total / max(1, (int) $x['ordered'])]];
        $list[] = ['id' => 'RET-' . $x['return_id'], 'orderId' => paila_order_no((int) $x['order_id']), 'orderKey' => $key, 'qty' => (int) $x['quantity'], 'reason' => $x['reason'], 'desc' => (string) $x['details'],
            'resolution' => 'Not specified', 'resolvedAs' => $x['resolved_as'], 'rejectReason' => $x['reject_reason'], 'approvedAt' => $iso($x['approved_at']),
            'createdAt' => $iso($x['created_at']), 'status' => $x['stage'], 'refundStatus' => $x['refund_status'], 'refundEligible' => $x['refund_amount'] === null ? null : (float) $x['refund_amount'],
            'evidence' => array_column(json_decode((string) $x['photos'], true) ?: [], 'u'),
            'refunds' => $x['refunded_at'] ? [['id' => 'RF-R' . $x['return_id'], 'amount' => (float) $x['refund_amount'], 'method' => $x['refund_method'], 'ref' => $x['refund_reference'], 'at' => $iso($x['refunded_at']), 'by' => 'Admin']] : [],
            'hist' => [['at' => $iso($x['created_at']), 'by' => $x['full_name'], 'ev' => 'Return request submitted', 'note' => ''], ...(json_decode((string) $x['history'], true) ?: [])]];
    }
    return $list;
}

/** Applies one workflow step. Returns an error message, or null when saved. */
function admin_return_action(int $adminId, array $b): ?string {
    $id = (int) $b['return_id']; $action = (string) ($b['action'] ?? '');
    $db = getDB();
    $db->begin_transaction();
    try {
        $r = db_row('SELECT r.*, ROUND(i.subtotal - o.coupon_discount_amount * i.subtotal / (SELECT SUM(x.subtotal) FROM order_items x WHERE x.order_id=o.order_id), 2) net, p.payment_method, p.payment_status, p.amount paid FROM return_requests r JOIN order_items i ON i.order_item_id=r.order_item_id JOIN orders o ON o.order_id=i.order_id
            JOIN payments p ON p.order_id=i.order_id WHERE r.return_id=? FOR UPDATE', [$id]);
        if (!$r) { $db->rollback(); return 'Return not found.'; }
        $stage = $r['stage']; $why = mb_substr(trim((string) ($b['reason'] ?? '')), 0, 500);
        $open = in_array($stage, ['Pending Review', 'Under Review'], true);
        $set = []; $event = ''; $note = '';
        switch ($action) {
            case 'retReview':
                if ($stage === 'Pending Review') { $set = ['stage' => 'Under Review']; $event = 'Return under review'; }
                break;
            case 'retApprove':
                if ($open) { $set = ['stage' => 'Approved', 'approved_at' => db_val('SELECT NOW()')]; $event = 'Return approved'; }
                break;
            case 'retReject':
                if ($why === '') { $db->rollback(); return 'Enter the rejection reason.'; }
                if ($open) { $set = ['stage' => 'Rejected', 'reject_reason' => $why]; $event = 'Return rejected'; $note = $why; }
                break;
            case 'retResolve':
                if ($stage !== 'Approved') break;
                if (($b['resolution'] ?? '') === 'Replacement') { $set = ['stage' => 'Replacement Pending', 'resolved_as' => 'Replacement']; $event = 'Replacement chosen'; }
                elseif (($b['resolution'] ?? '') === 'Refund') {
                    if ($r['payment_status'] !== 'paid') { $db->rollback(); return 'Record the order payment first. Nothing has been paid to refund.'; }
                    $set = ['stage' => 'Refund Pending', 'resolved_as' => 'Refund', 'refund_status' => 'Pending', 'refund_amount' => min((float) $r['net'], (float) $r['paid'])]; $event = 'Refund chosen';
                }
                break;
            case 'retReplaced':
                if ($stage === 'Replacement Pending') { $set = ['stage' => 'Replacement Completed']; $event = 'Replacement completed'; }
                break;
            case 'retComplete':
                if (in_array($stage, ['Refund Completed', 'Replacement Completed'], true)) { $set = ['stage' => 'Return Completed']; $event = 'Return completed'; }
                break;
            case 'refundState':
                $state = $b['state'] ?? '';
                if ($stage !== 'Refund Pending' || !in_array($state, ['Processing', 'Failed'], true)) break;
                if ($state === 'Failed' && $why === '') { $db->rollback(); return 'Enter why the refund failed.'; }
                $set = ['refund_status' => $state]; $event = 'Refund ' . strtolower($state); $note = $state === 'Failed' ? $why : '';
                break;
            case 'refundRecord':
                if ($stage !== 'Refund Pending') break;
                $ref = trim((string) ($b['ref'] ?? ''));
                $method = $r['payment_method'] === 'esewa' ? 'eSewa' : (string) ($b['method'] ?? '');
                if (!in_array($method, ['eSewa', 'Bank Transfer', 'eSewa Wallet Transfer'], true)) { $db->rollback(); return 'Select a refund method.'; }
                if (strlen($ref) < 4 || strlen($ref) > 150) { $db->rollback(); return 'Enter the transfer reference (4 to 150 characters).'; }
                if (round((float) ($b['amount'] ?? 0), 2) !== round((float) $r['refund_amount'], 2)) { $db->rollback(); return 'Record the full amount. Partial refunds are not supported yet.'; }
                if (refund_reference_used($ref)) { $db->rollback(); return 'This reference is already recorded.'; }
                $set = ['stage' => 'Refund Completed', 'refund_status' => 'Completed', 'refund_method' => $method, 'refund_reference' => $ref, 'refunded_at' => db_val('SELECT NOW()')]; $event = 'Refund completed';
                break;
        }
        if (!$set) { $db->rollback(); return 'This step is no longer available. Refresh the page.'; }
        if (isset($set['stage'])) $set['status'] = PAILA_RETURN_STAGES[$set['stage']][0];
        $hist = json_decode((string) $r['history'], true) ?: [];
        $hist[] = ['at' => str_replace(' ', 'T', db_val('SELECT NOW()')), 'by' => 'Admin', 'ev' => $event, 'note' => $note];
        $set['history'] = json_encode($hist);
        // column names come only from the fixed lists above
        db_exec('UPDATE return_requests SET ' . implode('=?, ', array_keys($set)) . '=? WHERE return_id=?', [...array_values($set), $id]);
        admin_log($adminId, mb_substr(strtolower($event), 0, 80), 'return', $id, $note ?: null);
        $db->commit();
        return null;
    } catch (Throwable $e) { $db->rollback(); throw $e; }
}
