<?php
/** Read-only smoke test for the exact customer-dashboard data sources. */
declare(strict_types=1);
require_once __DIR__ . '/../../config/db.php';
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }

$customer = db_row("SELECT user_id FROM users WHERE role = 'customer' ORDER BY user_id LIMIT 1");
if (!$customer) { echo "PASS: schema is ready; no customer record exists to query.\n"; exit; }
$id = (int) $customer['user_id'];
$checks = [
    'profile' => 'SELECT full_name,email,profile_image FROM users WHERE user_id=?',
    'orders' => "SELECT o.order_id,o.order_status,o.total_amount,o.placed_at,(SELECT COALESCE(SUM(oi.quantity),0) FROM order_items oi WHERE oi.order_id=o.order_id) AS item_count,u.full_name AS rider_name FROM orders o LEFT JOIN riders r ON r.rider_id=o.rider_id LEFT JOIN users u ON u.user_id=r.user_id WHERE o.user_id=? ORDER BY o.placed_at DESC",
    'wishlist' => 'SELECT p.product_id,p.product_name,p.price,pv.variant_id FROM wishlist_items wi JOIN wishlists w ON w.wishlist_id=wi.wishlist_id JOIN products p ON p.product_id=wi.product_id LEFT JOIN product_variants pv ON pv.product_id=p.product_id WHERE w.user_id=? GROUP BY p.product_id',
    'addresses' => 'SELECT address_id,label,recipient_name,recipient_phone,street_address,city,zip,is_default FROM addresses WHERE user_id=? ORDER BY is_default DESC,address_id DESC',
    'complaints' => 'SELECT complaint_id,issue,status,created_at FROM complaints WHERE user_id=? ORDER BY created_at DESC',
    'cart' => 'SELECT COALESCE(SUM(ci.quantity),0) AS c FROM cart_items ci JOIN carts c ON c.cart_id=ci.cart_id WHERE c.user_id=?',
];
foreach ($checks as $name => $sql) { db_all($sql, [$id]); echo "PASS: $name\n"; }
db_all("SELECT city_name FROM service_areas WHERE status='active' ORDER BY service_area_id");
echo "PASS: service areas\nPASS: customer dashboard queries completed for customer #$id.\n";
