<?php
require_once __DIR__ . '/api-guard.php';
$b = json_body();

$issue   = trim($b['issue']   ?? '');
$details = trim($b['details'] ?? '');
$orderId = !empty($b['order_id']) ? (int) $b['order_id'] : null;

if ($issue === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Please describe the issue.']);
    exit;
}

if ($orderId !== null && !db_row('SELECT order_id FROM orders WHERE order_id = ? AND user_id = ?', [$orderId, $userId])) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Order not found.']);
    exit;
}

db_exec(
    'INSERT INTO complaints (user_id, order_id, issue, details, status)
     VALUES (?, ?, ?, ?, "open")',
    [$userId, $orderId, $issue, $details]
);

echo json_encode(['ok' => true, 'complaint_id' => db_insert_id()]);
