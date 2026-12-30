<?php
// php tests/order_test.php — checks the order rules with stand-in data. No database is touched and no SQL runs.
if (PHP_SAPI !== 'cli') exit;

$fake = [];
define('PAILA_PHOTO_DIR', sys_get_temp_dir()); // test uploads stay out of the project
function esewa_gate(int $id): string { return $GLOBALS['fake']['gate']; }
function esewa_status(array $p, float $amount): array { return ['status' => $GLOBALS['fake']['esewa'], 'ref_id' => 'REF1']; }
function reset_fake(array $item = [], array $over = []): void {
    global $fake;
    $item += ['cart_item_id' => 7, 'variant_id' => 3, 'size_id' => null, 'quantity' => 2, 'size_value' => null, 'color_name' => 'Black',
              'variant_active' => 1, 'product_name' => 'Bag', 'price' => '1000.00', 'discount_percentage' => '10.00', 'product_active' => 1, 'has_sizes' => 0];
    $fake = $over + ['items' => [$item], 'stock' => 5, 'areas' => ['Butwal' => 3], 'address' => 0, 'writes' => [], 'log' => [],
                     'migrated' => false, 'order' => null, 'payment' => null, 'gate' => 'cod', 'flagged' => false, 'esewa' => 'COMPLETE'];
}
function getDB(): object {
    return new class {
        function begin_transaction(): void { $GLOBALS['fake']['log'][] = 'begin'; }
        function commit(): void { $GLOBALS['fake']['log'][] = 'commit'; }
        function rollback(): void { $GLOBALS['fake']['log'][] = 'rollback'; }
    };
}
function db_all(string $q, array $p = []): array { return $GLOBALS['fake']['items']; }
function db_row(string $q, array $p = []): ?array {
    if (str_contains($q, 'FROM orders')) return $GLOBALS['fake']['order'];
    return str_contains($q, 'FROM payments') ? $GLOBALS['fake']['payment'] : null;
}
function db_val(string $q, array $p = []): mixed {
    global $fake;
    if (str_contains($q, 'information_schema')) return (int) $fake['migrated'];
    if (str_contains($q, 'FROM service_areas')) return $fake['areas'][$p[0]] ?? null;
    if (str_contains($q, 'FROM variant_location_stock')) return $fake['stock'];
    return $fake['address'] ?: null;
}
function db_exec(string $q, array $p = []): int { $GLOBALS['fake']['writes'][] = [$q, $p]; return $GLOBALS['fake']['flagged'] && str_contains($q, 'SET refund_due_at') ? 0 : 1; }
function db_insert_id(): int { return 42; }
require __DIR__ . '/../config/order.php';

$failed = 0; $ran = 0;
function check(string $name, bool $ok): void { global $failed, $ran; $ran++; $failed += !$ok; echo ($ok ? 'PASS ' : 'FAIL ') . "$name\n"; }
function wrote(string $start): array { return array_values(array_filter($GLOBALS['fake']['writes'], fn($w) => str_starts_with(ltrim($w[0]), $start))); }
$form = ['payment_method' => 'cod', 'recipient_name' => 'Test Person', 'recipient_phone' => '9800000000', 'street_address' => 'Street 1',
         'city' => 'Butwal Sub-Metropolitan City', 'expected_total' => 1800];
function rejects(string $name, array $body, string $text, array $item = [], array $over = []): void {
    reset_fake($item, $over);
    try { paila_place_order(1, $body); check($name, false); }
    catch (PailaOrderError $e) { check($name, str_contains($e->getMessage(), $text) && !wrote('INSERT INTO orders') && !in_array('commit', $GLOBALS['fake']['log'], true)); }
}

foreach (['Butwal Sub-Metropolitan City' => 'Butwal', 'Bharatpur Metropolitan City' => 'Chitwan', 'Kirtipur Municipality' => 'Kathmandu',
          'Kathmandu Metropolitan City' => 'Kathmandu', 'pokhara' => 'Pokhara', 'Biratnagar Metropolitan City' => 'Biratnagar',
          'Lalitpur Metropolitan City' => null, 'Siddharthanagar Municipality' => null, 'Kalika Rural Municipality' => null] as $city => $want) {
    check("city $city", paila_delivery_city($city) === $want);
}
check('pin inside its city', paila_pin_in_area('Pokhara', 28.2096, 83.9856));
check('Kathmandu pin rejected for Pokhara', !paila_pin_in_area('Pokhara', 27.7172, 85.3240));
reset_fake();
try { paila_place_order(1, $form, 99); check('other city address refused', false); }
catch (PailaOrderError $e) { check('other city address refused', str_contains($e->getMessage(), 'Deliver to') && !wrote('INSERT INTO orders')); }
check('discount rounding', paila_sale_price(549, 15) === 466.65 && paila_sale_price(100, 0) === 100.0);

