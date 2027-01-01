<?php
// Reviews + review reports: table bootstrap, queries and the reviewer-facing JSON shape.
require_once __DIR__ . '/db.php';

/** Create the tables on first use (idempotent) so a fresh XAMPP copy works without a manual migration. */
function paila_ensure_review_tables(): void {
    static $done = false; if ($done) return; $done = true;
    if (db_row("SHOW TABLES LIKE 'reviews'") && db_row("SHOW TABLES LIKE 'review_reports'")) return;
    $sql = file_get_contents(__DIR__ . '/../database/migrations/2026_12_reviews_and_reports.sql');
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        if (stripos($stmt, 'CREATE TABLE') !== false) db_exec($stmt);
    }
}

/** True when this customer has a (non-cancelled) order containing this product. Same rule as the "Verified Purchase" badge. */
function paila_has_purchased(int $userId, int $productId): bool {
    return $userId > 0 && (bool) db_row(
        "SELECT 1 FROM orders o JOIN order_items oi ON oi.order_id = o.order_id
           JOIN product_variants pv ON pv.variant_id = oi.variant_id
          WHERE o.user_id = ? AND pv.product_id = ? AND o.order_status <> 'cancelled' LIMIT 1", [$userId, $productId]);
}

function paila_reviews_ready(): bool {
    return db_row("SHOW TABLES LIKE 'reviews'") && db_row("SHOW TABLES LIKE 'review_reports'");
}

/** Review moderation values saved by Admin > Settings. */
function paila_review_settings(): array {
    $raw = db_val("SELECT setting_value FROM app_settings WHERE setting_key='review_moderation'");
    $saved = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($saved)) $saved = [];
    $blocked = array_values(array_unique(array_filter(array_map(
        fn($v) => mb_strtolower(trim((string)$v)),
        is_array($saved['blocked'] ?? null) ? $saved['blocked'] : []
    ), fn($v) => $v !== '')));
    return ['enabled' => array_key_exists('enabled', $saved) ? (bool)$saved['enabled'] : true,
            'autoApprove' => (bool)($saved['autoApprove'] ?? false), 'blocked' => $blocked];
}

/** Published reviews for a product, newest first. "Verified" = the reviewer has an order containing this product. */
function paila_reviews(int $productId, int $viewerId = 0): array {
    if (!paila_reviews_ready()) return [];
    $rows = db_all(
        "SELECT r.review_id, r.user_id, r.rating, r.title, r.body, r.created_at, u.full_name,
                EXISTS (SELECT 1 FROM orders o JOIN order_items oi ON oi.order_id = o.order_id
                          JOIN product_variants pv ON pv.variant_id = oi.variant_id
                         WHERE o.user_id = r.user_id AND pv.product_id = r.product_id AND o.order_status <> 'cancelled') AS verified,
                EXISTS (SELECT 1 FROM review_reports rr WHERE rr.review_id = r.review_id AND rr.user_id = ?) AS reported
           FROM reviews r JOIN users u ON u.user_id = r.user_id
          WHERE r.product_id = ? AND r.status = 'published' ORDER BY r.created_at DESC, r.review_id DESC",
        [$viewerId, $productId]
    );
    $out = [];
    foreach ($rows as $r) {
        $name = trim((string) $r['full_name']);
        $out[] = [
            'id' => (int) $r['review_id'], 'name' => $name !== '' ? $name : 'PAILA customer',
            'initial' => mb_strtoupper(mb_substr($name !== '' ? $name : 'P', 0, 1)),
            'rating' => (int) $r['rating'], 'title' => $r['title'], 'text' => $r['body'],
            'verified' => (bool) $r['verified'], 'mine' => $viewerId > 0 && (int) $r['user_id'] === $viewerId,
            'reported' => (bool) $r['reported'], 'ts' => strtotime($r['created_at']) * 1000,
            'dateLabel' => date('M j, Y', strtotime($r['created_at'])),
        ];
    }
    return $out;
}
