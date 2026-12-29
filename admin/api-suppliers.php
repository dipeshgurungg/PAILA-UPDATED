<?php
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE); exit; }

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);

// Form fields without their own column are kept together in suppliers.profile (JSON).
const EXTRA = ['type','alt','street','city','district','province','postal','pan','vat','regNo','reg','terms','notes','internal','remarks','delivery'];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        admin_require_csrf();
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $s = fn(string $k, int $max) => is_scalar($b[$k] ?? '') ? mb_substr(trim((string) ($b[$k] ?? '')), 0, $max) : '';
        $id = (int) ($b['id'] ?? 0);
        $name = $s('name', 80); $phone = $s('phone', 20); $email = $s('email', 150);
        if ($name === '' || !preg_match('/^[+\d][\d\s()-]{6,19}$/', $phone) || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)))
            reply(['ok' => false, 'error' => 'Check the name, phone number and email.'], 422);
        if (db_val('SELECT 1 FROM suppliers WHERE name=? AND supplier_id<>?', [$name, $id])) reply(['ok' => false, 'error' => 'A supplier with this name already exists.'], 409);
        if ($id && !db_val('SELECT 1 FROM suppliers WHERE supplier_id=?', [$id])) reply(['ok' => false, 'error' => 'Supplier not found.'], 404);
        $extra = [];
        foreach (EXTRA as $k) $extra[$k] = $s($k, 500);
        $extra['cats'] = array_values(array_filter((array) ($b['cats'] ?? []), 'is_string'));
        $vals = [$name, $s('contact', 100), $phone, $email, ($b['status'] ?? '') === 'Inactive' ? 0 : 1, json_encode($extra)];
        if ($id) db_exec('UPDATE suppliers SET name=?,contact_name=?,phone=?,email=?,is_active=?,profile=? WHERE supplier_id=?', [...$vals, $id]);
        else { db_exec('INSERT INTO suppliers (name,contact_name,phone,email,is_active,profile) VALUES (?,?,?,?,?,?)', $vals); }
        admin_log((int) $u['user_id'], $id ? 'Supplier information updated' : 'Supplier created', 'supplier', $id ?: db_insert_id());
        reply(['ok' => true]);
    }
    $acts = [];
    foreach (db_all("SELECT entity_id, action, DATE(created_at) d FROM admin_activity_logs WHERE entity_type='supplier' ORDER BY activity_id") as $a)
        $acts[$a['entity_id']][] = [$a['d'], $a['action']];
    reply(['ok' => true, 'csrf' => admin_csrf_token(), 'suppliers' => array_map(function ($r) use ($acts) {
        $x = (json_decode((string) $r['profile'], true) ?: []) + array_fill_keys(EXTRA, '') + ['cats' => []];
        return ['dbid' => (int) $r['supplier_id'], 'id' => 'SUP-' . (1000 + $r['supplier_id']), // never collides with old demo ids
            'name' => $r['name'], 'contact' => (string) $r['contact_name'], 'phone' => (string) $r['phone'], 'email' => (string) $r['email'],
            'status' => $r['is_active'] ? 'Active' : 'Inactive', 'address' => implode(', ', array_filter([$x['street'], $x['city'], $x['district'], $x['province']])),
            'act' => $acts[$r['supplier_id']] ?? []] + $x;
    }, db_all('SELECT * FROM suppliers ORDER BY supplier_id'))]);
} catch (Throwable $e) {
    error_log('PAILA suppliers: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Could not complete the request. Nothing was changed.'], 500);
}
