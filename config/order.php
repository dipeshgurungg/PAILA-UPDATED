<?php
/**
 * PAILA — customer order rules and order placement.
 * Uses the db_* helpers from config/db.php, which the caller loads (tests supply fakes).
 */

const PAILA_MAX_QTY_PER_LINE = 10; // same ceiling as user/api-cart-update.php
if (!defined('PAILA_PHOTO_DIR')) define('PAILA_PHOTO_DIR', __DIR__ . '/../uploads/houses'); // closed to the web by .htaccess

/** An error whose message is safe to show to the customer. */
final class PailaOrderError extends RuntimeException
{
    public function __construct(string $message, public int $status = 422) { parent::__construct($message); }
}

/** The price the customer pays for one unit, as the product page shows it. */
function paila_sale_price(float $price, float $discountPercent): float
{
    if ($discountPercent > 0 && $discountPercent < 5) $discountPercent = 0;
    return round($price * (1 - max(0.0, min(100.0, $discountPercent)) / 100), 2);
}

/** Approved delivery city for a municipality name from the checkout form, or null. */
function paila_delivery_city(string $city): ?string
{
    // Whole Kathmandu and Chitwan districts count; elsewhere only the city itself.
    static $areas = [
        'Kathmandu'  => ['kathmandu', 'kirtipur', 'budhanilkantha', 'tokha', 'gokarneshwor', 'chandragiri', 'nagarjun',
                         'tarakeshwar', 'kageshwori manohara', 'kageshwari manohara', 'dakshinkali', 'shankharapur'],
        'Pokhara'    => ['pokhara', 'pokhara lekhnath'],
        'Butwal'     => ['butwal'],
        'Chitwan'    => ['chitwan', 'bharatpur', 'ratnanagar', 'khairahani', 'rapti', 'kalika', 'madi'],
        'Biratnagar' => ['biratnagar'],
    ];
    $name = preg_replace('/\s+/', ' ', strtolower(trim($city)));
    // "Rural Municipality" stays unmatched on purpose: same names exist outside these districts.
    $name = preg_replace('/ (sub[- ]?metropolitan city|metropolitan city|municipality)$/', '', $name);
    foreach ($areas as $area => $names) if (in_array($name, $names, true)) return $area;
    return null;
}

/** City centre and radius in km that a map pin must fall inside. */
const PAILA_AREA_PINS = [
    'Kathmandu' => [27.7172, 85.3240, 14], 'Pokhara' => [28.2096, 83.9856, 15], 'Butwal' => [27.7006, 83.4484, 10],
    'Chitwan' => [27.6833, 84.4333, 50], 'Biratnagar' => [26.4525, 87.2718, 10],
];

function paila_pin_in_area(string $area, float $lat, float $lng): bool {
    if (!isset(PAILA_AREA_PINS[$area])) return true; // a city added later has no pin rule yet
    [$y, $x, $km] = PAILA_AREA_PINS[$area];
    return hypot(($lat - $y) * 111, ($lng - $x) * 111 * cos(deg2rad($y))) <= $km;
}

/** The service area an address belongs to. Only Kathmandu and Chitwan count by district. */
function paila_address_area(string $city, string $district): ?string {
    $byDistrict = ['kathmandu' => 'Kathmandu', 'chitwan' => 'Chitwan'][strtolower(trim($district))] ?? null;
    return paila_delivery_city($city) ?? (str_contains(strtolower($city), 'rural') ? null : $byDistrict);
}

