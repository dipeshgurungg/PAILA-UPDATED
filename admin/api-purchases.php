<?php
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function need(bool $ok, string $m, int $c = 422): void { if (!$ok) throw new DomainException($m, $c); }
function day(mixed $v): string {
    $d = DateTime::createFromFormat('!Y-m-d', (string) $v);
    $today = (new DateTime('now', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
    need($d && $d->format('Y-m-d') === $v && $v <= $today, 'Choose a valid date.');
    return $v;
}
/** Split $n units across cities in proportion to the planned allocation (largest remainder). */
function split_units(int $n, array $w): array {
    $t = array_sum($w) ?: 1; $o = []; $rest = [];
    foreach ($w as $c => $q) { $x = $q * $n / $t; $o[$c] = (int) floor($x); $rest[$c] = $x - $o[$c]; }
    arsort($rest);
    foreach (array_slice(array_keys($rest), 0, $n - array_sum($o)) as $c) $o[$c]++;
    return $o;
}
function pay(int $pid, array $b, float $owed): void {
    $a = round((float) ($b['amt'] ?? 0), 2);
    need($a > 0 && $a <= $owed + 0.001, 'Payment must be above zero and within the outstanding balance.');
    db_exec('INSERT INTO supplier_payments (purchase_id,amount,method,reference,paid_on) VALUES (?,?,?,?,?)',
        [$pid, $a, mb_substr((string) ($b['m'] ?? ''), 0, 30), mb_substr((string) ($b['ref'] ?? ''), 0, 150), day($b['date'] ?? '')]);
}

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);
$uid = (int) $u['user_id'];
$areas = array_column(db_all('SELECT service_area_id, city_name FROM service_areas'), 'service_area_id', 'city_name');

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        admin_require_csrf();
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $act = $b['action'] ?? '';
        $db = getDB();
        $db->begin_transaction();
        try {
            if ($act === 'create') {
                $sup = (int) ($b['sup'] ?? 0) - 1000;
                need((bool) db_val('SELECT 1 FROM suppliers WHERE supplier_id=? AND is_active=1', [$sup]), 'Choose an active supplier.');
                $items = []; $sum = 0;
                foreach ((array) ($b['items'] ?? []) as $i) {
                    $vid = (int) db_val("SELECT v.variant_id FROM product_variants v JOIN products p ON p.product_id=v.product_id WHERE p.product_name=? AND COALESCE(v.color_name,'Default')=? LIMIT 1", [(string) ($i['p'] ?? ''), (string) ($i['v'] ?? '')]);
                    $q = (int) ($i['q'] ?? 0); $c = round((float) ($i['c'] ?? 0), 2);
                    $alloc = array_filter(array_map('intval', (array) ($i['a'] ?? [])), fn($n) => $n > 0);
                    need($vid && $q > 0 && $c > 0 && array_sum($alloc) === $q && !array_diff_key($alloc, $areas), 'Check each item: product, quantity, cost and city split.');
                    $items[] = [$vid, $q, $c, json_encode($alloc)]; $sum += $q * $c;
                }
                $ch = round((float) ($b['charges'] ?? 0), 2); $di = round((float) ($b['disc'] ?? 0), 2);
                need($items && $ch >= 0 && $di >= 0 && $di <= $sum + $ch, 'Check the items, charges and discount.');
                $exp = ($b['exp'] ?? '') ?: null;
                need(!$exp || preg_match('/^\d{4}-\d\d-\d\d$/', $exp), 'Check the delivery date.');
                db_exec('INSERT INTO purchases (supplier_id,purchase_date,expected_date,reference,notes,charges,discount,total,status,created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                    [$sup, day($b['date'] ?? ''), $exp, mb_substr((string) ($b['ref'] ?? ''), 0, 100), mb_substr((string) ($b['notes'] ?? ''), 0, 500), $ch, $di, $sum + $ch - $di, ($b['base'] ?? '') === 'Draft' ? 'Draft' : 'Ordered', $uid]);
                $id = db_insert_id();
                foreach ($items as $i) db_exec('INSERT INTO purchase_items (purchase_id,variant_id,quantity,unit_cost,allocation) VALUES (?,?,?,?,?)', [$id, ...$i]);
                if (!empty($b['pay']['amt'])) pay($id, $b['pay'], $sum + $ch - $di);
                $log = 'Purchase created';
            } else {
                $id = (int) ($b['id'] ?? 0);
                $p = db_row('SELECT * FROM purchases WHERE purchase_id=? FOR UPDATE', [$id]);
                need((bool) $p, 'Purchase not found.', 404);
                $paid = (float) db_val('SELECT COALESCE(SUM(amount),0) FROM supplier_payments WHERE purchase_id=?', [$id]);
                $recs = json_decode((string) $p['receipts'], true) ?: [];
                if ($act === 'order') {
                    need($p['status'] === 'Draft', 'Only a draft can be ordered.', 409);
                    db_exec("UPDATE purchases SET status='Ordered' WHERE purchase_id=?", [$id]); $log = 'Purchase ordered';
                } elseif ($act === 'cancel') {
                    need($p['status'] !== 'Cancelled' && !$paid && !$recs, 'Goods or payments are already recorded.', 409);
                    db_exec("UPDATE purchases SET status='Cancelled' WHERE purchase_id=?", [$id]); $log = 'Purchase cancelled';
                } elseif ($act === 'pay') {
                    need($p['status'] === 'Ordered', 'Only ordered purchases can be paid.', 409);
                    pay($id, $b, (float) $p['total'] - $paid); $log = 'Payment recorded';
                } elseif ($act === 'receive') {
                    need($p['status'] === 'Ordered', 'Only ordered purchases can be received.', 409);
                    $date = day($b['date'] ?? '');
                    need($date >= $p['purchase_date'], 'Receiving date is before the purchase date.');
                    $items = db_all('SELECT * FROM purchase_items WHERE purchase_id=? ORDER BY purchase_item_id', [$id]);
                    $lines = [];
                    foreach ((array) ($b['lines'] ?? []) as $l) {
                        $k = (int) ($l['i'] ?? -1); $r = (int) ($l['r'] ?? 0); $bad = (int) ($l['d'] ?? 0);
                        $got = 0; foreach ($recs as $rc) foreach ($rc['lines'] as $x) if ($x['i'] === $k) $got += $x['r'];
                        need(isset($items[$k]) && !isset($lines[$k]) && $r > 0 && $bad >= 0 && $bad <= $r && $got + $r <= $items[$k]['quantity'], 'Received quantity is not valid.');
                        $left = json_decode($items[$k]['allocation'], true);
                        foreach ($recs as $rc) foreach ($rc['lines'] as $x) if ($x['i'] === $k) foreach ($x['u'] as $c => $n) $left[$c] -= $n;
                        $units = split_units($r - $bad, $left);
                        foreach ($units as $city => $n) {
                            if (!$n) continue;
                            $vid = (int) $items[$k]['variant_id']; $area = (int) $areas[$city];
                            db_exec('INSERT IGNORE INTO variant_location_stock (variant_id,service_area_id,stock_quantity) VALUES (?,?,0)', [$vid, $area]);
                            $old = (int) db_val('SELECT stock_quantity FROM variant_location_stock WHERE variant_id=? AND service_area_id=? FOR UPDATE', [$vid, $area]);
                            db_exec('UPDATE variant_location_stock SET stock_quantity=? WHERE variant_id=? AND service_area_id=?', [$old + $n, $vid, $area]);
                            db_exec("INSERT INTO stock_movements (variant_id,service_area_id,quantity_change,previous_quantity,new_quantity,reason,admin_user_id) VALUES (?,?,?,?,?,'adjustment',?)", [$vid, $area, $n, $old, $old + $n, $uid]);
                        }
                        $lines[$k] = ['i' => $k, 'r' => $r, 'd' => $bad, 'u' => $units];
                    }
                    need((bool) $lines, 'Enter a received quantity.');
                    $recs[] = ['id' => 'RC-' . $id . '-' . (count($recs) + 1), 'date' => $date, 'by' => 'Admin', 'lines' => array_values($lines)];
                    db_exec('UPDATE purchases SET receipts=? WHERE purchase_id=?', [json_encode($recs), $id]); $log = 'Goods received';
                } else need(false, 'Unknown action.', 400);
            }
            admin_log($uid, $log, 'purchase', $id);
            $db->commit();
        } catch (Throwable $e) { $db->rollback(); throw $e; }
        reply(['ok' => true, 'id' => 'PO-' . $id]);
    }

    $catalog = []; $inv = [];
    foreach (db_all("SELECT p.product_name n, COALESCE(v.color_name,'Default') c FROM product_variants v JOIN products p ON p.product_id=v.product_id WHERE p.is_active=1 AND v.is_active=1 ORDER BY n, c") as $r) $catalog[$r['n']][] = $r['c'];
    foreach (db_all("SELECT p.product_name n, COALESCE(v.color_name,'Default') c, a.city_name city, s.stock_quantity q FROM variant_location_stock s JOIN product_variants v ON v.variant_id=s.variant_id JOIN products p ON p.product_id=v.product_id JOIN service_areas a ON a.service_area_id=s.service_area_id WHERE a.status='active'") as $r) $inv["{$r['n']}|{$r['c']}|{$r['city']}"] = (int) $r['q'];
    $list = [];
    foreach (db_all('SELECT * FROM purchases ORDER BY purchase_date DESC, purchase_id DESC') as $p) {
        $id = (int) $p['purchase_id'];
        $list[] = ['dbid' => $id, 'id' => 'PO-' . $id, 'sup' => 'SUP-' . (1000 + $p['supplier_id']), 'date' => $p['purchase_date'], 'exp' => (string) $p['expected_date'],
            'ref' => (string) $p['reference'], 'notes' => (string) $p['notes'], 'charges' => (float) $p['charges'], 'disc' => (float) $p['discount'], 'base' => $p['status'],
            'recs' => json_decode((string) $p['receipts'], true) ?: [],
            'items' => array_map(fn($i) => ['p' => $i['product_name'], 'v' => $i['color'], 'q' => (int) $i['quantity'], 'c' => (float) $i['unit_cost'], 'a' => json_decode($i['allocation'], true)],
                db_all("SELECT i.*, pr.product_name, COALESCE(v.color_name,'Default') color FROM purchase_items i JOIN product_variants v ON v.variant_id=i.variant_id JOIN products pr ON pr.product_id=v.product_id WHERE i.purchase_id=? ORDER BY i.purchase_item_id", [$id])),
            'pays' => array_map(fn($y) => ['id' => 'PAY-' . $y['supplier_payment_id'], 'date' => $y['paid_on'], 'amt' => (float) $y['amount'], 'm' => $y['method'], 'ref' => (string) $y['reference']],
                db_all('SELECT * FROM supplier_payments WHERE purchase_id=? ORDER BY supplier_payment_id', [$id])),
            'act' => array_map(fn($a) => [$a['d'], $a['action'], 'Admin'], db_all("SELECT action, DATE(created_at) d FROM admin_activity_logs WHERE entity_type='purchase' AND entity_id=? ORDER BY activity_id", [$id]))];
    }
    reply(['ok' => true, 'csrf' => admin_csrf_token(), 'purchases' => $list, 'catalog' => (object) $catalog, 'inv' => (object) $inv]);
} catch (DomainException $e) {
    reply(['ok' => false, 'error' => $e->getMessage()], $e->getCode());
} catch (Throwable $e) {
    error_log('PAILA purchases: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Could not complete the request. Nothing was changed.'], 500);
}
