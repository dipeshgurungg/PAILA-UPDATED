<?php
require_once __DIR__ . '/api-guard.php';
$b = json_body();
$id = (int) ($b['address_id'] ?? 0);

db_exec('DELETE FROM addresses WHERE address_id = ? AND user_id = ?', [$id, $userId]);

echo json_encode(['ok' => true]);
