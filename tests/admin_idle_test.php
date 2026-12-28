<?php
// Run: php tests/admin_idle_test.php  (no database needed)
ini_set('session.save_path', sys_get_temp_dir());
ob_start();
$_SERVER['SCRIPT_NAME'] = '/Paila/admin/api-orders.php';
require __DIR__ . '/../config/session.php';

function seen_after(int $idle): ?int {
    paila_session_start();
    $_SESSION = ['role' => 'admin', 'user_id' => 1, 'seen' => time() - $idle];
    session_write_close();
    paila_session_start();
    $age = isset($_SESSION['seen']) ? time() - $_SESSION['seen'] : null;
    session_write_close();
    return $age;
}
function check(bool $ok, string $label): void { echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n"; if (!$ok) exit(1); }

check(seen_after(1000) <= 1, 'a normal request counts as activity');
define('PAILA_BACKGROUND', true);
check(seen_after(1000) >= 1000, 'a background poll does not');
check(seen_after(1801) === null, 'a background poll still signs out after 30 minutes');
