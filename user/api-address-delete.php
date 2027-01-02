<?php
require_once __DIR__ . '/api-guard.php';
$b = json_body();
$id = (int) ($b['address_id'] ?? 0);

try {
    if (!db_row('SELECT address_id FROM addresses WHERE address_id = ? AND user_id = ?', [$id, $userId])) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Address not found.']);
        exit;
    }

    // An address that an order was sent to cannot be removed from the database (that order still points to it),
    // so it is only taken off the customer's saved list. Old orders keep showing it.
    if ((int) db_val('SELECT COUNT(*) FROM orders WHERE address_id = ?', [$id]) > 0) {
        db_exec("UPDATE addresses SET label = '~deleted~', is_default = 0 WHERE address_id = ? AND user_id = ?", [$id, $userId]);
    } else {
        db_exec('DELETE FROM addresses WHERE address_id = ? AND user_id = ?', [$id, $userId]);
    }

    // Keep one default address while any are left.
    if (!(int) db_val("SELECT COUNT(*) FROM addresses WHERE user_id = ? AND is_default = 1 AND COALESCE(label,'') <> '~deleted~'", [$userId])) {
        db_exec("UPDATE addresses SET is_default = 1 WHERE user_id = ? AND COALESCE(label,'') <> '~deleted~' ORDER BY address_id DESC LIMIT 1", [$userId]);
    }

    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    error_log('PAILA address delete: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not delete the address. Please try again.']);
}
