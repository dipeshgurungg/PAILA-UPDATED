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

function json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}
