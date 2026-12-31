<?php
require_once __DIR__ . '/api-guard.php';
$key = "customer_prefs_$userId";
$p = json_decode((string) db_val('SELECT setting_value FROM app_settings WHERE setting_key=?', [$key]), true) ?: [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = json_body();
    if (isset($b['skip'])) $p['skip'] = array_slice(array_values(array_unique([...($p['skip'] ?? []), (int) $b['skip']])), -200);
    if (isset($b['history']) && is_array($b['history'])) $p['history'] = array_slice(array_values(array_map(fn($x) => mb_substr((string) $x, 0, 80), array_filter($b['history'], 'is_string'))), 0, 10);
    db_exec('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$key, json_encode($p)]);
}
echo json_encode(['ok' => true, 'skip' => $p['skip'] ?? [], 'history' => $p['history'] ?? null]);
