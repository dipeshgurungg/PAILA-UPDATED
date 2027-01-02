<?php
// Both GETs are automatic polls; they must not postpone the idle sign-out.
if ($_SERVER['REQUEST_METHOD'] === 'GET') define('PAILA_BACKGROUND', true);
require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/../config/esewa.php';
require_once __DIR__ . '/../config/order.php';
require_once __DIR__ . '/includes/orders-data.php';
if ($_SERVER['REQUEST_METHOD'] === 'GET') paila_release_unpaid();

header('Content-Type: application/json');
header('Cache-Control: no-store');
function reply(array $data, int $code = 200): never { http_response_code($code); echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE); exit; }

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        admin_require_csrf();
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        if (($b['action'] ?? '') === 'confirm') {
            paila_confirm_order((int) ($b['order_id'] ?? 0), (int) $u['user_id']);
            reply(['ok' => true]);
        }
        if (in_array($b['action'] ?? '', ['assign', 'status', 'create', 'note'], true)) {
            $newId = null;
            getDB()->begin_transaction();
            try {
                if ($b['action'] === 'create') $newId = paila_admin_create_order($b, (int) $u['user_id']);
                elseif ($b['action'] === 'note') paila_admin_set_note((int) ($b['order_id'] ?? 0), (string) ($b['note'] ?? ''), (int) $u['user_id']);
                else paila_admin_change_order((int) ($b['order_id'] ?? 0), $b['action'], $b, (int) $u['user_id']);
                getDB()->commit();
            } catch (Throwable $e) {
                getDB()->rollback();
                // Rule messages are safe to show; database errors are not.
                if ($e instanceof RuntimeException && !$e instanceof mysqli_sql_exception) reply(['ok' => false, 'error' => $e->getMessage()], 409);
                throw $e;
            }
            reply(['ok' => true, 'order_id' => $newId]);
        }
        if (($b['action'] ?? '') === 'read') {
            foreach (array_slice((array) ($b['ids'] ?? []), 0, 200) as $id) {
                db_exec("UPDATE admin_notifications SET is_read=1 WHERE notification_id=? AND notification_type IN ('new_order','refund_due','rider_update','support')", [(int) $id]);
            }
            reply(['ok' => true]);
        }
        reply(['ok' => false, 'error' => 'Unknown action.'], 400);
    }
    reply(['ok' => true, 'csrf' => admin_csrf_token()] + (isset($_GET['notes']) ? ['notes' => paila_admin_notes(), 'counts' => ['orders' => (int) db_val("SELECT COUNT(*) FROM orders WHERE order_status='placed'"), 'tickets' => (int) db_val("SELECT COUNT(*) FROM complaints WHERE is_deleted=0 AND status IN ('open','progress')")]] : ['orders' => paila_admin_orders(), 'riders' => paila_admin_riders()]));
} catch (PailaOrderError $e) {
    reply(['ok' => false, 'error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log('PAILA admin orders: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Could not complete the request. Nothing was changed.'], 500);
}