reset_fake();
$r = paila_place_order(1, $form);
check('COD order saved and committed', $r === ['order_id' => 42, 'total' => 1800.0, 'redirect_url' => null] && end($fake['log']) === 'commit');
check('order totals: subtotal, discount, total', array_slice(wrote('INSERT INTO orders')[0][1], 3, 3) === [2000.0, 200.0, 1800.0]);
check('order starts as placed (Pending)', str_contains(wrote('INSERT INTO orders')[0][0], "'placed'"));
check('one order item saved', count(wrote('INSERT INTO order_items')) === 1);
check('one admin notification', count(wrote('INSERT INTO admin_notifications')) === 1);
check('stock 5 -> 3', wrote('UPDATE variant_location_stock')[0][1] === [3, 3, 3]);
check('payment pending for the discounted total', wrote('INSERT INTO payments')[0][1] === [42, 'cod', 1800.0, null]);
check('only the ordered cart line removed', wrote('DELETE FROM cart_items')[0][1] === [7]);

reset_fake();
$r = paila_place_order(1, ['payment_method' => 'esewa'] + $form);
check('eSewa order redirects to the server payment page', $r['redirect_url'] === 'payment/esewa-start.php?order_id=42'
      && preg_match('/^PAILA-42-[0-9a-f]{16}$/', wrote('INSERT INTO payments')[0][1][3]) === 1);

reset_fake([], ['address' => 9]);
paila_place_order(1, $form);
check('a matching saved address is reused', !wrote('INSERT INTO addresses') && wrote('INSERT INTO orders')[0][1][1] === 9);

rejects('unknown payment method', ['payment_method' => 'khalti'] + $form, 'eSewa or Cash');
rejects('empty cart', $form, 'empty', [], ['items' => []]);
rejects('inactive product', $form, 'no longer available', ['product_active' => 0]);
rejects('quantity over the limit', $form, 'between 1 and', ['quantity' => 11]);
rejects('size missing', $form, 'size', ['has_sizes' => 1]);
rejects('price changed since the page loaded', ['expected_total' => 2000] + $form, 'changed');
rejects('city not served', ['city' => 'Lalitpur Metropolitan City'] + $form, 'not available');
rejects('city switched off in the database', $form, 'not available', [], ['areas' => []]);
rejects('bad phone', ['recipient_phone' => 'abc'] + $form, 'phone');
rejects('not enough stock', $form, 'Only 1', [], ['stock' => 1]);
rejects('out of stock', $form, 'out of stock', [], ['stock' => null]);

// Address extras and snapshot
$extra = $form + ['ward' => 'Ward No. 11', 'landmark' => 'Temple', 'delivery_note' => 'Blue gate', 'province' => 'Lumbini', 'district' => 'Rupandehi'];
reset_fake(); paila_place_order(1, $extra);
check('before the migration no new columns or tables are written', !wrote('INSERT INTO order_address_snapshots') && !wrote('UPDATE addresses SET province'));
reset_fake([], ['migrated' => true]); paila_place_order(1, $extra);
check('ward and landmark saved on the address', wrote('UPDATE addresses SET province')[0][1] === ['Lumbini', 'Rupandehi', 'Temple', 'Blue gate', 11, 42, 1]);
check('order gets an address snapshot with its note', array_slice(wrote('INSERT INTO order_address_snapshots')[0][1], 0, 3) === [42, 'Blue gate', null]);
check('address line', paila_address_line(['street_address' => 'Street 1', 'ward_no' => 11, 'city' => 'Butwal', 'district' => 'Rupandehi']) === 'Street 1, Ward 11, Butwal, Rupandehi');

