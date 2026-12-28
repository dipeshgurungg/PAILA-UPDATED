<?php
require_once __DIR__ . '/api-guard.php';
$b = json_body();
$id = (int) ($b['address_id'] ?? 0);

getDB()->begin_transaction();
try {
    db_exec('UPDATE addresses SET is_default = 0 WHERE user_id = ?', [$userId]);
    db_exec('UPDATE addresses SET is_default = 1 WHERE address_id = ? AND user_id = ?', [$id, $userId]);
    getDB()->commit();
} catch (Throwable $e) {
    getDB()->rollback();
    db_log('address-default', $e);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not update the default address.']);
    exit;
}

echo json_encode(['ok' => true]);
