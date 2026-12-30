<?php
/** Remembers which cart lines the customer unticked. Unticked lines are not ordered. */
require_once __DIR__ . '/api-guard.php';

$ids = json_body()['unticked'] ?? [];
$_SESSION['cart_unticked'] = ['user' => $userId, 'ids' => is_array($ids) ? array_values(array_map('intval', $ids)) : []];

echo json_encode(['ok' => true]);
