<?php
// Rider dashboard backend: rider_state() builds everything the page shows; POST actions save to MySQL.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/order.php';
require_once __DIR__ . '/../config/esewa.php';
require_once __DIR__ . '/../config/support.php';
require_once __DIR__ . '/../config/account_rules.php';
require_once __DIR__ . '/../config/rider_ratings.php';

function kv_get(string $k): array { return json_decode((string) db_val('SELECT setting_value FROM app_settings WHERE setting_key=?', [$k]), true) ?: []; }
function kv_set(string $k, array $v): void { db_exec('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$k, json_encode($v)]); }
function name_text(array $a): array { return array_map(fn($v) => str_replace(['<','>','"'], '', (string)$v), $a); } // keeps apostrophes: these values are saved back
function rider_docs(int $uid): array { try { return json_decode((string)db_val('SELECT docs FROM rider_documents WHERE user_id=?', [$uid]), true) ?: []; } catch (mysqli_sql_exception) { return []; } }
/** The signed-in rider's current password, limited to five wrong tries. */
function rider_check_password(int $uid, string $given, string $wrong): void
{
    $lock = "rider:$uid";
    if (password_locked($lock)) throw new RuntimeException(PAILA_LOCKED);
    if (!password_verify($given, (string)db_val('SELECT password_hash FROM users WHERE user_id=?', [$uid]))) {
        if ($given !== '') { password_failed($lock); getDB()->commit(); } // keep the count
        throw new RuntimeException($wrong);
    }
    password_passed($lock);
}
function safe_text(mixed $v): mixed { return is_array($v) ? array_map('safe_text', $v) : (is_string($v) ? strtr($v, ['<'=>'‹','>'=>'›','"'=>'”',"'"=>'’','\\'=>'/']) : $v); }
function t_iso(?string $v): ?string { return $v ? str_replace(' ', 'T', $v) : null; }

function rider_state(array $r): array {
    $uid = (int) $r['user_id']; $prefs = kv_get("rider_prefs_$uid"); $extra = kv_get("rider_profile_$uid");
    // Cash orders already delivered were collected: mark them paid.
    db_exec("UPDATE payments p JOIN orders o ON o.order_id=p.order_id SET p.payment_status='paid', p.paid_at=o.delivered_at WHERE o.rider_id=? AND o.order_status='delivered' AND p.payment_method='cod' AND p.payment_status='pending'", [$r['rider_id']]);
    paila_ensure_rider_ratings();
    $gone = $prefs['gone'] ?? []; // orders this rider rejected or cancelled
    $also = $gone ? ' OR o.order_id IN (' . implode(',', array_map('intval', array_keys($gone))) . ')' : '';
    $rows = db_all('SELECT o.*, p.payment_status, a.recipient_name, a.recipient_phone, a.street_address, a.tole, a.city, a.landmark, a.delivery_note, a.latitude, a.longitude, a.landmark_photo, sa.city_name, u.full_name cust, u.phone cust_phone
        FROM orders o JOIN users u ON u.user_id=o.user_id LEFT JOIN payments p ON p.order_id=o.order_id LEFT JOIN order_address_snapshots a ON a.order_id=o.order_id LEFT JOIN service_areas sa ON sa.service_area_id=o.service_area_id
        WHERE o.rider_id=?' . $also . ' ORDER BY o.placed_at DESC', [$r['rider_id']]);
    $items = [];
    foreach (db_all('SELECT i.*, (SELECT image_url FROM product_images g WHERE g.variant_id=i.variant_id ORDER BY g.is_primary DESC, g.display_order LIMIT 1) img FROM order_items i JOIN orders o ON o.order_id=i.order_id WHERE (o.rider_id=?' . $also . ')', [$r['rider_id']]) as $i)
        $items[$i['order_id']][] = ['n'=>$i['product_name'], 'qty'=>(int)$i['quantity'], 'col'=>(string)$i['color_name'], 'price'=>(float)$i['unit_price'], 'img'=>$i['img'] ? (preg_match('#^(https?:|data:|/)#', $i['img']) ? $i['img'] : '../'.$i['img']) : ''];
    $orders = [];
    foreach ($rows as $o) {
        if ((int)$o['rider_id'] !== (int)$r['rider_id']) { // no longer theirs: show as cancelled, without customer details
            $g = $gone[$o['order_id']];
            $o = array_merge($o, ['order_status'=>'cancelled', 'out_for_delivery_at'=>null, 'delivered_at'=>null, 'cancelled_at'=>$g['at'], 'cancellation_reason'=>$g['why'],
                'recipient_phone'=>'', 'cust_phone'=>'', 'street_address'=>null, 'tole'=>null, 'landmark'=>null, 'latitude'=>null, 'longitude'=>null, 'landmark_photo'=>null, 'delivery_note'=>null]);
        }
        $orders[] = safe_text(['id'=>paila_order_no((int)$o['order_id']), 'db'=>$o['order_status'], 'items'=>$items[$o['order_id']] ?? [],
        'c'=>$o['recipient_name'] ?: $o['cust'], 'ph'=>(string)($o['recipient_phone'] ?: $o['cust_phone']),
        'ad'=>implode(', ', array_filter([$o['street_address'], $o['tole'], $o['landmark'], $o['city']])),
        'pay'=>$o['payment_method']==='esewa' ? 'eSewa' : 'COD', 'pr'=>(float)$o['total_amount'],
        'note'=>$o['delivery_note'] ?: '—', 'sa'=>(string)$o['city_name'], 'why'=>(string)$o['cancellation_reason'],
        'cl'=>$o['latitude'] !== null && $o['longitude'] !== null ? [(float)$o['latitude'], (float)$o['longitude']] : null,
        'photo'=>$o['landmark_photo'] ? 'api-bootstrap.php?photo='.$o['order_id'] : '',
        'placed'=>t_iso($o['placed_at']), 'assigned'=>t_iso($o['assigned_at']), 'accepted'=>t_iso($o['accepted_at']), 'picked'=>t_iso($o['out_for_delivery_at']), 'delivered'=>t_iso($o['delivered_at']), 'cancelled'=>t_iso($o['cancelled_at']),
        'returned'=>$prefs['returned'][$o['order_id']] ?? null]);
    }
    $docs = rider_docs($uid);
    $rating = db_val('SELECT ROUND(AVG(rating),1) FROM rider_ratings WHERE rider_id=?', [$r['rider_id']]);
    return ['orders'=>$orders, 'time'=>(object)(kv_get("rider_time_$uid")['days'] ?? []),
        'P'=>name_text(['rating'=>$rating, 'city'=>$r['city_name'], 'name'=>$r['full_name'], 'phone'=>(string)$r['phone'], 'email'=>$r['email'], 'dob'=>$extra['dob'] ?? '', 'addr'=>$extra['addr'] ?? (string)$r['city_name']]),
        'V'=>name_text(['type'=>(string)$r['vehicle_type'], 'no'=>(string)$r['vehicle_number'], 'lic'=>($docs['dl']['no'] ?? '') ?: ($extra['lic'] ?? ''), 'model'=>$extra['model'] ?? '', 'ins'=>($docs['ins']['exp'] ?? '') ?: ($extra['ins'] ?? '')]),
        'online'=>$prefs['online'] ?? true, 'notif'=>$prefs['notif'] ?? true, 'dark'=>$prefs['dark'] ?? false, 'seen'=>$prefs['seen'] ?? '', 'cleared'=>$prefs['cleared'] ?? ''];
}

function rider_tickets(int $uid): array {
    $read = kv_get("rider_prefs_$uid")['read'] ?? [];
    $out = [];
    foreach (db_all('SELECT * FROM complaints WHERE user_id=? AND is_deleted=0 ORDER BY updated_at DESC', [$uid]) as $c) {
        $msgs = [['from'=>'rider', 'text'=>$c['details'] ?: $c['issue'], 'files'=>[], 'at'=>t_iso($c['created_at']), 'read'=>true]];
        $last = t_iso($c['updated_at']);
        foreach (db_all('SELECT m.*, u.role FROM ticket_messages m JOIN users u ON u.user_id=m.user_id WHERE m.complaint_id=? AND m.is_note=0 ORDER BY m.message_id', [$c['complaint_id']]) as $m) {
            $mine = (int)$m['user_id'] === $uid;
            $msgs[] = ['from'=>$mine ? 'rider' : 'support', 'text'=>$m['body'], 'at'=>t_iso($m['created_at']), 'read'=>$mine || $m['message_id'] <= ($read[$c['complaint_id']] ?? 0),
                'files'=>array_map(fn($a) => ['name'=>$a['n'], 'url'=>$a['u']], json_decode((string)$m['attachments'], true) ?: [])];
            $last = max($last, t_iso($m['created_at']));
        }
        $out[] = ['id'=>'SUP-'.$c['complaint_id'], 'cat'=>$c['category'] ?: 'General', 'title'=>$c['issue'], 'created'=>t_iso($c['created_at']), 'updated'=>$last, 'messages'=>$msgs,
            'status'=>['open'=>'Open', 'progress'=>'In Progress', 'resolved'=>'Resolved', 'closed'=>'Resolved'][$c['status']]];
    }
    return $out;
}

function rider_order(array $r, int $id, array $from): array {
    $o = db_row('SELECT * FROM orders WHERE order_id=? AND rider_id=? FOR UPDATE', [$id, $r['rider_id']]);
    if (!$o || !in_array($o['order_status'], $from, true)) throw new RuntimeException('This order changed. Refresh and try again.');
    return $o;
}
function rider_alert(string $title, string $type, int $id): void { db_exec('INSERT INTO admin_notifications(notification_type,title,entity_type,entity_id) VALUES(?,?,?,?)', ['rider_update', mb_substr($title, 0, 180), $type, $id]); }
function rider_free(int $rid): void { db_exec("UPDATE riders SET rider_status=IF((SELECT COUNT(*) FROM orders WHERE rider_id=? AND order_status IN ('assigned','accepted','out_for_delivery'))=0,'available','busy') WHERE rider_id=?", [$rid, $rid]); }

function rider_message(int $ticket, int $uid, string $text, array $files): void {
    $f = support_photos($files);
    db_exec('INSERT INTO ticket_messages (complaint_id,user_id,body,attachments) VALUES (?,?,?,?)', [$ticket, $uid, $text ?: 'Attached photos', $f ? json_encode($f) : null]);
    db_exec('UPDATE complaints SET updated_at=NOW() WHERE complaint_id=?', [$ticket]);
}

function rider_action(array $r, array $b): void {
    $uid = (int)$r['user_id']; $rid = (int)$r['rider_id']; $a = $b['action'] ?? '';
    $id = (int) preg_replace('/\D/', '', (string)($b['id'] ?? ''));
    $text = mb_substr(trim((string)($b['text'] ?? '')), 0, 500);
    $prefs = kv_get("rider_prefs_$uid");
    $ready = paila_can_confirm() ? 'confirmed' : 'placed';
    if ($a === 'accept') {
        if (!($prefs['online'] ?? true)) throw new RuntimeException('Go online to accept deliveries.');
        rider_order($r, $id, ['assigned']);
        db_exec("UPDATE orders SET order_status='accepted', accepted_at=NOW() WHERE order_id=?", [$id]);
    } elseif ($a === 'reject' || $a === 'cancel') {
        rider_order($r, $id, [$a === 'reject' ? 'assigned' : 'accepted']);
        db_exec('UPDATE orders SET order_status=?, rider_id=NULL, assigned_at=NULL, accepted_at=NULL WHERE order_id=?', [$ready, $id]);
        $prefs['gone'][$id] = ['at'=>date('Y-m-d H:i:s'), 'why'=>$a === 'reject' ? 'You rejected this request' : "You cancelled: $text"];
        $prefs['gone'] = array_slice($prefs['gone'], -50, null, true); kv_set("rider_prefs_$uid", $prefs);
        rider_alert("Rider {$r['full_name']} gave back order #$id. $text", 'order', $id); rider_free($rid);
    } elseif ($a === 'pickup') {
        rider_order($r, $id, ['accepted']);
        db_exec("UPDATE orders SET order_status='out_for_delivery', out_for_delivery_at=NOW() WHERE order_id=?", [$id]);
        if (str_ends_with((string)db_val('SELECT u.email FROM users u JOIN orders o ON o.user_id=u.user_id WHERE o.order_id=?', [$id]), '@walkin.paila.invalid'))
            rider_alert("Walk-in order #$id: phone the customer with delivery code " . paila_delivery_code($id), 'order', $id);
    } elseif ($a === 'deliver') {
        rider_order($r, $id, ['out_for_delivery']);
        $try = kv_get("delivery_tries_$id"); if (time() - ($try['at'] ?? 0) > 900) $try = ['n'=>0];
        if ($try['n'] >= 5) throw new RuntimeException('Too many wrong codes. Wait 15 minutes.');
        if (!hash_equals(paila_delivery_code($id), (string)($b['code'] ?? ''))) {
            kv_set("delivery_tries_$id", ['n'=>$try['n'] + 1, 'at'=>time()]); getDB()->commit(); // keep the count
            throw new RuntimeException('Wrong code. Ask the customer for the 4-digit code on their order page.');
        }
        db_exec("UPDATE orders SET order_status='delivered', delivered_at=NOW() WHERE order_id=?", [$id]); rider_free($rid);
        db_exec("UPDATE payments SET payment_status='paid', paid_at=NOW() WHERE order_id=? AND payment_method='cod' AND payment_status='pending'", [$id]); // rider collected the cash
    } elseif ($a === 'fail') { // same effects as the admin's "cancelled": reason, stock back, refund flag
        rider_order($r, $id, ['out_for_delivery']);
        db_exec("UPDATE orders SET order_status='cancelled', cancelled_at=NOW(), cancellation_reason=? WHERE order_id=?", [mb_substr($text, 0, 255), $id]);
        paila_flag_refund($id);
        rider_alert("Delivery failed for order #$id. $text", 'order', $id); rider_free($rid);
    } elseif ($a === 'returned') {
        $o = rider_order($r, $id, ['cancelled']);
        if (!$o['out_for_delivery_at'] || isset($prefs['returned'][$id])) throw new RuntimeException('This return is already recorded or not needed.');
        if (!$o['stock_restored']) {
            foreach (db_all('SELECT variant_id,quantity FROM order_items WHERE order_id=?', [$id]) as $i) {
                $old = (int)db_val('SELECT stock_quantity FROM variant_location_stock WHERE variant_id=? AND service_area_id=? FOR UPDATE', [$i['variant_id'], $o['service_area_id']]);
                db_exec('UPDATE variant_location_stock SET stock_quantity=? WHERE variant_id=? AND service_area_id=?', [$old + $i['quantity'], $i['variant_id'], $o['service_area_id']]);
                db_exec("INSERT INTO stock_movements(variant_id,service_area_id,quantity_change,previous_quantity,new_quantity,reason,order_id) VALUES(?,?,?,?,?,'order_cancelled',?)", [$i['variant_id'], $o['service_area_id'], $i['quantity'], $old, $old + $i['quantity'], $id]);
            }
            db_exec('UPDATE orders SET stock_restored=1 WHERE order_id=?', [$id]);
        }
        $prefs['returned'][$id] = date('Y-m-d\TH:i:s'); kv_set("rider_prefs_$uid", $prefs);
        rider_alert("Package for order #$id returned to store", 'order', $id);
    } elseif ($a === 'location') {
        db_exec('UPDATE riders SET current_latitude=?, current_longitude=? WHERE rider_id=?', [(float)($b['lat'] ?? 0), (float)($b['lng'] ?? 0), $rid]);
    } elseif ($a === 'prefs') {
        foreach (['online','notif','dark'] as $k) if (isset($b[$k])) $prefs[$k] = (bool)$b[$k];
        foreach (['seen','cleared'] as $k) if (isset($b[$k])) $prefs[$k] = substr((string)$b[$k], 0, 19);
        kv_set("rider_prefs_$uid", $prefs);
    } elseif ($a === 'profile') {
        $v = array_map(fn($x) => mb_substr(trim((string)$x), 0, 150), (array)($b['data'] ?? []));
        if (isset($v['name'])) {
            if ($bad = name_problem($v['name'])) throw new RuntimeException($bad);
            if (mb_strlen($v['name']) < 2 || !preg_match('/^9[78]\d{8}$/D', $v['phone'] ?? '')) throw new RuntimeException('Enter your name and a 10-digit phone number.');
            $me = db_row('SELECT email, phone FROM users WHERE user_id=?', [$uid]);
            $emailChanged = strcasecmp((string)($v['email'] ?? ''), (string)$me['email']) !== 0;
            if ($emailChanged && ($bad = email_problem((string)($v['email'] ?? '')))) throw new RuntimeException($bad);
            if ($emailChanged || $v['phone'] !== (string)$me['phone']) rider_check_password($uid, (string)($b['current'] ?? ''), 'Enter your current password to change your email or phone.');
            if (db_val('SELECT 1 FROM users WHERE (email=? OR phone=?) AND user_id<>?', [$v['email'], $v['phone'], $uid])) throw new RuntimeException('That email or phone is already used.');
            db_exec('UPDATE users SET full_name=?, phone=?, email=? WHERE user_id=?', [$v['name'], $v['phone'], $v['email'], $uid]);
            db_exec('UPDATE riders SET phone=? WHERE rider_id=?', [$v['phone'], $rid]);
        } else {
            $docs = rider_docs($uid); $extra = kv_get("rider_profile_$uid"); $changed = [];
            // A changed vehicle, licence or insurance has to be verified by Admin again.
            if (($v['no'] ?? '') !== (string)$r['vehicle_number'] || ($v['type'] ?? '') !== (string)$r['vehicle_type']) $changed['reg'] = ['no', $v['no'] ?? ''];
            if (($v['lic'] ?? '') !== (($docs['dl']['no'] ?? '') ?: ($extra['lic'] ?? ''))) $changed['dl'] = ['no', $v['lic'] ?? ''];
            if (($v['ins'] ?? '') !== (($docs['ins']['exp'] ?? '') ?: ($extra['ins'] ?? ''))) $changed['ins'] = ['exp', $v['ins'] ?? ''];
            foreach ($changed as $k => [$field, $value]) if (isset($docs[$k])) { $docs[$k][$field] = $value; $docs[$k]['st'] = 'pending'; }
            if ($changed && $docs) { db_exec('UPDATE rider_documents SET docs=? WHERE user_id=?', [json_encode($docs), $uid]); }
            db_exec('UPDATE riders SET vehicle_type=?, vehicle_number=? WHERE rider_id=?', [mb_substr($v['type'] ?? '', 0, 50), mb_substr($v['no'] ?? '', 0, 50), $rid]);
        }
        kv_set("rider_profile_$uid", array_intersect_key($v, array_flip(['dob','addr','lic','model','ins'])) + kv_get("rider_profile_$uid"));
    } elseif ($a === 'password') {
        $new = (string)($b['new'] ?? '');
        rider_check_password($uid, (string)($b['current'] ?? ''), 'Current password is incorrect.');
        if ($bad = password_problem($new)) throw new RuntimeException($bad);
        db_exec('UPDATE users SET password_hash=?, remember_token=NULL, remember_token_expires=NULL WHERE user_id=?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
        $_SESSION['pw'] = sha1((string)db_val('SELECT password_hash FROM users WHERE user_id=?', [$uid])); // keep this device signed in
    } elseif ($a === 'logout') {
        $prefs['online'] = false; kv_set("rider_prefs_$uid", $prefs);
        destroy_session();
    } elseif ($a === 'ticket') {
        if ($text === '') throw new RuntimeException('Write a message.');
        $cat = mb_substr((string)($b['cat'] ?? 'Delivery Issue'), 0, 80);
        $order = $id && db_val('SELECT 1 FROM orders WHERE order_id=? AND rider_id=?', [$id, $rid]) ? $id : null;
        db_exec("INSERT INTO complaints (user_id,order_id,issue,details,status,priority,category) VALUES (?,?,?,?,'open','Medium',?)", [$uid, $order, mb_substr($cat === 'Other Issue' ? $text : $cat, 0, 50), $text, mb_substr($cat, 0, 20)]);
        $new = db_insert_id();
        if (!empty($b['files'])) rider_message($new, $uid, '', $b['files']);
        rider_alert("Rider support: $cat", 'complaint', $new);
    } elseif ($a === 'reply' || $a === 'read') {
        if (!db_val('SELECT 1 FROM complaints WHERE complaint_id=? AND user_id=? AND is_deleted=0', [$id, $uid])) throw new RuntimeException('Request not found.');
        if ($a === 'reply') { rider_message($id, $uid, $text, (array)($b['files'] ?? [])); rider_alert('Rider replied', 'complaint', $id); }
        else { $prefs['read'][$id] = (int)db_val('SELECT MAX(message_id) FROM ticket_messages WHERE complaint_id=?', [$id]); kv_set("rider_prefs_$uid", $prefs); }
    } else throw new RuntimeException('Unknown action.');
}

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) return;
header('Cache-Control: no-store');
$rider = current_rider();
if (!$rider) { http_response_code(401); exit(json_encode(['ok'=>false, 'error'=>'Please sign in as a rider.'])); }
if (isset($_GET['photo'])) {
    $f = db_val('SELECT a.landmark_photo FROM order_address_snapshots a JOIN orders o ON o.order_id=a.order_id WHERE o.order_id=? AND o.rider_id=?', [(int)$_GET['photo'], $rider['rider_id']]);
    $path = $f ? PAILA_PHOTO_DIR . '/' . basename($f) : '';
    if (!$path || !is_file($path)) { http_response_code(404); exit; }
    header('Content-Type: ' . mime_content_type($path)); readfile($path); exit;
}
header('Content-Type: application/json; charset=utf-8');
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // JSON only: another website cannot send this without a browser preflight.
        if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) throw new RuntimeException('Invalid request.');
        if (!paila_csrf_ok()) throw new RuntimeException('Your session expired. Reload the page and try again.');
        getDB()->begin_transaction();
        rider_action($rider, json_decode(file_get_contents('php://input'), true) ?: []);
        getDB()->commit();
        if (!current_rider()) exit(json_encode(['ok'=>true]));
        $rider = current_rider();
    }
    // Online time: add the gap between the page's regular refreshes while the rider is online.
    $uid = (int)$rider['user_id']; $t = kv_get("rider_time_$uid"); $gap = time() - ($t['seen'] ?? 0);
    if ((kv_get("rider_prefs_$uid")['online'] ?? true) && $gap > 0 && $gap <= 120) $t['days'][date('Y-m-d')] = ($t['days'][date('Y-m-d')] ?? 0) + $gap;
    $t['seen'] = time(); if (isset($t['days'])) $t['days'] = array_slice($t['days'], -40, null, true); kv_set("rider_time_$uid", $t);
    echo json_encode(['ok'=>true, 'state'=>rider_state($rider), 'tickets'=>safe_text(rider_tickets((int)$rider['user_id']))], JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    try { getDB()->rollback(); } catch (Throwable) {}
    $known = ($e instanceof RuntimeException && !$e instanceof mysqli_sql_exception) || $e instanceof InvalidArgumentException;
    if (!$known) error_log('PAILA rider: ' . $e->getMessage());
    http_response_code($known ? 409 : 500);
    echo json_encode(['ok'=>false, 'error'=>$known ? $e->getMessage() : 'Could not save. Please try again.']);
}
