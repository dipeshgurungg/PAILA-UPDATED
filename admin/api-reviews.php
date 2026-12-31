<?php
require_once __DIR__ . '/includes/core.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode(admin_safe($d), JSON_INVALID_UTF8_SUBSTITUTE); exit; }

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        admin_require_csrf();
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int) ($b['id'] ?? 0);
        $action = $b['action'] ?? '';
        $sql = match ($action) {
            'visible' => "UPDATE reviews SET status='published' WHERE review_id=? AND is_deleted=0",
            'hidden' => "UPDATE reviews SET status='hidden' WHERE review_id=? AND is_deleted=0",
            'delete' => "UPDATE reviews SET status='hidden', is_deleted=1 WHERE review_id=?", // hidden so the shop stops showing it
            default => null,
        };
        if (!$sql || !db_val('SELECT 1 FROM reviews WHERE review_id=?', [$id])) reply(['ok' => false, 'error' => 'Review or action not found.'], 404);
        db_exec($sql, [$id]);
        admin_log((int) $u['user_id'], 'review ' . $action, 'review', $id);
        reply(['ok' => true]);
    }
    $rows = db_all('SELECT r.*, c.full_name, c.phone, p.product_name FROM reviews r JOIN users c ON c.user_id=r.user_id JOIN products p ON p.product_id=r.product_id WHERE r.is_deleted=0 ORDER BY r.created_at DESC');
    reply(['ok' => true, 'csrf' => admin_csrf_token(), 'reviews' => array_map(fn($r) => [
        'dbid' => (int) $r['review_id'], 'id' => 'REV-' . $r['review_id'], 'customer' => $r['full_name'], 'phone' => (string) $r['phone'],
        'product' => $r['product_name'], 'sku' => '#PRD-' . $r['product_id'], 'art' => '', 'rating' => (float) $r['rating'],
        'review' => $r['title'] . ' — ' . $r['body'], 'date' => date('M j, Y', strtotime($r['created_at'])),
        'status' => $r['status'] === 'published' ? 'visible' : 'hidden'], $rows)]);
} catch (Throwable $e) {
    error_log('PAILA reviews: ' . $e->getMessage());
    reply(['ok' => false, 'error' => 'Could not complete the request.'], 500);
}
