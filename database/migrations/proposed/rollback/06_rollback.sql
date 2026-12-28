-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- Rollback of 06 (the service_area_id values it filled in are kept).
USE paila_newtest;

ALTER TABLE orders DROP FOREIGN KEY IF EXISTS fk_orders_service_area;
DROP INDEX IF EXISTS idx_orders_service_area_status ON orders;
