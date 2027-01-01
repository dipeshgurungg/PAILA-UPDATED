<?php
require_once __DIR__ . '/api-guard.php';
$b = json_body();

$current = $b['current_password'] ?? '';
$new     = $b['new_password']     ?? '';

if (mb_strlen($new) < 8) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'New password must be at least 8 characters.']);
    exit;
}

$row = db_row('SELECT password_hash FROM users WHERE user_id = ?', [$userId]);

if (!$row || !password_verify($current, $row['password_hash'])) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Current password is incorrect.']);
    exit;
}

$hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);
db_exec('UPDATE users SET password_hash = ?, remember_token = NULL, remember_token_expires = NULL WHERE user_id = ?', [$hash, $userId]);
$_SESSION['pw'] = sha1($hash); // keep this device signed in

echo json_encode(['ok' => true]);