// Delivery photo
$png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
$name = paila_save_photo($png);
check('a real photo is stored under a random name', preg_match('/^[0-9a-f]{32}\.png$/', $name) === 1 && is_file(PAILA_PHOTO_DIR . "/$name"));
@unlink(PAILA_PHOTO_DIR . "/$name");
foreach (['script disguised as an image' => 'data:image/png;base64,' . base64_encode('<?php echo 1;'), 'wrong type' => 'data:text/html;base64,PGI+',
          'oversized' => 'data:image/png;base64,' . str_repeat('A', 7_000_001)] as $label => $bad) {
    try { paila_save_photo($bad); check("photo rejected: $label", false); } catch (PailaOrderError) { check("photo rejected: $label", true); }
}

// Cancellation and refunds
$pending = ['order' => ['order_status' => 'placed', 'service_area_id' => 3, 'stock_restored' => 0]];
$paid = $pending + ['gate' => 'paid', 'payment' => ['payment_status' => 'paid', 'amount' => '1800.00']];
function cancel_with(array $over): ?string {
    reset_fake([], $over);
    try { paila_cancel_order(42, 1); return null; } catch (PailaOrderError $e) { return $e->getMessage(); }
}
check('paid cancel records refund due', cancel_with($paid + ['migrated' => true]) === null && count(wrote('UPDATE payments SET refund_due_at')) === 1);
check('Admin is notified once', count(wrote('INSERT INTO admin_notifications')) === 1);
check('payment is not marked refunded', !array_filter($fake['writes'], fn($w) => str_contains($w[0], "'refunded'")));
check('stock restored once', count(wrote('UPDATE variant_location_stock')) === 1);
cancel_with($paid + ['migrated' => true, 'flagged' => true]);
check('an already flagged refund does not notify again', !wrote('INSERT INTO admin_notifications'));
cancel_with(['order' => ['order_status' => 'placed', 'service_area_id' => 3, 'stock_restored' => 1]] + $paid + ['migrated' => true]);
check('already restored stock is not restored again', !wrote('UPDATE variant_location_stock'));
reset_fake([], $pending); paila_cancel_order(42, 1, 'Other: ' . str_repeat('x', 300));
$saved = array_values(wrote("UPDATE orders SET order_status='cancelled'"))[0][1];
check('the chosen reason is saved, cut to the column size', str_starts_with($saved[0], 'Other: ') && mb_strlen($saved[0]) === 255);
check('COD cancel owes no refund', cancel_with($pending) === null && !wrote('UPDATE payments'));
check('unverified eSewa payment blocks cancel', str_contains((string) cancel_with(['gate' => 'unknown'] + $pending), 'not confirmed') && !$fake['writes']);
check('paid cancel refused without the refund migration', str_contains((string) cancel_with($paid), 'refund tracking') && !$fake['writes'] && end($fake['log']) === 'rollback');
check('a confirmed order cannot be cancelled', str_contains((string) cancel_with(['order' => ['order_status' => 'confirmed']]), 'no longer') && !$fake['writes']);

$due = ['payment' => ['payment_id' => 5, 'payment_status' => 'paid', 'amount' => '1800.00', 'refund_due_at' => '2026-12-28 10:00:00']];
foreach (['COMPLETE', 'PARTIAL_REFUND', 'PENDING'] as $status) {
    reset_fake([], $due + ['esewa' => $status]);
    try { paila_confirm_refund(42, 9); check("refund stays due on $status", false); } catch (PailaOrderError) { check("refund stays due on $status", !$fake['writes']); }
}
reset_fake([], $due + ['esewa' => 'FULL_REFUND']); paila_confirm_refund(42, 9);
check('FULL_REFUND completes it with the reference', wrote('UPDATE payments SET payment_status=\'refunded\'')[0][1] === ['REF1', 5]);

check('only recorded step times are returned', array_keys(paila_order_times(['placed_at' => '2026-12-28 10:30:00', 'assigned_at' => null, 'delivered_at' => '2026-12-29 09:00:00'])) === ['placed', 'delivered']);

reset_fake(); $fake['items'][] = ['cart_item_id' => 8] + $fake['items'][0]; paila_place_order(1, ['cart_item_ids' => [7]] + $form);
check('unticked line not ordered or removed', count(wrote('INSERT INTO order_items')) === 1 && array_column(wrote('DELETE FROM cart_items'), 1) === [[7]]);
rejects('nothing ticked places no order', ['cart_item_ids' => []] + $form, 'changed');

echo $failed ? "$failed of $ran checks FAILED\n" : "All $ran checks passed\n";
exit($failed ? 1 : 0);
