<?php
/** Real orders and new-order notifications in the shape the approved Admin UI reads. */

// The UI builds HTML from these strings, not always escaped, so markup characters are swapped for look-alikes.
function paila_ui_text(?string $v): string { return strtr((string) $v, ['<' => '‹', '>' => '›', '"' => '”', "'" => '’', '`' => '’']); }
function paila_ui_id(int $id): string { return 'PAI-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT); }

/** Display text for orders.order_status. The keys are the database ENUM values. */
function paila_status_label(string $s): string {
    return $s === 'out_for_delivery' ? 'Out for Delivery' : ucfirst($s);
}

/** Riders the Admin can offer for an order (same service area is checked again on save). */
function paila_admin_riders(): array {
    return array_map(fn($r) => ['id' => (int) $r['rider_id'], 'name' => paila_ui_text($r['full_name']), 'area' => (int) $r['service_area_id'],
        'online' => (bool) (json_decode((string) db_val('SELECT setting_value FROM app_settings WHERE setting_key=?', ['rider_prefs_' . $r['user_id']]), true)['online'] ?? true)],
        db_all("SELECT r.rider_id,r.user_id,u.full_name,r.service_area_id FROM riders r JOIN users u ON u.user_id=r.user_id
                WHERE r.rider_status IN ('available','busy') AND u.status='active' ORDER BY u.full_name"));
}

/** Assign a rider, change status or check a refund. The caller owns the transaction. */
function paila_admin_change_order(int $id, string $action, array $in, int $adminId): void {
    $u = ['user_id' => $adminId];
    $confirmReady = paila_can_confirm();
    $ready = $confirmReady ? 'confirmed' : 'placed';
    $statuses = $confirmReady ? ['placed','confirmed','assigned','accepted','out_for_delivery','delivered','cancelled']
        : ['placed','assigned','accepted','out_for_delivery','delivered','cancelled'];
    if($action==='assign'){$rider=(int)($in['rider_id']??0);if(!db_row("SELECT r.rider_id FROM riders r JOIN orders o ON o.order_id=? WHERE r.rider_id=? AND r.rider_status IN ('available','busy') AND r.service_area_id=o.service_area_id FOR UPDATE",[$id,$rider]))throw new RuntimeException('Choose an available rider serving this order location.');if(!(json_decode((string)db_val("SELECT s.setting_value FROM riders r JOIN app_settings s ON s.setting_key=CONCAT('rider_prefs_',r.user_id) WHERE r.rider_id=?",[$rider]),true)['online']??true))throw new RuntimeException('This rider is offline. Choose another rider.');if(!in_array(esewa_gate($id),['cod','paid'],true))throw new RuntimeException('eSewa payment is not verified.');$assigned=db_exec("UPDATE orders SET rider_id=?,order_status='assigned',assigned_at=NOW() WHERE order_id=? AND order_status=?", [$rider,$id,$ready]);if($assigned!==1)throw new RuntimeException('This order can no longer be assigned.');db_exec("UPDATE riders SET rider_status='busy' WHERE rider_id=?", [$rider]);admin_log((int)$u['user_id'],'assigned rider','order',$id,"Rider #$rider");}
elseif($action==='refund'){paila_confirm_refund($id,(int)$u['user_id']);}
elseif($action==='status'){$status=$in['order_status']??'';if(!in_array($status,$statuses,true))throw new RuntimeException('Invalid order status.');$order=db_row('SELECT rider_id,service_area_id,stock_restored,order_status FROM orders WHERE order_id=? FOR UPDATE',[$id]);if(!$order)throw new RuntimeException('Order not found.');
$next=['placed'=>['cancelled'],'confirmed'=>[],'assigned'=>[$ready,'cancelled'],'accepted'=>['out_for_delivery','cancelled'],'out_for_delivery'=>['delivered','cancelled']];
$from=$order['order_status'];$reason=trim((string)($in['reason']??''));
if(!in_array($status,$next[$from]??[],true))throw new RuntimeException('That status change is not allowed.');
if($from!=='placed'&&($status==='cancelled'||$status===$ready)&&$reason==='')throw new RuntimeException('Enter the rider rejection or delivery failure reason.');
if($status==='cancelled'){if(!in_array(esewa_gate($id),['cod','paid','failed','refunded'],true))throw new RuntimeException('eSewa has not confirmed this payment as unpaid.');db_exec('UPDATE orders SET cancellation_reason=? WHERE order_id=?',[mb_substr($reason,0,255),$id]);paila_flag_refund($id,(int)$u['user_id']);}
if($status==='cancelled'&&$order['order_status']!=='cancelled'&&!$order['stock_restored']){foreach(db_all('SELECT variant_id,quantity FROM order_items WHERE order_id=?',[$id]) as $item){$old=(int)db_val('SELECT stock_quantity FROM variant_location_stock WHERE variant_id=? AND service_area_id=? FOR UPDATE',[$item['variant_id'],$order['service_area_id']]);$new=$old+(int)$item['quantity'];db_exec('UPDATE variant_location_stock SET stock_quantity=? WHERE variant_id=? AND service_area_id=?',[$new,$item['variant_id'],$order['service_area_id']]);db_exec("INSERT INTO stock_movements(variant_id,service_area_id,quantity_change,previous_quantity,new_quantity,reason,order_id,admin_user_id) VALUES(?,?,?,?,?,'order_cancelled',?,?)",[$item['variant_id'],$order['service_area_id'],$item['quantity'],$old,$new,$id,$u['user_id']]);}db_exec('UPDATE orders SET stock_restored=1 WHERE order_id=?', [$id]);}if($status===$ready){db_exec("UPDATE orders SET order_status=?,rider_id=NULL,assigned_at=NULL WHERE order_id=?",[$ready,$id]);}else{db_exec("UPDATE orders SET order_status=?,{$status}_at=NOW() WHERE order_id=?",[$status,$id]);}
if(in_array($status,[$ready,'delivered','cancelled'],true)&&$order['rider_id']&&!db_val("SELECT COUNT(*) FROM orders WHERE rider_id=? AND order_status IN ('assigned','accepted','out_for_delivery')",[$order['rider_id']]))db_exec("UPDATE riders SET rider_status='available' WHERE rider_id=?",[$order['rider_id']]);
admin_log((int)$u['user_id'],$status===$ready?'rider rejected':'changed status','order',$id,trim("$status rider #{$order['rider_id']} $reason"));}
    else { throw new RuntimeException('Unknown action.'); }
}

function paila_admin_orders(): array {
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
        'status' => $o['order_status'], 'areaId' => (int) $o['service_area_id'],
        'assignedAt' => $iso($o['assigned_at'] ?? null), 'acceptedAt' => $iso($o['accepted_at'] ?? null),
        'items' => $items[$o['order_id']] ?? [],
        'subtotal' => (float) $o['subtotal'], 'fee' => (float) $o['delivery_fee'], 'total' => (float) $o['total_amount'],
        'discount' => (float) $o['automatic_discount_amount'] + (float) $o['coupon_discount_amount'],
        'rider' => $o['rider_name'] ? ['name' => paila_ui_text($o['rider_name']), 'phone' => paila_ui_text($o['rider_phone']), 'plate' => '', 'vehicle' => ''] : null,
        'notes' => paila_ui_text($o['delivery_note'] ?? ''), 'photo' => !empty($o['landmark_photo']),
        'dnote' => paila_ui_text($o['delivery_note'] ?? ''),
        'dphoto' => !empty($o['landmark_photo']) ? 'landmark-photo.php?order=' . (int)$o['order_id'] : null,
    ], $rows);
}

function paila_admin_notes(): array {
    // Unread first, so the badge stays right up to 200 unread.
    $rows = db_all("SELECT n.notification_id, n.notification_type, n.title, n.entity_id, n.is_read, UNIX_TIMESTAMP(n.created_at) at, u.full_name, o.total_amount, o.payment_method
        FROM admin_notifications n JOIN orders o ON o.order_id=n.entity_id JOIN users u ON u.user_id=o.user_id
        WHERE n.notification_type IN ('new_order','refund_due') OR (n.notification_type='rider_update' AND n.entity_type='order') ORDER BY n.is_read, n.notification_id DESC LIMIT 200");
    return array_map(fn($n) => ['id' => 'S' . $n['notification_id'], 'to' => 'admin', 'type' => 'orders', 'page' => 'orders',
        'oid' => paila_ui_id((int) $n['entity_id']), 'who' => paila_ui_text($n['full_name']), 'at' => $n['at'] * 1000, 'read' => (bool) $n['is_read'],
        'msg' => $n['notification_type'] === 'rider_update' ? paila_ui_text($n['title']) : ($n['notification_type'] === 'refund_due' ? 'Refund due: order #' : 'New order #') . paila_ui_id((int) $n['entity_id']) . ' from ' . paila_ui_text($n['full_name']) . ' · Rs. ' . number_format((float) $n['total_amount'], 2)
            . ' · ' . ($n['payment_method'] === 'esewa' ? 'eSewa' : 'COD')], $rows);
}
