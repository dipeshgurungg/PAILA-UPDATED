<?php
// GET: this customer's complaints, returns and returnable items. POST: message | return.
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/support.php';

function out(array $d, int $c = 200): never { http_response_code($c); echo json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function fail(string $error, int $c = 422): never { out(['ok' => false, 'error' => $error], $c); }
function iso(?string $v): string { return str_replace(' ', 'T', (string) $v); }
function ref_id(string $prefix, $n): string { return $prefix . '-' . str_pad((string) $n, 5, '0', STR_PAD_LEFT); }

const MINE_RETURNS = 'FROM return_requests r JOIN order_items i ON i.order_item_id=r.order_item_id JOIN orders o ON o.order_id=i.order_id WHERE o.user_id=?';

try {
    $db = getDB();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $b = json_body();
        $text = mb_substr(trim((string) ($b['text'] ?? '')), 0, 500);
        $action = $b['action'] ?? '';
        $id = (int) ($b['id'] ?? 0);

        if ($action === 'message' && ($b['kind'] ?? '') === 'c') {
            $photos = support_photos($b['photos'] ?? []);
            if ($text === '' && !$photos) fail('Write a message or add a photo.');
            $status = db_val('SELECT status FROM complaints WHERE complaint_id=? AND user_id=? AND is_deleted=0', [$id, $userId]);
            if (!$status) fail('Complaint not found.', 404);
            if (in_array($status, ['resolved', 'closed'], true)) fail('This complaint is closed.', 409);
            db_exec('INSERT INTO ticket_messages (complaint_id,user_id,body,attachments) VALUES (?,?,?,?)', [$id, $userId, $text ?: 'Attached photos', $photos ? json_encode($photos) : null]);
            db_exec('UPDATE complaints SET updated_at=NOW() WHERE complaint_id=?', [$id]);
            db_exec("INSERT INTO admin_notifications(notification_type,title,entity_type,entity_id) VALUES('support',?,'complaint',?)", ['Customer replied', $id]);
            out(['ok' => true]);
        }

        if ($action === 'message' && ($b['kind'] ?? '') === 'r') {
            $db->begin_transaction();
            $r = db_row('SELECT r.stage, r.photos, r.history ' . MINE_RETURNS . ' AND r.return_id=? FOR UPDATE', [$userId, $id]);
            if (!$r) { $db->rollback(); fail('Request not found.', 404); }
            if (in_array($r['stage'], ['Rejected', 'Return Completed'], true)) { $db->rollback(); fail('This request is closed.', 409); }
            $old = json_decode((string) $r['photos'], true) ?: [];
            $all = support_photos($b['photos'] ?? [], $old);
            if ($text === '' && count($all) === count($old)) { $db->rollback(); fail('Write a message or add a photo.'); }
            $hist = json_decode((string) $r['history'], true) ?: [];
            if (count($hist) >= 100) { $db->rollback(); fail('This request has reached its message limit.', 409); }
            $hist[] = ['at' => str_replace(' ', 'T', db_val('SELECT NOW()')), 'by' => 'Customer', 'ev' => 'Customer message', 'note' => $text, 'p' => array_slice(array_keys($all), count($old))];
            db_exec('UPDATE return_requests SET photos=?, history=? WHERE return_id=?', [json_encode($all), json_encode($hist), $id]);
            $db->commit();
            out(['ok' => true]);
        }

        if ($action === 'return') {
            $reason = (string) ($b['reason'] ?? '');
            $item = (int) ($b['item_id'] ?? 0);
            if (!in_array($reason, PAILA_RETURN_REASONS, true)) fail('Choose why you are returning it.');
            if (mb_strlen($text) < 10) fail('Write at least 10 characters.');
            $photos = support_photos($b['photos'] ?? []);
            $db->begin_transaction();
            $i = db_row("SELECT i.quantity FROM order_items i JOIN orders o ON o.order_id=i.order_id WHERE i.order_item_id=? AND o.user_id=? AND o.order_status='delivered' FOR UPDATE", [$item, $userId]);
            if (!$i) { $db->rollback(); fail('Only items from your delivered orders can be returned.'); }
            if (db_val("SELECT 1 FROM return_requests WHERE order_item_id=? AND stage<>'Rejected'", [$item])) { $db->rollback(); fail('A return was already requested for this item.', 409); }
            db_exec('INSERT INTO return_requests (order_item_id,quantity,reason,details,photos) VALUES (?,?,?,?,?)', [$item, $i['quantity'], $reason, $text, json_encode($photos)]);
            $new = db_insert_id();
            $db->commit();
            out(['ok' => true, 'id' => $new]);
        }
        fail('Unknown request.');
    }

    $msgs = [];
    foreach (db_all('SELECT m.complaint_id, m.body, m.attachments, m.created_at, u.role FROM ticket_messages m JOIN complaints c ON c.complaint_id=m.complaint_id JOIN users u ON u.user_id=m.user_id
        WHERE c.user_id=? AND m.is_note=0 ORDER BY m.message_id', [$userId]) as $m)
        $msgs[$m['complaint_id']][] = ['me' => $m['role'] !== 'admin', 'text' => $m['body'], 'at' => iso($m['created_at']), 'photos' => array_column(json_decode((string) $m['attachments'], true) ?: [], 'u')];

    $label = ['open' => 'Open', 'progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];
    $c = array_map(fn($x) => ['dbid' => (int) $x['complaint_id'], 'id' => ref_id('CMP', $x['complaint_id']), 'title' => $x['issue'], 'status' => $label[$x['status']],
        'messages' => [['me' => true, 'text' => $x['details'] ?: $x['issue'], 'at' => iso($x['created_at']), 'photos' => []], ...($msgs[$x['complaint_id']] ?? [])]],
        db_all('SELECT * FROM complaints WHERE user_id=? AND is_deleted=0 ORDER BY created_at DESC', [$userId]));

    $items = [];
    foreach (db_all('SELECT oi.order_item_id, oi.order_id, oi.product_name, oi.unit_price, ov.product_id,
        COALESCE(
          (SELECT pi.image_url FROM product_images pi WHERE pi.variant_id=oi.variant_id ORDER BY pi.is_primary DESC, pi.display_order LIMIT 1),
          (SELECT pi.image_url FROM product_variants pv JOIN product_images pi ON pi.variant_id=pv.variant_id WHERE pv.product_id=ov.product_id ORDER BY pi.is_primary DESC, pi.display_order LIMIT 1)
        ) AS image_url
        FROM order_items oi JOIN orders o ON o.order_id=oi.order_id JOIN product_variants ov ON ov.variant_id=oi.variant_id
        WHERE o.user_id=? ORDER BY oi.order_id DESC, oi.order_item_id', [$userId]) as $i) {
        $img = trim((string) $i['image_url']);
        if ($img !== '' && !preg_match('#^(?:https?://|data:|/)#i', $img)) $img = '../' . ltrim($img, './');
        $items[] = ['id' => (int) $i['order_item_id'], 'order' => (int) $i['order_id'], 'pid' => (int) $i['product_id'], 'name' => $i['product_name'],
            'price' => 'Rs. ' . number_format((float) $i['unit_price'], 2), 'image' => $img ?: '../assets/images/misc/card1.png'];
    }

    // Returns are loaded separately so complaints still work before the migration is run.
    $r = []; $returnable = []; $returnsError = null;
    try {
        foreach (db_all('SELECT r.*, i.order_id, i.product_name ' . MINE_RETURNS . ' ORDER BY r.return_id DESC', [$userId]) as $x) {
            $photos = array_column(json_decode((string) $x['photos'], true) ?: [], 'u');
            $later = []; $used = [];
            foreach (json_decode((string) $x['history'], true) ?: [] as $h) {
                $me = $h['by'] === 'Customer';
                $p = $h['p'] ?? [];
                $used = array_merge($used, $p);
                $later[] = ['me' => $me, 'text' => $me ? $h['note'] : $h['ev'] . ($h['note'] ? ': ' . $h['note'] : ''), 'at' => $h['at'], 'photos' => array_values(array_intersect_key($photos, array_flip($p)))];
            }
            $r[] = ['dbid' => (int) $x['return_id'], 'id' => ref_id('RET', $x['return_id']), 'status' => PAILA_RETURN_STAGES[$x['stage']][1] ?? 'Pending',
                'title' => 'Order PAI-' . $x['order_id'] . ' · ' . $x['product_name'] . ' · ' . $x['reason'],
                'messages' => [['me' => true, 'text' => $x['details'], 'at' => iso($x['created_at']), 'photos' => array_values(array_diff_key($photos, array_flip($used)))], ...$later]];
        }
        foreach (db_all("SELECT i.order_item_id FROM order_items i JOIN orders o ON o.order_id=i.order_id WHERE o.user_id=? AND o.order_status='delivered'
            AND NOT EXISTS (SELECT 1 FROM return_requests r WHERE r.order_item_id=i.order_item_id AND r.stage<>'Rejected')", [$userId]) as $i)
            $returnable[] = (int) $i['order_item_id'];
    } catch (Throwable $e) {
        db_log('api-support.php returns', $e);
        $returnsError = 'Returns are unavailable right now.';
    }
    out(['ok' => true, 'c' => $c, 'r' => $r, 'items' => $items, 'returnable' => $returnable, 'returnsError' => $returnsError]);
} catch (InvalidArgumentException $e) {
    fail($e->getMessage());
} catch (Throwable $e) {
    db_log('api-support.php', $e);
    fail('Something went wrong. Please try again.', 500);
}
