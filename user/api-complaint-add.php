<?php
require_once __DIR__ . '/api-guard.php';
require_once __DIR__ . '/../config/support.php';
$b = json_body();

$issue   = mb_substr(trim((string) ($b['issue'] ?? '')), 0, 255);
$details = mb_substr(trim((string) ($b['details'] ?? '')), 0, 5000);
$orderId = !empty($b['order_id']) ? (int) $b['order_id'] : null;

function fail(int $code, string $error): never {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
}

if ($issue === '') fail(422, 'Please describe the issue.');
if ($orderId !== null && !db_row('SELECT order_id FROM orders WHERE order_id = ? AND user_id = ?', [$orderId, $userId])) fail(404, 'Order not found.');

try {
    $photos = support_photos($b['photos'] ?? []);
    $db = getDB();
    $db->begin_transaction();
    try {
        db_exec('INSERT INTO complaints (user_id, order_id, issue, details, status) VALUES (?, ?, ?, ?, "open")', [$userId, $orderId, $issue, $details]);
        $id = db_insert_id();
        if ($photos) db_exec('INSERT INTO ticket_messages (complaint_id, user_id, body, attachments) VALUES (?, ?, "Attached photos", ?)', [$id, $userId, json_encode($photos)]);
        db_exec("INSERT INTO admin_notifications(notification_type,title,entity_type,entity_id) VALUES('support',?,'complaint',?)", ['New customer ticket', $id]);
        $db->commit();
    } catch (Throwable $e) { $db->rollback(); throw $e; }
} catch (InvalidArgumentException $e) {
    fail(422, $e->getMessage());
} catch (Throwable $e) {
    db_log('api-complaint-add.php', $e);
    fail(500, 'Could not submit your complaint. Please try again.');
}

echo json_encode(['ok' => true, 'complaint_id' => $id]);
