<?php
require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/../config/order.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode(admin_safe($d), JSON_INVALID_UTF8_SUBSTITUTE); exit; }
const STATUS = ['open' => 'Open', 'progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);
$uid = (int) $u['user_id'];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        admin_require_csrf();
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int) ($b['id'] ?? 0);
        $status = array_search($b['status'] ?? 'Open', STATUS, true);
        $pri = in_array($b['priority'] ?? '', ['High', 'Medium', 'Low'], true) ? $b['priority'] : null;
        if ($status === false) reply(['ok' => false, 'error' => 'Unknown status.'], 422);
        if ($id && !db_val('SELECT 1 FROM complaints WHERE complaint_id=? AND is_deleted=0', [$id])) reply(['ok' => false, 'error' => 'Ticket not found.'], 404);
        $db = getDB();
        $db->begin_transaction();
        try {
            if (!empty($b['delete']) && $id) db_exec('UPDATE complaints SET is_deleted=1 WHERE complaint_id=?', [$id]);
            else {
                $cat = mb_substr((string) ($b['cat'] ?? ''), 0, 20);
                if ($id) db_exec('UPDATE complaints SET status=?, priority=?, category=? WHERE complaint_id=?', [$status, $pri, $cat, $id]);
                else {
                    $who = db_row("SELECT user_id, role FROM users WHERE email=? AND role IN ('customer','rider')", [(string) ($b['email'] ?? '')]);
                    $cust = $who['user_id'] ?? 0;
                    $subject = mb_substr(trim((string) ($b['subject'] ?? '')), 0, 255);
                    if (!$cust || $subject === '') { $db->rollback(); reply(['ok' => false, 'error' => 'Enter a subject and the email of a registered customer or rider.'], 422); }
                    $ref = trim((string) ($b['order'] ?? ''));
                    $oid = null;
                    if ($ref !== '') {
                        $own = $who['role'] === 'rider' ? 'rider_id=(SELECT rider_id FROM riders WHERE user_id=?)' : 'user_id=?';
                        $oid = db_val("SELECT order_id FROM orders WHERE order_id=? AND $own", [(int) preg_replace('/\D/', '', $ref), (int) $cust]);
                        if (!$oid) { $db->rollback(); reply(['ok' => false, 'error' => 'That order does not belong to this requester.'], 422); }
                    }
                    db_exec('INSERT INTO complaints (user_id,order_id,issue,status,priority,category) VALUES (?,?,?,?,?,?)', [(int) $cust, $oid, $subject, $status, $pri, $cat]);
                    $id = db_insert_id();
                    $first = ((array) ($b['messages'] ?? []))[0] ?? [];
                    if (($first['from'] ?? '') === 'c') { db_exec('UPDATE complaints SET details=? WHERE complaint_id=?', [mb_substr(trim((string) ($first['text'] ?? '')), 0, 5000), $id]); $owner = (int) $cust; }
                }
                foreach (array_slice((array) ($b['messages'] ?? []), 0, 20) as $i => $m) {
                    $by = $uid;
                    if ($i === 0 && isset($owner)) { if (empty($m['att'])) continue; $by = $owner; $m['text'] = 'Attached photos'; }
                    $text = mb_substr(trim((string) ($m['text'] ?? '')), 0, 5000);
                    $att = [];
                    foreach ((array) ($m['att'] ?? []) as $a) {
                        $src = (string) ($a['u'] ?? '');
                        if (!preg_match('#^data:image/(jpeg|png|webp|gif);base64,[A-Za-z0-9+/]+={0,2}$#D', $src)) { $db->rollback(); reply(['ok' => false, 'error' => 'Only image attachments can be saved. Nothing was sent.'], 422); }
                        $att[] = ['n' => mb_substr((string) ($a['n'] ?? 'image'), 0, 150), 'u' => $src];
                    }
                    $json = $att ? json_encode($att) : null;
                    // stays under XAMPP's default 1 MB max_allowed_packet
                    if (strlen((string) $json) > 900000) { $db->rollback(); reply(['ok' => false, 'error' => 'Attachments are too large. Send fewer images. Nothing was sent.'], 422); }
                    if ($text !== '') db_exec('INSERT INTO ticket_messages (complaint_id,user_id,body,is_note,attachments) VALUES (?,?,?,?,?)', [$id, $by, $text, ($m['from'] ?? '') === 'n' ? 1 : 0, $json]);
                    if ($text !== '' && $by === $uid && ($m['from'] ?? '') !== 'n') db_exec('UPDATE complaints SET updated_at=NOW() WHERE complaint_id=?', [$id]);
                }
            }
            admin_log($uid, !empty($b['delete']) ? 'ticket removed' : 'ticket updated', 'complaint', $id);
            $db->commit();
        } catch (Throwable $e) { $db->rollback(); throw $e; }
        reply(['ok' => true]);
    }
    $msgs = [];
    foreach (db_all('SELECT m.*, u.role FROM ticket_messages m JOIN users u ON u.user_id=m.user_id ORDER BY m.message_id') as $m)
        $msgs[$m['complaint_id']][] = ['from' => $m['is_note'] ? 'n' : ($m['role'] === 'admin' ? 'a' : 'c'), 'text' => $m['body'], 't' => str_replace(' ', 'T', $m['created_at']), 'saved' => true] + ($m['attachments'] ? ['att' => json_decode($m['attachments'], true)] : []);
    $list = array_map(function ($r) use ($msgs) {
        $made = str_replace(' ', 'T', $r['created_at']);
        $first = ['from' => 'c', 'text' => $r['details'] ?: $r['issue'], 't' => $made, 'saved' => true];
        return ['dbid' => (int) $r['complaint_id'], 'id' => 'TKT-' . $r['complaint_id'], 'name' => $r['full_name'], 'type' => $r['role'] === 'rider' ? 'Rider' : 'Customer', 'email' => $r['email'], 'phone' => (string) $r['phone'],
            'subject' => $r['issue'], 'order' => $r['order_id'] ? paila_order_no((int) $r['order_id']) : '', 'orderStatus' => (string) $r['order_status'], 'status' => STATUS[$r['status']], 'created' => $made,
            'updated' => str_replace(' ', 'T', $r['updated_at']), 'messages' => [$first, ...($msgs[$r['complaint_id']] ?? [])]]
            + ($r['priority'] ? ['priority' => $r['priority']] : []) + ($r['category'] ? ['cat' => $r['category']] : []);
    }, db_all('SELECT c.*, u.full_name, u.email, u.phone, u.role, o.order_status FROM complaints c JOIN users u ON u.user_id=c.user_id LEFT JOIN orders o ON o.order_id=c.order_id WHERE c.is_deleted=0 ORDER BY c.created_at DESC'));
    // New Ticket suggestions. shortcut: newest 500 orders and all people, make it a search endpoint if that grows
    $people = db_all("SELECT full_name AS name, email, COALESCE(phone,'') AS phone FROM users WHERE role IN ('customer','rider') AND status='active' ORDER BY full_name");
    $orders = array_map(fn($o) => ['id' => paila_order_no((int) $o['order_id']), 'customer' => $o['full_name'], 'email' => $o['email'], 'phone' => (string) $o['phone'], 'status' => $o['order_status']],
        db_all('SELECT o.order_id, o.order_status, u.full_name, u.email, u.phone FROM orders o JOIN users u ON u.user_id=o.user_id ORDER BY o.order_id DESC LIMIT 500'));
    reply(['ok' => true, 'csrf' => admin_csrf_token(), 'tickets' => $list, 'people' => $people, 'orders' => $orders]);
} catch (Throwable $e) {
    error_log('PAILA support: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Could not complete the request. Nothing was changed.'], 500);
}