/** True once a proposed migration has added the column, so the code also runs before it. */
function paila_has_column(string $table, string $column): bool
{
    return (bool) db_val('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $column]);
}

/** Save ward, landmark, note and so on. Only the keys that were sent are changed. */
function paila_save_address_extras(int $addressId, int $userId, array $b): void
{
    $set = []; $args = [];
    foreach (['province' => 60, 'district' => 60, 'tole' => 100, 'address_detail' => 255, 'landmark' => 150, 'delivery_note' => 250, 'ward' => 20] as $key => $max) {
        if (!array_key_exists($key, $b)) continue;
        $v = is_string($b[$key]) ? mb_substr(trim($b[$key]), 0, $max) : '';
        if ($key === 'ward') $v = preg_match('/(?<!\d)[1-9]\d?(?!\d)/', $v, $m) ? (int) $m[0] : '';
        $set[] = ($key === 'ward' ? 'ward_no' : $key) . '=?';
        $args[] = $v === '' ? null : $v;
    }
    if (!$set || !paila_has_column('addresses', 'ward_no')) return;
    db_exec('UPDATE addresses SET ' . implode(',', $set) . ' WHERE address_id=? AND user_id=?', [...$args, $addressId, $userId]);
}

/** Store an uploaded delivery photo (data: URL) under a random name; null when none was sent. */
function paila_save_photo(mixed $data): ?string
{
    if (!is_string($data) || $data === '') return null;
    $error = new PailaOrderError('Upload a JPG, PNG or WEBP photo of up to 5MB.');
    if (strlen($data) > 7_000_000 || !preg_match('#^data:image/(jpeg|png|webp);base64,#', $data)) throw $error;
    $bytes = base64_decode(substr($data, strpos($data, ',') + 1), true);
    $info = $bytes === false || strlen($bytes) > 5 * 1024 * 1024 ? false : @getimagesizefromstring($bytes);
    $ext = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;
    if (!$ext) throw $error;
    $name = bin2hex(random_bytes(16)) . ".$ext";
    if (file_put_contents(PAILA_PHOTO_DIR . "/$name", $bytes) === false) throw new RuntimeException('Could not store the delivery photo.');
    return $name;
}

/** Address as it was when each order was placed, keyed by order_id. Empty before the migration. */
/** The one order number shown on every screen. */
function paila_order_no(int $id): string { return 'PAI-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT); }

/** 4-digit code the customer tells the rider at handover. Derived from a stored secret, so orders need no new column. */
function paila_delivery_code(int $orderId): string
{
    $secret = (string) db_val("SELECT setting_value FROM app_settings WHERE setting_key='delivery_code_secret'");
    if ($secret === '') { // first use only; the customer page polls this, so it must not write every time
        db_exec("INSERT IGNORE INTO app_settings (setting_key,setting_value) VALUES ('delivery_code_secret',?)", [bin2hex(random_bytes(32))]);
        $secret = (string) db_val("SELECT setting_value FROM app_settings WHERE setting_key='delivery_code_secret'");
    }
    return sprintf('%04d', hexdec(substr(hash_hmac('sha256', (string) $orderId, $secret), 0, 7)) % 10000);
}

function paila_snapshots(array $orderIds): array
{
    if (!$orderIds || !paila_has_column('order_address_snapshots', 'order_id')) return [];
    $marks = implode(',', array_fill(0, count($orderIds), '?'));
    return array_column(db_all("SELECT * FROM order_address_snapshots WHERE order_id IN ($marks)", array_values($orderIds)), null, 'order_id');
}

/** Order rows with the current address replaced by the snapshot, where there is one. */
function paila_with_snapshots(array $rows): array
{
    $snap = paila_snapshots(array_column($rows, 'order_id'));
    return array_map(fn($o) => array_merge($o, $snap[$o['order_id']] ?? []), $rows);
}

function paila_address_line(array $a): string
{
    $district = ($a['district'] ?? '') === ($a['city'] ?? '') ? null : ($a['district'] ?? null);
    return implode(', ', array_filter([$a['street_address'] ?? null, $a['address_detail'] ?? null, $a['tole'] ?? null,
        empty($a['ward_no']) ? null : 'Ward ' . $a['ward_no'], $a['city'] ?? null, $district]));
}

/**
 * Validate the delivery details and return [address_id, service_area_id].
 * The typed fields win over address_id, so edits made after picking a saved address are not lost.
 * Must run inside the order transaction.
 */
function paila_order_address(int $userId, array $b, ?int $chosenArea = null): array
{
    $text = fn(string $k): string => is_string($b[$k] ?? null) ? trim($b[$k]) : '';
    [$name, $phone, $street, $city] = [$text('recipient_name'), $text('recipient_phone'), $text('street_address'), $text('city')];

    $saved = null;
    if ($name . $phone . $street . $city === '') {
        $saved = db_row('SELECT * FROM addresses WHERE address_id=? AND user_id=? FOR UPDATE',
                        [(int) ($b['address_id'] ?? 0), $userId]);
        if (!$saved) throw new PailaOrderError('Select a valid delivery address.');
        [$name, $phone, $street, $city] = array_map(fn($k) => trim((string) $saved[$k]), ['recipient_name', 'recipient_phone', 'street_address', 'city']);
    }

    if ($name === '' || $phone === '' || $street === '' || $city === '') throw new PailaOrderError('Delivery details are incomplete.');
    if (mb_strlen($name) > 100 || mb_strlen($street) > 255 || mb_strlen($city) > 100) throw new PailaOrderError('The name or address is too long.');
    if (!preg_match('/^9[78][0-9]{8}$/D', $phone)) throw new PailaOrderError('Enter a valid phone number: 10 digits, starting with 98 or 97.');

    $deliveryCity = paila_address_area($city, $saved ? (string) ($saved['district'] ?? '') : $text('district'));
    $areaId = $deliveryCity
        ? (int) db_val("SELECT service_area_id FROM service_areas WHERE city_name=? AND status='active' LIMIT 1", [$deliveryCity])
        : 0;
    if (!$areaId) throw new PailaOrderError('Delivery is not available for this location. We deliver to ' . implode(', ', array_column(db_all("SELECT city_name FROM service_areas WHERE status='active' ORDER BY service_area_id"), 'city_name')) . '.');

    if ($chosenArea && $areaId !== $chosenArea) {
        throw new PailaOrderError("This address is in $deliveryCity, which is not your \"Deliver to\" city. Change \"Deliver to\" or use another address.", 409);
    }

    $coord = fn(string $k, float $max) => is_numeric($b[$k] ?? null) && abs((float) $b[$k]) <= $max ? round((float) $b[$k], 7) : null;
    $lat = $coord('latitude', 90);
    $lng = $coord('longitude', 180);
    if ($lat !== null && $lng !== null && !paila_pin_in_area($deliveryCity, $lat, $lng)) {
        throw new PailaOrderError("The map pin is outside $deliveryCity. Pin your delivery spot inside the city.");
    }

    $id = $saved ? (int) $saved['address_id'] : (int) db_val(
        'SELECT address_id FROM addresses WHERE user_id=? AND recipient_name=? AND recipient_phone=? AND street_address=? AND city=? AND COALESCE(label,\'\') <> \'~deleted~\' LIMIT 1',
        [$userId, $name, $phone, $street, $city]
    );
    if ($id) {
        db_exec('UPDATE addresses SET service_area_id=?, latitude=COALESCE(?, latitude), longitude=COALESCE(?, longitude) WHERE address_id=? AND user_id=?',
                [$areaId, $lat, $lng, $id, $userId]);
        return [$id, $areaId];
    }
    db_exec(
        'INSERT INTO addresses(user_id,service_area_id,label,recipient_name,recipient_phone,street_address,city,zip,latitude,longitude,is_default)
         VALUES(?,?,?,?,?,?,?,?,?,?,(SELECT IF(COUNT(*)=0,1,0) FROM (SELECT address_id FROM addresses WHERE user_id=?) a))',
        [$userId, $areaId, mb_substr($text('label') ?: 'Home', 0, 50), $name, $phone, $street, $city, mb_substr($text('zip'), 0, 20), $lat, $lng, $userId]
    );
    return [db_insert_id(), $areaId];
}

/**
 * Turn the customer's database cart into an order, in one transaction.
 * Prices, discounts and stock always come from the database, never from the browser.
 */
function paila_place_order(int $userId, array $b, ?int $chosenArea = null): array
{
    $method = $b['payment_method'] ?? '';
    if ($method !== 'cod' && $method !== 'esewa') throw new PailaOrderError('Choose eSewa or Cash on Delivery.');

    $photo = null;
    getDB()->begin_transaction();
    try {
        // Locks the cart rows: a second submission waits here and then finds the cart empty.
        $items = db_all(
            'SELECT ci.cart_item_id, ci.variant_id, ci.size_id, ci.quantity, so.size_value, pv.color_name, pv.is_active AS variant_active,
                    p.product_name, p.price, p.discount_percentage, p.is_active AS product_active,
                    EXISTS(SELECT 1 FROM product_size_options s WHERE s.product_id=p.product_id) AS has_sizes
             FROM cart_items ci JOIN carts c ON c.cart_id=ci.cart_id
             JOIN product_variants pv ON pv.variant_id=ci.variant_id JOIN products p ON p.product_id=pv.product_id
             LEFT JOIN product_size_options so ON so.size_id=ci.size_id AND so.product_id=p.product_id
             WHERE c.user_id=? ORDER BY ci.variant_id, ci.cart_item_id FOR UPDATE',
            [$userId]
        );
        if (!$items) throw new PailaOrderError('Your cart is empty.');
        // Order only the lines shown on the checkout page (the ticked ones).
        if (isset($b['cart_item_ids'])) {
            $ids = array_unique(array_map('intval', (array) $b['cart_item_ids']));
            $items = array_values(array_filter($items, fn($i) => in_array((int) $i['cart_item_id'], $ids, true)));
            if (!$items || count($items) !== count($ids)) throw new PailaOrderError('Your cart has changed. Check your cart and try again.', 409);
        }

        $gross = 0.0; $total = 0.0; $needed = []; $names = [];
        foreach ($items as $i) {
            $name = $i['product_name']; $qty = (int) $i['quantity'];
            if (!$i['product_active'] || !$i['variant_active']) throw new PailaOrderError("$name is no longer available. Remove it from your cart.");
            if ($qty < 1 || $qty > PAILA_MAX_QTY_PER_LINE) throw new PailaOrderError('Choose between 1 and ' . PAILA_MAX_QTY_PER_LINE . " of $name.");
            if ($i['has_sizes'] ? $i['size_value'] === null : $i['size_id'] !== null) throw new PailaOrderError("Remove $name from your cart and choose its size again.");
            $sale = paila_sale_price((float) $i['price'], (float) $i['discount_percentage']);
            if ($sale <= 0) throw new PailaOrderError("$name has no valid price right now.");
            $gross += (float) $i['price'] * $qty;
            $total += $sale * $qty;
            $needed[$i['variant_id']] = ($needed[$i['variant_id']] ?? 0) + $qty;
            $names[$i['variant_id']] = $name;
        }
        $gross = round($gross, 2); $total = round($total, 2);
        if (is_numeric($b['expected_total'] ?? null) && abs((float) $b['expected_total'] - $total) > 0.009) {
            throw new PailaOrderError('Prices or items in your cart have changed. Refresh the page and check your order first.', 409);
        }

        [$addressId, $areaId] = paila_order_address($userId, $b, $chosenArea);
        paila_save_address_extras($addressId, $userId, $b);

        // Stock is per colour per city; all sizes of a colour share it.
        $stocks = [];
        foreach ($needed as $variantId => $qty) {
            $have = db_val('SELECT stock_quantity FROM variant_location_stock WHERE variant_id=? AND service_area_id=? FOR UPDATE', [$variantId, $areaId]);
            if ($have === null || (int) $have < $qty) {
                $name = $names[$variantId];
                throw new PailaOrderError((int) $have > 0 ? "Only $have of $name left in your delivery city." : "$name is out of stock in your delivery city.", 409);
            }
            $stocks[$variantId] = (int) $have;
        }

        db_exec("INSERT INTO orders(user_id,address_id,service_area_id,subtotal,automatic_discount_amount,delivery_fee,total_amount,payment_method,order_status) VALUES(?,?,?,?,?,0,?,?,'placed')",
                [$userId, $addressId, $areaId, $gross, round($gross - $total, 2), $total, $method]);
        $orderId = db_insert_id();

        // Copy the address into the order, so later edits never change this order.
        if (paila_has_column('order_address_snapshots', 'order_id')) {
            $photo = paila_save_photo($b['photo'] ?? null);
            $note = is_string($b['delivery_note'] ?? null) ? mb_substr(trim($b['delivery_note']), 0, 250) : '';
            db_exec('INSERT INTO order_address_snapshots(order_id,recipient_name,recipient_phone,province,district,city,ward_no,tole,street_address,address_detail,landmark,delivery_note,landmark_photo,latitude,longitude)
                     SELECT ?,recipient_name,recipient_phone,province,district,city,ward_no,tole,street_address,address_detail,landmark,?,?,latitude,longitude FROM addresses WHERE address_id=?',
                    [$orderId, $note === '' ? null : $note, $photo, $addressId]);
        }

        foreach ($items as $i) {
            $variantId = $i['variant_id']; $qty = (int) $i['quantity'];
            $old = $stocks[$variantId];
            $new = $stocks[$variantId] = $old - $qty;
            // subtotal is before discount, like orders.subtotal; discount_percentage records the saving.
            db_exec('INSERT INTO order_items(order_id,variant_id,size_id,size_value,product_name,color_name,quantity,unit_price,discount_percentage,subtotal) VALUES(?,?,?,?,?,?,?,?,?,?)',
                    [$orderId, $variantId, $i['size_id'], $i['size_value'], $i['product_name'], $i['color_name'], $qty, $i['price'], $i['discount_percentage'], round((float) $i['price'] * $qty, 2)]);
            db_exec('UPDATE variant_location_stock SET stock_quantity=? WHERE variant_id=? AND service_area_id=?', [$new, $variantId, $areaId]);
            db_exec("INSERT INTO stock_movements(variant_id,service_area_id,quantity_change,previous_quantity,new_quantity,reason,order_id) VALUES(?,?,?,?,?,'order_placed',?)",
                    [$variantId, $areaId, -$qty, $old, $new, $orderId]);
        }

        // The eSewa reference is created here, on the server only.
        $transactionId = $method === 'esewa' ? 'PAILA-' . $orderId . '-' . bin2hex(random_bytes(8)) : null;
        db_exec("INSERT INTO payments(order_id,payment_method,payment_status,amount,transaction_id) VALUES(?,?,'pending',?,?)", [$orderId, $method, $total, $transactionId]);
        // Same transaction as the order; a retried request_id returns before reaching this.
        db_exec("INSERT INTO admin_notifications(notification_type,title,entity_type,entity_id) VALUES('new_order','New order','order',?)", [$orderId]);
        // Remove only the lines that were ordered, not anything added meanwhile.
        foreach ($items as $i) db_exec('DELETE FROM cart_items WHERE cart_item_id=?', [$i['cart_item_id']]);
        getDB()->commit();
    } catch (Throwable $e) {
        getDB()->rollback();
        if ($photo) @unlink(PAILA_PHOTO_DIR . "/$photo");
        throw $e;
    }

    return [
        'order_id' => $orderId,
        'total' => $total,
        // The eSewa form is built and signed by the server, not by browser JavaScript.
        'redirect_url' => $method === 'esewa' ? 'payment/esewa-start.php?order_id=' . $orderId : null,
    ];
}

// DB order_status -> customer dashboard status. 'assigned' comes after confirmation, so it still reads Confirmed.
const PAILA_CUSTOMER_STATUS = ['placed'=>'placed','confirmed'=>'confirmed','assigned'=>'assigned','accepted'=>'accepted',
    'out_for_delivery'=>'out_for_delivery','delivered'=>'delivered','cancelled'=>'cancelled'];

/** Real recorded time of each step, keyed by status; a step with no record is left out. */
function paila_order_times(array $o): array {
    $times = [];
    foreach (['placed', 'confirmed', 'assigned', 'accepted', 'out_for_delivery', 'delivered', 'cancelled'] as $step) {
        $at = $o[$step . '_at'] ?? null;
        if ($at) $times[$step] = date('M j, Y • g:i A', strtotime($at));
    }
    return $times;
}

/** False until the add_confirmed_status migration is applied. Checked first: non-strict MariaDB would save '' for an unknown ENUM value. */
function paila_can_confirm(): bool {
    return str_contains((string) db_val("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='order_status'"), "'confirmed'");
}

/** Admin accepts a Pending order. Needs config/esewa.php. */
function paila_confirm_order(int $id, int $adminId): void {
    if (!paila_can_confirm()) throw new PailaOrderError('Confirmation needs the confirmed-status database migration. Nothing was changed.', 409);
    getDB()->begin_transaction();
    try {
        $o = db_row('SELECT order_status FROM orders WHERE order_id=? FOR UPDATE', [$id]);
        if (!$o) throw new PailaOrderError('Order not found.', 404);
        if ($o['order_status'] !== 'placed') throw new PailaOrderError('This order is no longer Pending.', 409);
        if (!in_array(esewa_gate($id), ['cod', 'paid'], true)) throw new PailaOrderError('eSewa payment is not verified.', 409);
        if (db_exec("UPDATE orders SET order_status='confirmed', confirmed_at=NOW() WHERE order_id=? AND order_status='placed'", [$id]) !== 1) {
            throw new PailaOrderError('This order is no longer Pending.', 409);
        }
        db_exec("INSERT INTO admin_activity_logs(admin_user_id,action,entity_type,entity_id,details) VALUES(?,'confirmed order','order',?,NULL)", [$adminId, $id]);
        getDB()->commit();
    } catch (Throwable $e) {
        getDB()->rollback();
        throw $e;
    }
}

/**
 * Record that a cancelled, paid eSewa order is owed a refund. Call inside the cancel transaction.
 * The payment stays 'paid' until eSewa itself reports the refund.
 */
function paila_flag_refund(int $id, ?int $adminId = null): bool {
    $p = db_row("SELECT payment_status, amount FROM payments WHERE order_id=? AND payment_method='esewa' FOR UPDATE", [$id]);
    if (($p['payment_status'] ?? '') !== 'paid') return false;
    if (!paila_has_column('payments', 'refund_due_at')) {
        throw new PailaOrderError('This paid order cannot be cancelled yet: refund tracking is not set up. Nothing was changed.', 409);
    }
    if (db_exec('UPDATE payments SET refund_due_at=NOW() WHERE order_id=? AND refund_due_at IS NULL', [$id]) !== 1) return false;
    db_exec("INSERT INTO admin_notifications(notification_type,title,entity_type,entity_id) VALUES('refund_due','Refund due','order',?)", [$id]);
    db_exec("INSERT INTO admin_activity_logs(admin_user_id,action,entity_type,entity_id,details) VALUES(?,'refund due','order',?,?)", [$adminId, $id, 'Rs. ' . $p['amount']]);
    return true;
}

/** Mark a due refund completed, only when eSewa reports a full refund. Call inside a transaction; needs config/esewa.php. */
function paila_confirm_refund(int $id, int $adminId): void {
    $p = db_row("SELECT * FROM payments WHERE order_id=? AND payment_method='esewa' FOR UPDATE", [$id]);
    if (!$p || empty($p['refund_due_at']) || $p['payment_status'] !== 'paid') throw new PailaOrderError('No refund is due for this order.', 409);
    $s = esewa_status($p, (float) $p['amount']);
    $status = (string) ($s['status'] ?? 'no status');
    if ($status !== 'FULL_REFUND') throw new PailaOrderError("eSewa does not show a full refund yet (it says $status). It stays Refund due.", 409);
    db_exec("UPDATE payments SET payment_status='refunded', refunded_at=NOW(), refund_reference=? WHERE payment_id=?", [$s['ref_id'] ?? null, $p['payment_id']]);
    db_exec("INSERT INTO admin_activity_logs(admin_user_id,action,entity_type,entity_id,details) VALUES(?,'refund completed','order',?,?)", [$adminId, $id, $s['ref_id'] ?? null]);
}

const PAILA_CANCEL_REASONS = ['Changed my mind', 'Found a better price', 'Ordered by mistake', 'Delivery delay', 'Other'];

/** Customer cancellation of a Pending order: verify payment, flag any refund, restock once. Needs config/esewa.php. */
function paila_cancel_order(int $id, int $userId, string $reason = 'Cancelled by customer'): void {
    getDB()->begin_transaction();
    try {
        // Row lock + status check: a duplicate request waits here, then sees 'cancelled'.
        $o = db_row('SELECT order_status, service_area_id, stock_restored FROM orders WHERE order_id=? AND user_id=? FOR UPDATE', [$id, $userId]);
        if (!$o) throw new PailaOrderError('Order not found.', 404);
        if ($o['order_status'] !== 'placed') throw new PailaOrderError('This order can no longer be cancelled.', 409);
        // Same rule as Admin: no cancel or restock until eSewa says where the money is.
        if (!in_array(esewa_gate($id), ['cod', 'paid', 'failed', 'refunded'], true)) {
            throw new PailaOrderError('eSewa has not confirmed this payment yet. Please try again later or contact support.', 409);
        }
        paila_flag_refund($id);
        if (!$o['stock_restored']) {
            foreach (db_all('SELECT variant_id, quantity FROM order_items WHERE order_id=?', [$id]) as $i) {
                $old = db_val('SELECT stock_quantity FROM variant_location_stock WHERE variant_id=? AND service_area_id=? FOR UPDATE', [$i['variant_id'], $o['service_area_id']]);
                if ($old === null) continue;
                $new = (int) $old + (int) $i['quantity'];
                db_exec('UPDATE variant_location_stock SET stock_quantity=? WHERE variant_id=? AND service_area_id=?', [$new, $i['variant_id'], $o['service_area_id']]);
                db_exec("INSERT INTO stock_movements(variant_id,service_area_id,quantity_change,previous_quantity,new_quantity,reason,order_id) VALUES(?,?,?,?,?,'order_cancelled',?)",
                        [$i['variant_id'], $o['service_area_id'], $i['quantity'], (int) $old, $new, $id]);
            }
        }
        db_exec("UPDATE orders SET order_status='cancelled', cancelled_at=NOW(), stock_restored=1, cancellation_reason=? WHERE order_id=?", [mb_substr($reason, 0, 255), $id]);
        getDB()->commit();
    } catch (Throwable $e) {
        getDB()->rollback();
        throw $e;
    }
}

/**
 * Give back the stock held by eSewa orders left unpaid for 30 minutes.
 * eSewa is asked first: paid orders are marked paid, unclear answers are left alone.
 * Runs from page visits (no cron), at most once every 5 minutes. Needs config/db.php and config/esewa.php.
 */
function paila_release_unpaid(): void
{
    try {
        db_exec("INSERT IGNORE INTO app_settings(setting_key,setting_value) VALUES('esewa_release_at','0')");
        if (db_exec("UPDATE app_settings SET setting_value=UNIX_TIMESTAMP() WHERE setting_key='esewa_release_at' AND setting_value+300<UNIX_TIMESTAMP()") !== 1) return;
        // Random pick, so an order eSewa is still unsure about cannot block the others.
        $due = db_all("SELECT o.order_id, o.user_id FROM orders o JOIN payments p ON p.order_id=o.order_id
            WHERE o.order_status='placed' AND p.payment_method='esewa' AND p.payment_status='pending'
              AND o.placed_at < NOW() - INTERVAL 30 MINUTE ORDER BY RAND() LIMIT 3");
        foreach ($due as $o) {
            $id = (int) $o['order_id'];
            getDB()->begin_transaction();
            try { $state = esewa_gate($id); getDB()->commit(); }
            catch (Throwable $e) { getDB()->rollback(); throw $e; }
            if ($state !== 'failed') continue;
            paila_cancel_order($id, (int) $o['user_id'], 'eSewa payment not completed');
            db_exec("UPDATE payments SET payment_status='failed' WHERE order_id=? AND payment_status='pending'", [$id]);
        }
    } catch (Throwable $e) { error_log('PAILA eSewa release: ' . $e->getMessage()); }
}
