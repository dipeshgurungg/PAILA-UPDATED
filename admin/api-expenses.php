<?php
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE); exit; }

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        admin_require_csrf();
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $s = fn(string $k, int $max) => mb_substr(trim((string) ($b[$k] ?? '')), 0, $max);
        $date = $s('date', 10);
        $amt = $b['amt'] ?? null;
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        $today = (new DateTime('now', new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
        if ($s('desc', 120) === '' || $s('cat', 80) === '' || !is_numeric($amt) || $amt <= 0 || $amt > 999999999
            || !$d || $d->format('Y-m-d') !== $date || $date > $today) reply(['ok' => false, 'error' => 'Check the category, description, amount and date.'], 422);
        $r = is_array($b['receipt'] ?? null) ? $b['receipt'] : null;
        if ($r && (!preg_match('#^data:(image/(png|jpe?g|webp|gif)|application/pdf);base64,#', (string) ($r['data'] ?? '')) || strlen($r['data']) > 2800000))
            reply(['ok' => false, 'error' => 'Receipt must be an image or PDF up to 2 MB.'], 422);
        $vals = [$s('cat', 80), $s('desc', 120), (float) $amt, $date, $s('m', 40), $s('city', 100), $s('ref', 100), $s('notes', 500),
                 $r ? mb_substr((string) ($r['name'] ?? 'receipt'), 0, 150) : null, $r['type'] ?? null, $r['data'] ?? null];
        $id = (int) ($b['id'] ?? 0);
        $db = getDB();
        $db->begin_transaction();
        try {
            if ($id) {
                if (!db_val('SELECT 1 FROM expenses WHERE expense_id=? AND is_void=0 AND purchase_id IS NULL FOR UPDATE', [$id])) { $db->rollback(); reply(['ok' => false, 'error' => 'Expense not found.'], 404); }
                db_exec('UPDATE expenses SET category=?,description=?,amount=?,expense_date=?,method=?,city=?,reference=?,notes=?,receipt_name=?,receipt_type=?,receipt_data=? WHERE expense_id=?', [...$vals, $id]);
            } else {
                db_exec('INSERT INTO expenses (category,description,amount,expense_date,method,city,reference,notes,receipt_name,receipt_type,receipt_data,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [...$vals, (int) $u['user_id']]);
            }
            admin_log((int) $u['user_id'], $id ? 'Expense edited' : 'Expense created', 'expense', $id ?: db_insert_id());
            $db->commit();
        } catch (Throwable $e) { $db->rollback(); throw $e; }
        reply(['ok' => true]);
    }

    // shortcut: returns every row with receipts because the page filters and pages in the browser; page server-side past a few hundred rows
    $rows = db_all('SELECT e.*, u.full_name FROM expenses e LEFT JOIN users u ON u.user_id=e.created_by WHERE e.is_void=0 AND e.purchase_id IS NULL ORDER BY e.expense_date DESC, e.expense_id DESC');
    $acts = [];
    foreach (db_all("SELECT l.entity_id, l.action, DATE(l.created_at) d, u.full_name FROM admin_activity_logs l LEFT JOIN users u ON u.user_id=l.admin_user_id WHERE l.entity_type='expense' ORDER BY l.activity_id") as $a)
        $acts[$a['entity_id']][] = [$a['d'], $a['action'], $a['full_name'] ?? 'Admin'];
    reply(['ok' => true, 'csrf' => admin_csrf_token(), 'expenses' => array_map(fn($x) => [
        'dbid' => (int) $x['expense_id'], 'id' => 'EXP-' . $x['expense_id'], 'date' => $x['expense_date'], 'cat' => $x['category'], 'desc' => (string) $x['description'],
        'amt' => (float) $x['amount'], 'm' => (string) $x['method'], 'city' => (string) $x['city'], 'ref' => (string) $x['reference'], 'notes' => (string) $x['notes'],
        'by' => $x['full_name'] ?? 'Admin', 'created' => substr($x['created_at'], 0, 10), 'updated' => substr($x['updated_at'], 0, 10),
        'receipt' => $x['receipt_data'] ? ['name' => $x['receipt_name'], 'type' => $x['receipt_type'], 'data' => $x['receipt_data']] : null,
        'act' => $acts[$x['expense_id']] ?? [],
    ], $rows)]);
} catch (Throwable $e) {
    error_log('PAILA expenses: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Could not complete the request. Nothing was changed.'], 500);
}
