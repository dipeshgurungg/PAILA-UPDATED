<?php
/** Real orders and new-order notifications in the shape the approved Admin UI reads. */

// The UI builds HTML from these strings, not always escaped, so markup characters are swapped for look-alikes.
function paila_ui_text(?string $v): string { return strtr((string) $v, ['<' => '‹', '>' => '›', '"' => '”', "'" => '’', '`' => '’']); }
require_once __DIR__ . '/../../config/order.php';
function paila_ui_id(int $id): string { return paila_order_no($id); }

/** Display text for orders.order_status. The keys are the database ENUM values. */
function paila_status_label(string $s): string {
    return $s === 'out_for_delivery' ? 'Out for Delivery' : ucfirst($s);
}

/** Riders the Admin can offer for an order (same service area is checked again on save). */
function paila_admin_riders(): array {
    return array_map(fn($r) => ['id' => (int) $r['rider_id'], 'name' => paila_ui_text($r['full_name']), 'area' => (int) $r['service_area_id'],
        'online' => rider_online((int) $r['user_id'])],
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
    if($action==='assign'){$rider=(int)($in['rider_id']??0);if(!db_row("SELECT r.rider_id FROM riders r JOIN orders o ON o.order_id=? WHERE r.rider_id=? AND r.rider_status IN ('available','busy') AND r.service_area_id=o.service_area_id AND EXISTS(SELECT 1 FROM users u WHERE u.user_id=r.user_id AND u.status='active') FOR UPDATE",[$id,$rider]))throw new RuntimeException('Choose an available rider serving this order location.');if(!rider_online((int)db_val('SELECT user_id FROM riders WHERE rider_id=?',[$rider])))throw new RuntimeException('This rider is offline. Choose another rider.');$cap=rider_max_active();if(rider_active_orders($rider)>=$cap&&!db_val('SELECT 1 FROM orders WHERE order_id=? AND rider_id=?',[$id,$rider]))throw new RuntimeException("This rider already has $cap active deliveries, the most allowed.");if(!rider_docs_ok((int)db_val('SELECT user_id FROM riders WHERE rider_id=?',[$rider])))throw new RuntimeException('This rider\'s documents are not all verified.');if(!in_array(esewa_gate($id),['cod','paid'],true))throw new RuntimeException('eSewa payment is not verified.');$assigned=db_exec("UPDATE orders SET rider_id=?,order_status='assigned',assigned_at=NOW() WHERE order_id=? AND order_status=?", [$rider,$id,$ready]);if($assigned!==1)throw new RuntimeException('This order can no longer be assigned.');db_exec("UPDATE riders SET rider_status='busy' WHERE rider_id=?", [$rider]);admin_log((int)$u['user_id'],'assigned rider','order',$id,"Rider #$rider");}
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
        foreach (db_all("SELECT i.*, v.product_id FROM order_items i LEFT JOIN product_variants v ON v.variant_id=i.variant_id WHERE i.order_id IN ($marks) ORDER BY i.order_item_id", $ids) as $i) {
            $items[$i['order_id']][] = ['pid' => (int) ($i['product_id'] ?? 0) ?: null, 'name' => paila_ui_text($i['product_name']),
                'variant' => paila_ui_text(implode(' / ', array_filter([$i['color_name'], $i['size_value']]))),
                'qty' => (int) $i['quantity'], 'price' => (float) $i['unit_price'],
                'img' => category_image((string) db_val('SELECT g.image_url FROM product_images g JOIN product_variants a ON a.variant_id=g.variant_id JOIN product_variants b ON b.product_id=a.product_id WHERE b.variant_id=? ORDER BY (a.variant_id=b.variant_id) DESC, g.is_primary DESC, g.display_order LIMIT 1', [$i['variant_id']]))];
        }
    }
    return array_map(fn($o) => [
        'id' => paila_ui_id((int) $o['order_id']), 'dbId' => (int) $o['order_id'], 'uid' => (int) $o['user_id'], 'rid' => (int) ($o['rider_id'] ?? 0) ?: null,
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
    // Tell Admin once when a rider has not answered an assignment for 15 minutes.
    db_exec("INSERT INTO admin_notifications(notification_type,title,entity_type,entity_id) SELECT 'rider_update',CONCAT('No rider response for order #',o.order_id),'order',o.order_id FROM orders o
        WHERE o.order_status='assigned' AND o.assigned_at < NOW() - INTERVAL 15 MINUTE AND NOT EXISTS (SELECT 1 FROM admin_notifications n WHERE n.entity_type='order' AND n.entity_id=o.order_id AND n.title LIKE 'No rider response%' AND n.created_at>=o.assigned_at)");
    // Unread first, so the badge stays right up to 200 unread.
    $rows = db_all("SELECT n.notification_id, n.notification_type, n.title, n.entity_id, n.is_read, UNIX_TIMESTAMP(n.created_at) at, u.full_name, o.total_amount, o.payment_method, c.complaint_id
        FROM admin_notifications n
        LEFT JOIN orders o ON n.entity_type='order' AND o.order_id=n.entity_id
        LEFT JOIN complaints c ON n.entity_type='complaint' AND c.complaint_id=n.entity_id AND c.is_deleted=0
        JOIN users u ON u.user_id=COALESCE(o.user_id,c.user_id)
        WHERE (o.order_id IS NOT NULL AND n.notification_type IN ('new_order','refund_due','rider_update')) OR (c.complaint_id IS NOT NULL AND n.notification_type IN ('support','rider_update'))
        ORDER BY n.is_read, n.notification_id DESC LIMIT 200");
    return array_map(fn($n) => $n['complaint_id'] ? ['id' => 'S' . $n['notification_id'], 'to' => 'admin', 'type' => 'tickets', 'page' => 'support-tickets',
        'ref' => 'TKT-' . $n['complaint_id'], 'oid' => '', 'who' => paila_ui_text($n['full_name']), 'at' => $n['at'] * 1000, 'read' => (bool) $n['is_read'],
        'msg' => paila_ui_text($n['title']) . ' · TKT-' . $n['complaint_id']] : ['id' => 'S' . $n['notification_id'], 'to' => 'admin', 'type' => 'orders', 'page' => 'orders',
        'oid' => paila_ui_id((int) $n['entity_id']), 'who' => paila_ui_text($n['full_name']), 'at' => $n['at'] * 1000, 'read' => (bool) $n['is_read'],
        'msg' => $n['notification_type'] === 'rider_update' ? paila_ui_text($n['title']) : ($n['notification_type'] === 'refund_due' ? 'Refund due: order #' : 'New order #') . paila_ui_id((int) $n['entity_id']) . ' from ' . paila_ui_text($n['full_name']) . ' · Rs. ' . number_format((float) $n['total_amount'], 2)
            . ' · ' . ($n['payment_method'] === 'esewa' ? 'eSewa' : 'COD')], $rows);
}


/** Active colours the admin can put on a phone/walk-in order. Price shown is the current sale price. */
function paila_admin_variants(): array {
    return array_map(fn($v) => ['id' => (int) $v['variant_id'],
        'label' => paila_ui_text($v['product_name'] . ($v['color_name'] ? ' — ' . $v['color_name'] : '')),
        'price' => round(paila_sale_price((float) $v['price'], (float) $v['discount_percentage']), 2),
        'sizes' => $v['sizes'] ? array_map('paila_ui_text', explode(',', $v['sizes'])) : []],
        db_all('SELECT pv.variant_id, pv.color_name, p.product_name, p.price, p.discount_percentage,
                       (SELECT GROUP_CONCAT(s.size_value) FROM product_size_options s WHERE s.product_id=p.product_id) sizes
                FROM product_variants pv JOIN products p ON p.product_id=pv.product_id
                WHERE p.is_active=1 AND pv.is_active=1 ORDER BY p.product_name, pv.variant_id LIMIT 1000'));
}

/**
 * Admin "Create Order": same rules as a customer checkout (DB prices, per-city stock, address snapshot),
 * but the customer is found by phone/email or created. Call inside a transaction.
 */
function paila_admin_create_order(array $in, int $adminId): int {
    $t = fn(string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
    $name = $t('name'); $notes = mb_substr($t('notes'), 0, 250);
    $phone = preg_replace('/^\+?977/', '', preg_replace('/[\s-]/', '', $t('phone')));
    $email = strtolower($t('email')) ?: "$phone@walkin.paila.invalid"; // users.email is required and unique
    $method = ['eSewa' => 'esewa', 'Cash on Delivery' => 'cod'][$t('pay')] ?? '';
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) throw new PailaOrderError('Enter the customer name.');
    if (!preg_match('/^9[78][0-9]{8}$/D', $phone)) throw new PailaOrderError('Enter a valid phone number: 10 digits, starting with 98 or 97.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new PailaOrderError('Enter a valid email address.');
    if (!$method) throw new PailaOrderError('Choose eSewa or Cash on Delivery.');

    $lines = [];
    foreach (array_slice((array) ($in['items'] ?? []), 0, 10) as $l) {
        $vid = (int) ($l['variant_id'] ?? 0); $qty = (int) ($l['qty'] ?? 0);
        if ($vid < 1 || $qty < 1 || $qty > PAILA_MAX_QTY_PER_LINE) throw new PailaOrderError('Each item needs a product and a quantity of 1 to ' . PAILA_MAX_QTY_PER_LINE . '.');
        $key = $vid . '|' . trim((string) ($l['size'] ?? ''));
        $lines[$key] = ['variant_id' => $vid, 'size' => trim((string) ($l['size'] ?? '')), 'qty' => ($lines[$key]['qty'] ?? 0) + $qty];
    }
    if (!$lines) throw new PailaOrderError('Add at least one item.');

    $c = db_row('SELECT user_id, role, status FROM users WHERE phone=? OR email=? LIMIT 1 FOR UPDATE', [$phone, $email]);
    if ($c && ($c['role'] !== 'customer' || $c['status'] !== 'active')) throw new PailaOrderError('That phone or email belongs to an account that cannot receive customer orders.');
    if ($c) $uid = (int) $c['user_id'];
    else {
        db_exec("INSERT INTO users(full_name,email,phone,password_hash,role,status) VALUES(?,?,?,?, 'customer','active')",
                [$name, $email, $phone, password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT)]);
        $uid = (int) db_insert_id();
        db_exec('INSERT INTO carts (user_id) VALUES (?)', [$uid]);
        db_exec('INSERT INTO wishlists (user_id) VALUES (?)', [$uid]);
    }
    [$addressId, $areaId] = paila_order_address($uid, ['recipient_name' => $name, 'recipient_phone' => $phone, 'street_address' => $t('addr'), 'city' => $t('city')]);

    $gross = 0.0; $total = 0.0; $rows = []; $need = [];
    foreach ($lines as $l) {
        $v = db_row('SELECT pv.variant_id, pv.color_name, pv.is_active vact, p.product_id, p.product_name, p.price, p.discount_percentage, p.is_active pact,
                            EXISTS(SELECT 1 FROM product_size_options s WHERE s.product_id=p.product_id) has_sizes
                     FROM product_variants pv JOIN products p ON p.product_id=pv.product_id WHERE pv.variant_id=?', [$l['variant_id']]);
        if (!$v || !$v['vact'] || !$v['pact']) throw new PailaOrderError('A chosen product is no longer available.');
        $size = null;
        if ($v['has_sizes']) {
            $size = db_row('SELECT size_id, size_value FROM product_size_options WHERE product_id=? AND size_value=?', [$v['product_id'], $l['size']]);
            if (!$size) throw new PailaOrderError("Enter a size for {$v['product_name']} in the Variant box.");
        }
        $sale = paila_sale_price((float) $v['price'], (float) $v['discount_percentage']);
        if ($sale <= 0) throw new PailaOrderError("{$v['product_name']} has no valid price right now.");
        $gross += (float) $v['price'] * $l['qty']; $total += $sale * $l['qty'];
        $need[$v['variant_id']] = ($need[$v['variant_id']] ?? 0) + $l['qty'];
        $rows[] = [$v, $size, $l['qty']];
    }
    $stock = [];
    foreach ($need as $vid => $qty) {
        $have = db_val('SELECT stock_quantity FROM variant_location_stock WHERE variant_id=? AND service_area_id=? FOR UPDATE', [$vid, $areaId]);
        if ($have === null || (int) $have < $qty) throw new PailaOrderError('Not enough stock in the delivery city for one of the items.', 409);
        $stock[$vid] = (int) $have;
    }
    $gross = round($gross, 2); $total = round($total, 2);
    db_exec("INSERT INTO orders(user_id,address_id,service_area_id,subtotal,automatic_discount_amount,delivery_fee,total_amount,payment_method,order_status) VALUES(?,?,?,?,?,0,?,?,'placed')",
            [$uid, $addressId, $areaId, $gross, round($gross - $total, 2), $total, $method]);
    $orderId = (int) db_insert_id();
    if (paila_has_column('order_address_snapshots', 'order_id')) {
        db_exec('INSERT INTO order_address_snapshots(order_id,recipient_name,recipient_phone,province,district,city,ward_no,tole,street_address,address_detail,landmark,delivery_note,latitude,longitude)
                 SELECT ?,recipient_name,recipient_phone,province,district,city,ward_no,tole,street_address,address_detail,landmark,?,latitude,longitude FROM addresses WHERE address_id=?',
                [$orderId, $notes === '' ? null : $notes, $addressId]);
    }
    foreach ($rows as [$v, $size, $qty]) {
        $old = $stock[$v['variant_id']]; $new = $stock[$v['variant_id']] = $old - $qty;
        db_exec('INSERT INTO order_items(order_id,variant_id,size_id,size_value,product_name,color_name,quantity,unit_price,discount_percentage,subtotal) VALUES(?,?,?,?,?,?,?,?,?,?)',
                [$orderId, $v['variant_id'], $size['size_id'] ?? null, $size['size_value'] ?? null, $v['product_name'], $v['color_name'], $qty, $v['price'], $v['discount_percentage'], round((float) $v['price'] * $qty, 2)]);
        db_exec('UPDATE variant_location_stock SET stock_quantity=? WHERE variant_id=? AND service_area_id=?', [$new, $v['variant_id'], $areaId]);
        db_exec("INSERT INTO stock_movements(variant_id,service_area_id,quantity_change,previous_quantity,new_quantity,reason,order_id) VALUES(?,?,?,?,?,'order_placed',?)", [$v['variant_id'], $areaId, -$qty, $old, $new, $orderId]);
    }
    db_exec("INSERT INTO payments(order_id,payment_method,payment_status,amount,transaction_id) VALUES(?,?,'pending',?,?)",
            [$orderId, $method, $total, $method === 'esewa' ? 'PAILA-' . $orderId . '-' . bin2hex(random_bytes(8)) : null]);
    admin_log($adminId, 'created', 'order', $orderId, $name);
    return $orderId;
}

function paila_admin_set_note(int $orderId, string $note, int $adminId): void {
    if (!db_val('SELECT 1 FROM orders WHERE order_id=?', [$orderId])) throw new RuntimeException('Order not found.');
    $note = mb_substr(trim($note), 0, 250);
    db_exec('UPDATE order_address_snapshots SET delivery_note=? WHERE order_id=?', [$note === '' ? null : $note, $orderId]);
    admin_log($adminId, 'changed note', 'order', $orderId);
}
