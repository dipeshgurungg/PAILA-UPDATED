<?php
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json; charset=utf-8');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode($d); exit; }
$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(['ok' => false], 405);
admin_require_csrf();
$b = json_decode(file_get_contents('php://input'), true) ?: [];
$new = (string) ($b['new'] ?? '');
$lock = 'admin:' . $u['user_id'];
if (password_locked($lock)) reply(['ok' => false, 'error' => PAILA_LOCKED], 429);
if (!password_verify((string) ($b['current'] ?? ''), (string) db_val('SELECT password_hash FROM users WHERE user_id=?', [$u['user_id']]))) { password_failed($lock); reply(['ok' => false, 'error' => 'Current password is incorrect'], 403); }
password_passed($lock);
if ($bad = password_problem($new)) reply(['ok' => false, 'error' => $bad], 422);
db_exec('UPDATE users SET password_hash=?, remember_token=NULL, remember_token_expires=NULL WHERE user_id=?', [password_hash($new, PASSWORD_DEFAULT), $u['user_id']]);
session_regenerate_id(true);
$_SESSION['pw'] = sha1((string) db_val('SELECT password_hash FROM users WHERE user_id=?', [$u['user_id']])); // keep this device signed in
admin_log((int) $u['user_id'], 'changed password', 'admin', (int) $u['user_id']);
reply(['ok' => true]);
