-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- Rollback of 02. Fails on purpose (strict mode) if any order is still confirmed, so no status is silently blanked.
USE paila_newtest;

SET SESSION sql_mode = 'STRICT_ALL_TABLES';
ALTER TABLE orders MODIFY order_status ENUM('placed','assigned','accepted','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'placed';
ALTER TABLE orders DROP COLUMN IF EXISTS confirmed_at;
