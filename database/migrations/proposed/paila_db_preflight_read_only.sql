-- SELECT only. Changes nothing.
USE paila_db;
SELECT VERSION(), @@sql_mode, @@max_allowed_packet;
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='paila_db' ORDER BY TABLE_NAME, ORDINAL_POSITION;
SELECT TABLE_NAME, INDEX_NAME, COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='paila_db' ORDER BY 1,2,SEQ_IN_INDEX;
SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='paila_db' AND REFERENCED_TABLE_NAME IS NOT NULL;
SELECT * FROM service_areas;
SELECT order_status, COUNT(*), MIN(placed_at), MAX(placed_at) FROM orders GROUP BY order_status;
SELECT COUNT(*) AS orders_without_area FROM orders WHERE service_area_id IS NULL;
SELECT o.order_id FROM orders o LEFT JOIN order_address_snapshots s ON s.order_id=o.order_id WHERE s.order_id IS NULL OR s.latitude IS NULL OR s.longitude IS NULL;
SELECT s.city_name, COUNT(l.variant_id) AS variants, SUM(l.stock_quantity) AS stock FROM service_areas s LEFT JOIN variant_location_stock l ON l.service_area_id=s.service_area_id GROUP BY s.service_area_id, s.city_name;
SELECT r.rider_id, r.service_area_id, r.rider_status, u.role, u.status FROM riders r JOIN users u ON u.user_id=r.user_id;
SELECT order_status, rider_id, COUNT(*) FROM orders WHERE rider_id IS NOT NULL GROUP BY order_status, rider_id;
SELECT COUNT(*) AS refunds_due FROM payments WHERE refund_due_at IS NOT NULL AND refunded_at IS NULL;
SELECT p.payment_method, p.payment_status, COUNT(*) FROM payments p JOIN orders o ON o.order_id=p.order_id WHERE o.order_status='delivered' GROUP BY 1,2;
-- Legacy status: rows to review one by one (nothing is converted).
SELECT order_id, rider_id, placed_at, confirmed_at, assigned_at, accepted_at, out_for_delivery_at, delivered_at, cancelled_at FROM orders WHERE order_status='processing' OR order_status='';
-- Earnings source check.
SELECT o.rider_id, o.payment_method, p.payment_status, COUNT(*) AS orders, SUM(o.total_amount) AS amount, SUM(o.delivered_at IS NULL) AS missing_delivered_at FROM orders o LEFT JOIN payments p ON p.order_id=o.order_id WHERE o.order_status='delivered' GROUP BY 1,2,3;
