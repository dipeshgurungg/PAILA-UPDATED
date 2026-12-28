<?php
require_once __DIR__ . '/includes/core.php';
header('Cache-Control: no-store');
// A custom header cannot be sent cross-site without a CORS preflight, which is never granted.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_PAILA_ACTIVITY'] ?? '') !== '1') { http_response_code(405); exit; }
$u = get_session_user(); // signs out an expired session first, otherwise restarts the idle timer
http_response_code($u && $u['role'] === 'admin' ? 204 : 401);
