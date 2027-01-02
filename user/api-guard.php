<?php
/**
 * PAILA — Shared guard for user/api-*.php endpoints.
 * Ensures login, sets JSON headers, exposes $userId. Database access goes
 * through the db_* helpers (config/db.php).
 */
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not logged in.']);
    exit;
}

$u      = get_session_user();
$userId = (int) $u['user_id'];

// A blocked customer's open session must stop working too.
if (db_val('SELECT status FROM users WHERE user_id = ?', [$userId]) !== 'active') {
    destroy_session();
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'This account is not active.']);
    exit;
}

// CSRF: browsers name the page that sent a POST; refuse other sites.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $origin !== ''
    && preg_replace('#^https?://#', '', $origin) !== ($_SERVER['HTTP_HOST'] ?? '')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Request refused.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !paila_csrf_ok()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => empty($_SERVER['HTTP_X_CSRF_TOKEN'])
        ? 'The page did not send its security token (code 1). Press Ctrl+F5 and try again.'
        : 'The security token did not match (code 2). Press Ctrl+F5 and try again.']);
    exit;
}

function json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}
