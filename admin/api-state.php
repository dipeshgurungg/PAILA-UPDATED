<?php
// Saved Admin page data that has no table of its own (see admin/assets/ui-boot.js).
define('PAILA_BACKGROUND', true); // loading a page's saved data is not user activity
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE); exit; }
// Allow-list. Orders, products, riders etc. are not here: their own tables are the truth.
const KEYS = ['paila.admin.v1','paila.theme','paila.motion','paila.audit.v1','paila.dnotif.v1','paila.nstate.v1','paila.notifs.v1','paila.settings.v1','paila.subcats',
    'paila.subs.v2','paila.subOverride','paila.catactive','paila.rcm.v1','paila.payments.v1','paila.shared.v3','paila.rider.maxactive','paila.dash.range'];

// Objects stay objects, so {} and [] survive the round trip.
function no_secrets(mixed $v): mixed {
    if (is_array($v)) return array_map('no_secrets', $v);
    if (!$v instanceof stdClass) return $v;
    foreach (get_object_vars($v) as $k => $x) {
        if (is_string($x) && preg_match('/secret|passw|^hash$|^salt$/i', (string) $k)) unset($v->$k);
        else $v->$k = no_secrets($x);
    }
    return $v;
}

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);
$uid = (int) $u['user_id'];
// The profile belongs to one admin; the rest is shared by the store.
$row = fn(string $k) => in_array($k, ['paila.admin.v1','paila.theme','paila.motion'], true) ? "$k:$uid" : $k;

try {
    db_exec('CREATE TABLE IF NOT EXISTS admin_ui_state (state_key VARCHAR(100) PRIMARY KEY, state_value LONGTEXT NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        admin_require_csrf();
        $b = json_decode(file_get_contents('php://input'), true);
        $key = is_array($b) ? ($b['key'] ?? '') : '';
        $value = $b['value'] ?? null;
        if (!in_array($key, KEYS, true) || ($value !== null && !is_string($value))) reply(['ok' => false, 'error' => 'Unknown data.'], 422);
        if ($value !== null && strlen($value) > 2000000) reply(['ok' => false, 'error' => 'Too large to save.'], 413);
        if ($value === null) db_exec('DELETE FROM admin_ui_state WHERE state_key=?', [$row($key)]);
        else {
            if ($key === 'paila.admin.v1') {
                $p = json_decode($value, true) ?: [];
                $name = trim((string) ($p['name'] ?? '')); $email = strtolower(trim((string) ($p['email'] ?? ''))); $phone = trim((string) ($p['phone'] ?? ''));
                $digits = strlen(preg_replace('/\D/', '', $phone));
                $phone = preg_replace('/^(\+?977)(?=9\d{9}$)/', '', preg_replace('/[\s-]/', '', $phone));
                if (($phone !== '' && !preg_match('/^9[78]\d{8}$/D', $phone)) || $name === '' || mb_strlen($name) > 100 || preg_match('/[<>]/', $name) || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($phone) > 20) reply(['ok' => false, 'error' => 'Enter a valid name, email and phone.'], 422);
                if (db_val('SELECT 1 FROM users WHERE (email=? OR (phone=? AND ?<>\'\')) AND user_id<>?', [$email, $phone, $phone, $uid])) reply(['ok' => false, 'error' => 'That email or phone is already used.'], 409);
                $cur = db_row('SELECT email, phone, password_hash FROM users WHERE user_id=?', [$uid]);
                $emailChanged = $email !== strtolower((string) $cur['email']);
                if ($emailChanged && ($bad = email_problem($email))) reply(['ok' => false, 'error' => $bad], 422);
                if ($emailChanged || preg_replace('/\D/', '', $phone) !== preg_replace('/^977(?=9\d{9}$)/', '', preg_replace('/\D/', '', (string) $cur['phone']))) {
                    $pw = (string) ($b['password'] ?? '');
                    if (password_locked("admin:$uid")) reply(['ok' => false, 'error' => PAILA_LOCKED], 429);
                    if (!password_verify($pw, $cur['password_hash'])) {
                        if ($pw !== '') password_failed("admin:$uid");
                        reply(['ok' => false, 'error' => 'Enter your current password to change your email or phone.'], 403);
                    }
                    password_passed("admin:$uid");
                }
                db_exec('UPDATE users SET full_name=?, email=?, phone=? WHERE user_id=?', [$name, $email, $phone ?: null, $uid]);
                $_SESSION['full_name'] = $name; $_SESSION['email'] = $email;
            }
            if ($key === 'paila.settings.v1') { // the store name cannot be changed, whatever is sent
                $s = json_decode($value, true) ?: []; $s['store']['name'] = 'PAILA'; $value = json_encode($s);
            }
            $data = json_decode($value);
            if (is_array($data) || is_object($data)) $value = json_encode(no_secrets($data));
            db_exec('INSERT INTO admin_ui_state (state_key,state_value) VALUES (?,?) ON DUPLICATE KEY UPDATE state_value=VALUES(state_value)', [$row($key), $value]);
        }
        reply(['ok' => true]);
    }
    $state = [];
    foreach (KEYS as $k) {
        $v = db_val('SELECT state_value FROM admin_ui_state WHERE state_key=?', [$row($k)]);
        if ($v !== null && $v !== false) $state[$k] = $v;
    }
    $me = db_row('SELECT user_id,full_name,email,phone,date_joined,last_login FROM users WHERE user_id=?', [$uid]);
    $state['paila.admin.v1'] = json_encode(admin_safe(['name' => $me['full_name'], 'email' => $me['email'], 'phone' => (string) $me['phone'],
        'id' => 'PAILA-ADM-' . str_pad((string) $me['user_id'], 4, '0', STR_PAD_LEFT),
        'created' => $me['date_joined'] ? date('M j, Y', strtotime($me['date_joined'])) : '',
        'lastLogin' => $me['last_login'] ? date('M j, Y, g:i A', strtotime($me['last_login'])) : '']) + (json_decode($state['paila.admin.v1'] ?? '', true) ?: []));
    reply(['ok' => true, 'csrf' => admin_csrf_token(), 'cities' => array_column(db_all("SELECT city_name FROM service_areas WHERE status='active' ORDER BY service_area_id"), 'city_name'),
        'citiesOff' => array_column(db_all("SELECT city_name FROM service_areas WHERE status<>'active'"), 'city_name'), 'keys' => KEYS, 'state' => (object) $state]);
} catch (Throwable $e) {
    error_log('PAILA state: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Could not save.'], 500);
}
