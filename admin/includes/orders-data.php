<?php
/** Real orders and new-order notifications in the shape the approved Admin UI reads. */

// The UI builds HTML from these strings, not always escaped, so markup characters are swapped for look-alikes.
function paila_ui_text(?string $v): string { return strtr((string) $v, ['<' => '‹', '>' => '›', '"' => '”', "'" => '’', '`' => '’']); }
function paila_ui_id(int $id): string { return 'PAI-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT); }

function paila_admin_orders(): array {
    $status = ['placed'=>'pending','confirmed'=>'confirmed','assigned'=>'confirmed','accepted'=>'processing',
        'out_for_delivery'=>'out-for-delivery','delivered'=>'delivered','cancelled'=>'cancelled'];
    $iso = fn($v) => $v ? str_replace(' ', 'T', $v) : null;
    // shortcut: newest 500 orders in one response; paginate on the server when the shop outgrows that.
    $refundCols = paila_has_column('payments', 'refund_due_at') ? ', p.refund_due_at' : '';
    $rows = db_all("SELECT o.*, u.full_name, u.email, a.recipient_name, a.recipient_phone, a.street_address, a.city,
            sa.city_name, p.payment_status$refundCols, ru.full_name rider_name, ru.phone rider_phone
        FROM orders o JOIN users u ON u.user_id=o.user_id JOIN addresses a ON a.address_id=o.address_id
        LEFT JOIN service_areas sa ON sa.service_area_id=o.service_area_id LEFT JOIN payments p ON p.order_id=o.order_id
        LEFT JOIN riders r ON r.rider_id=o.rider_id LEFT JOIN users ru ON ru.user_id=r.user_id
        ORDER BY o.placed_at DESC, o.order_id DESC LIMIT 500");
    $rows = paila_with_snapshots($rows);
    $items = [];
    if ($rows) {
        $ids = array_column($rows, 'order_id');
        $marks = implode(',', array_fill(0, count($ids), '?'));
        foreach (db_all("SELECT * FROM order_items WHERE order_id IN ($marks) ORDER BY order_item_id", $ids) as $i) {
            $items[$i['order_id']][] = ['name' => paila_ui_text($i['product_name']),
                'variant' => paila_ui_text(implode(' / ', array_filter([$i['color_name'], $i['size_value']]))),
                'qty' => (int) $i['quantity'], 'price' => (float) $i['unit_price']];
        }
    }
    return array_map(fn($o) => [
        'id' => paila_ui_id((int) $o['order_id']), 'dbId' => (int) $o['order_id'],
        'customer' => paila_ui_text($o['full_name']), 'email' => paila_ui_text($o['email']), 'phone' => paila_ui_text($o['recipient_phone']),
        'city' => paila_ui_text($o['city_name'] ?? $o['city']),
        'address' => paila_ui_text(implode(', ', array_filter([$o['recipient_name'], paila_address_line($o)]))),
        'payment' => $o['payment_method'] === 'esewa' ? 'eSewa' : 'Cash on Delivery',
        'payLabel' => !empty($o['refund_due_at']) && $o['payment_status'] === 'paid' ? 'Refund due' : 'Payment ' . ($o['payment_status'] ?? 'not recorded'),
        'date' => $iso($o['placed_at']), 'confirmedAt' => $iso($o['confirmed_at'] ?? null),
        'ofdAt' => $iso($o['out_for_delivery_at']), 'deliveredAt' => $iso($o['delivered_at']),
        'status' => $status[$o['order_status']] ?? 'pending',
        'items' => $items[$o['order_id']] ?? [],
        'subtotal' => (float) $o['subtotal'], 'fee' => (float) $o['delivery_fee'], 'total' => (float) $o['total_amount'],
        'discount' => (float) $o['automatic_discount_amount'] + (float) $o['coupon_discount_amount'],
        'rider' => $o['rider_name'] ? ['name' => paila_ui_text($o['rider_name']), 'phone' => paila_ui_text($o['rider_phone']), 'plate' => '', 'vehicle' => ''] : null,
        'notes' => paila_ui_text($o['delivery_note'] ?? ''), 'photo' => !empty($o['landmark_photo']),
    ], $rows);
}

function paila_admin_notes(): array {
    // Unread first, so the badge stays right up to 200 unread.
    $rows = db_all("SELECT n.notification_id, n.notification_type, n.entity_id, n.is_read, UNIX_TIMESTAMP(n.created_at) at, u.full_name, o.total_amount, o.payment_method
        FROM admin_notifications n JOIN orders o ON o.order_id=n.entity_id JOIN users u ON u.user_id=o.user_id
        WHERE n.notification_type IN ('new_order','refund_due') ORDER BY n.is_read, n.notification_id DESC LIMIT 200");
    return array_map(fn($n) => ['id' => 'S' . $n['notification_id'], 'to' => 'admin', 'type' => 'orders', 'page' => 'orders',
        'oid' => paila_ui_id((int) $n['entity_id']), 'who' => paila_ui_text($n['full_name']), 'at' => $n['at'] * 1000, 'read' => (bool) $n['is_read'],
        'msg' => ($n['notification_type'] === 'refund_due' ? 'Refund due: order #' : 'New order #') . paila_ui_id((int) $n['entity_id']) . ' from ' . paila_ui_text($n['full_name']) . ' · Rs. ' . number_format((float) $n['total_amount'])
            . ' · ' . ($n['payment_method'] === 'esewa' ? 'eSewa' : 'COD')], $rows);
}
