<?php
// php tests/release_test.php — the unpaid eSewa release rule with stand-in data. No database, no network.
if (PHP_SAPI !== 'cli') exit;

define('PAILA_PHOTO_DIR', sys_get_temp_dir());
function esewa_gate(int $id): string { return $GLOBALS['gate']; }
function getDB(): object {
    return new class { function begin_transaction(): void {} function commit(): void {} function rollback(): void {} };
}
function db_exec(string $sql, array $p = []): int { $GLOBALS['writes'][] = $sql; return 1; }
function db_all(string $sql, array $p = []): array {
    return str_contains($sql, 'FROM orders o JOIN payments') ? [['order_id' => 1, 'user_id' => 2]] : [['variant_id' => 3, 'quantity' => 2]];
}
function db_row(string $sql, array $p = []): ?array {
    return str_contains($sql, 'FROM orders') ? ['order_status' => 'placed', 'service_area_id' => 1, 'stock_restored' => 0] : ['payment_status' => 'pending', 'amount' => 500];
}
function db_val(string $sql, array $p = []): mixed { return 5; }
require __DIR__ . '/../config/order.php';

// eSewa's answer => should the order be cancelled and restocked?
foreach (['failed' => true, 'paid' => false, 'unknown' => false] as $gate => $cancels) {
    $writes = [];
    paila_release_unpaid();
    $did = (bool) preg_grep("/order_status='cancelled'/", $writes);
    $restocked = (bool) preg_grep('/UPDATE variant_location_stock/', $writes);
    if ($did !== $cancels || $restocked !== $cancels) { echo "FAIL $gate\n"; exit(1); }
    echo "PASS $gate\n";
}
