<?php
/** Keeps the half-filled checkout form in the login session, so leaving to edit the cart loses nothing. */
require_once __DIR__ . '/api-guard.php';

$b = json_body();
$draft = [];
foreach (['fullName', 'phone', 'email', 'street', 'landmark', 'note', 'province', 'district', 'municipality', 'ward'] as $k) {
    $draft[$k] = is_string($b[$k] ?? null) ? mb_substr($b[$k], 0, 300) : '';
}
$_SESSION['checkout_draft'] = ['user' => $userId, 'fields' => $draft];

echo json_encode(['ok' => true]);
