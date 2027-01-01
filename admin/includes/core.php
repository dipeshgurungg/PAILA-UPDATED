<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/session.php';

function admin_user(): array {
    $user = get_session_user();
    if (!$user || $user['role'] !== 'admin') {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function admin_csrf_token(): string {
    paila_session_start();
    if (empty($_SESSION['admin_csrf'])) $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['admin_csrf'];
}

function admin_require_csrf(): void {
    paila_session_start();
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || empty($_SESSION['admin_csrf']) || !hash_equals($_SESSION['admin_csrf'], $token)) {
        http_response_code(403);
        exit('Invalid request token. Please refresh and try again.');
    }
}

function admin_flash(string $type, string $message): void {
    paila_session_start();
    $_SESSION['admin_flash'] = [$type, $message];
}

function admin_take_flash(): ?array {
    paila_session_start();
    $flash = $_SESSION['admin_flash'] ?? null;
    unset($_SESSION['admin_flash']);
    return $flash;
}

function admin_redirect(string $path): never { header('Location: ' . $path); exit; }

/** Neutralises markup in every string of a JSON reply, for pages that build HTML from it. */
function admin_safe(mixed $v): mixed {
    if (is_array($v)) return array_map('admin_safe', $v);
    return is_string($v) ? strtr($v, ['<' => '‹', '>' => '›', '"' => '”']) : $v;
}

function setting_json(string $k): array { return json_decode((string) db_val('SELECT setting_value FROM app_settings WHERE setting_key=?', [$k]), true) ?: []; }
function setting_save(string $k, array $v): void { db_exec('INSERT INTO app_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$k, json_encode($v)]); }

function category_image(string $p): string { return $p === '' || preg_match('#^(https?:|data:|/|\.\./)#', $p) ? $p : '../' . $p; }

function h(?string $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

function admin_log(int $adminId, string $action, string $entity, ?int $entityId = null, ?string $detail = null): void {
    db_exec('INSERT INTO admin_activity_logs (admin_user_id, action, entity_type, entity_id, details) VALUES (?, ?, ?, ?, ?)', [$adminId, $action, $entity, $entityId, $detail]);
}

function admin_page_title(string $section): string { return $section . ' · PAILA Admin'; }

/** A rider may be active / assigned only when all 4 documents are verified, numbered and not expired. */
/** Strict email check. Returns '' when fine, or the message to show. */
function email_problem(string $email): string {
    if (!preg_match('/^[A-Za-z0-9._%+\-]+@([A-Za-z0-9\-]+\.)+[A-Za-z]{2,24}$/D', $email) || str_contains($email, '..') || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Enter a valid email address, like name@gmail.com.';
    $local = substr($email, 0, strrpos($email, '@')); $domain = strtolower(substr(strrchr($email, '@'), 1));
    if ($local[0] === '.' || substr($local, -1) === '.') return 'Enter a valid email address, like name@gmail.com.';
    foreach (['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'icloud.com', 'live.com'] as $known) {
        if ($domain !== $known && levenshtein($domain, $known) <= 2) return "Did you mean $local@$known? \"$domain\" is not a real email provider.";
    }
    // The domain must really be able to receive mail (skipped when this computer has no internet).
    if (@checkdnsrr('gmail.com', 'MX') && !@checkdnsrr($domain, 'MX') && !@checkdnsrr($domain, 'A')) return "\"$domain\" is not a real email domain.";
    return '';
}
function rider_docs_ok(int $userId): bool {
    try { $docs = json_decode((string) db_val('SELECT docs FROM rider_documents WHERE user_id=?', [$userId]), true); } catch (Throwable $e) { return false; }
    if (!is_array($docs)) return false;
    foreach (['nid', 'dl', 'reg', 'ins'] as $k) {
        $d = $docs[$k] ?? null;
        if (!is_array($d) || ($d['st'] ?? '') !== 'verified' || ($d['no'] ?? '') === '' || ($d['exp'] ?? '') === '' || $d['exp'] < date('Y-m-d')) return false;
    }
    return true;
}
function rider_active_orders(int $riderId): int { return (int)db_val("SELECT COUNT(*) FROM orders WHERE rider_id=? AND order_status IN ('assigned','accepted','out_for_delivery')", [$riderId]); }
/** Online = the rider's switch is on and their dashboard checked in during the last 5 minutes. */
function rider_online(int $userId): bool {
    $kv = fn(string $k) => json_decode((string)db_val('SELECT setting_value FROM app_settings WHERE setting_key=?', [$k]), true) ?: [];
    return ($kv("rider_prefs_$userId")['online'] ?? true) && time() - ($kv("rider_time_$userId")['seen'] ?? 0) < 300;
}
function request_int(string $key): int { return filter_input(INPUT_POST, $key, FILTER_VALIDATE_INT) ?: 0; }

