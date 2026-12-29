<?php
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$admin = admin_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'error'=>'Use POST.']); exit; }
admin_require_csrf();
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) { http_response_code(400); echo json_encode(['ok'=>false,'error'=>'Invalid settings.']); exit; }
$blocked = $body['blocked'] ?? null;
if (!is_array($blocked) || count($blocked) > 50) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'Use up to 50 blocked keywords.']); exit; }
$clean = [];
foreach ($blocked as $word) {
    if (!is_string($word)) continue;
    $word = mb_strtolower(trim(preg_replace('/\s+/', ' ', $word)));
    if ($word === '') continue;
    if (mb_strlen($word) > 30 || preg_match('/[<>]/', $word)) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>'Keywords must be 30 characters or fewer and cannot contain angle brackets.']); exit; }
    $clean[$word] = $word;
}
$value = json_encode(['enabled'=>!empty($body['enabled']), 'autoApprove'=>!empty($body['autoApprove']), 'blocked'=>array_values($clean)], JSON_UNESCAPED_UNICODE);
try {
    db_exec("INSERT INTO app_settings(setting_key,setting_value,updated_by) VALUES('review_moderation',?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)", [$value, (int)$admin['user_id']]);
    admin_log((int)$admin['user_id'], 'updated', 'settings', null, 'review_moderation');
    echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
    error_log('PAILA review settings: ' . $e->getMessage());
    http_response_code(500); echo json_encode(['ok'=>false,'error'=>'Could not save review settings.']);
}
