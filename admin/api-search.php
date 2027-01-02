<?php
// Top-bar search: finds the exact record (order, customer, product, rider, ticket, return, category)
// and returns the link that opens that record's own page, not the section overview.
require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/includes/orders-data.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function reply(array $d, int $c = 200): never { http_response_code($c); echo json_encode($d, JSON_INVALID_UTF8_SUBSTITUTE); exit; }

$u = get_session_user();
if (!$u || $u['role'] !== 'admin') reply(['ok' => false, 'error' => 'Please sign in as Admin.'], 401);

$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) reply(['ok' => true, 'results' => []]);
$q = mb_substr($q, 0, 60);
$like = '%' . addcslashes($q, '%_\\') . '%';
// a number only counts as a record number when that is all (or nearly all) that was typed: 12, #12, PAI-00012, TKT-7
$digits = preg_match('/^(?:#|[a-z]{2,4}-?)?\d+$/i', $q) ? preg_replace('/\D/', '', $q) : '';
$LIMIT = 3;
$out = [];
$add = function (string $type, string $label, string $sub, string $url) use (&$out): void {
    $out[] = ['t' => $type, 'l' => paila_ui_text($label), 's' => paila_ui_text($sub), 'u' => $url];
};
// One kind failing (for example a table that is not installed yet) must not hide the others.
$try = function (callable $fn): void { try { $fn(); } catch (Throwable $e) { error_log('PAILA search: ' . $e->getMessage()); } };

// Orders: by number (12, #12, PAI-00012), customer name, phone or city
$try(function () use ($like, $digits, $LIMIT, $add) {
    $byId = $digits !== '' ? ' OR o.order_id = ' . (int) $digits : '';
    foreach (db_all("SELECT o.order_id, o.order_status, u.full_name, a.city
            FROM orders o JOIN users u ON u.user_id=o.user_id LEFT JOIN addresses a ON a.address_id=o.address_id
            WHERE u.full_name LIKE ? OR a.recipient_phone LIKE ? OR u.phone LIKE ?$byId
            ORDER BY o.placed_at DESC, o.order_id DESC LIMIT $LIMIT", [$like, $like, $like]) as $o) {
        $id = paila_ui_id((int) $o['order_id']);
        $add('Order', '#' . $id, $o['full_name'] . ' · ' . paila_status_label((string) $o['order_status']) . ($o['city'] ? ' · ' . $o['city'] : ''), 'orders.php#order/' . $id);
    }
});

// Customers
$try(function () use ($like, $LIMIT, $add) {
    $n = 0;
    foreach (db_all("SELECT user_id, full_name, email, phone FROM users
            WHERE role='customer' AND (full_name LIKE ? OR email LIKE ? OR phone LIKE ?) ORDER BY full_name LIMIT 8", [$like, $like, $like]) as $c) {
        if (!empty(setting_json('customer_meta_' . $c['user_id'])['del'])) continue;   // deleted customers have no page
        if (++$n > $LIMIT) break;
        $add('Customer', (string) $c['full_name'], trim($c['phone'] . ' · ' . $c['email'], ' ·'), 'customers.php#customer/u' . (int) $c['user_id']);
    }
});

// Products (not the ones removed from the catalogue)
$try(function () use ($like, $LIMIT, $add) {
    $gone = array_map('intval', setting_json('deleted_products'));
    $n = 0;
    foreach (db_all("SELECT p.product_id, p.product_name, c.category_name,
            (SELECT MIN(v.sku) FROM product_variants v WHERE v.product_id=p.product_id) sku
            FROM products p JOIN categories c ON c.category_id=p.category_id
            WHERE p.product_name LIKE ? OR EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id=p.product_id AND v.sku LIKE ?)
            ORDER BY p.product_name LIMIT 12", [$like, $like]) as $p) {
        if (in_array((int) $p['product_id'], $gone, true)) continue;
        if (++$n > $LIMIT) break;
        $add('Product', (string) $p['product_name'], trim($p['category_name'] . ' · ' . ($p['sku'] ?? ''), ' ·'), 'products.php#product-p' . (int) $p['product_id']);
    }
});

// Riders
$try(function () use ($like, $LIMIT, $add) {
    foreach (db_all("SELECT r.rider_id, u.full_name, r.vehicle_number, COALESCE(r.phone,u.phone) phone
            FROM riders r JOIN users u ON u.user_id=r.user_id AND u.role='rider'
            WHERE u.full_name LIKE ? OR r.vehicle_number LIKE ? OR r.phone LIKE ? OR u.phone LIKE ? ORDER BY u.full_name LIMIT $LIMIT", [$like, $like, $like, $like]) as $r)
        $add('Rider', (string) $r['full_name'], trim($r['phone'] . ' · ' . $r['vehicle_number'], ' ·'), 'riders.php#rider-RID-' . (int) $r['rider_id']);
});

// Support tickets
$try(function () use ($like, $digits, $LIMIT, $add) {
    $byId = $digits !== '' ? ' OR c.complaint_id = ' . (int) $digits : '';
    foreach (db_all("SELECT c.complaint_id, c.issue, u.full_name FROM complaints c JOIN users u ON u.user_id=c.user_id
            WHERE c.is_deleted=0 AND (c.issue LIKE ? OR u.full_name LIKE ?$byId) ORDER BY c.created_at DESC LIMIT $LIMIT", [$like, $like]) as $t)
        $add('Ticket', 'TKT-' . (int) $t['complaint_id'], $t['issue'] . ' · ' . $t['full_name'], 'support.php?v=support-tickets#TKT-' . (int) $t['complaint_id']);
});

// Returns
$try(function () use ($like, $digits, $LIMIT, $add) {
    $byId = $digits !== '' ? ' OR r.return_id = ' . (int) $digits : '';
    foreach (db_all("SELECT r.return_id, i.product_name, i.order_id FROM return_requests r JOIN order_items i ON i.order_item_id=r.order_item_id
            WHERE i.product_name LIKE ?$byId ORDER BY r.return_id DESC LIMIT $LIMIT", [$like]) as $r)
        $add('Return', 'RET-' . (int) $r['return_id'], $r['product_name'] . ' · order #' . paila_ui_id((int) $r['order_id']), 'returns.php#return/RET-' . (int) $r['return_id']);
});

// Categories
$try(function () use ($like, $add) {
    foreach (db_all('SELECT category_name FROM categories WHERE category_name LIKE ? ORDER BY category_name LIMIT 3', [$like]) as $c)
        $add('Category', (string) $c['category_name'], 'Subcategories and products', 'categories.php#' . rawurlencode((string) $c['category_name']));
});

reply(['ok' => true, 'results' => $out]);
