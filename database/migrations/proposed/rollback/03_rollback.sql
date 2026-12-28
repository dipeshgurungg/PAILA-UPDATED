-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- Rollback of 03. DESTROYS refund history: export it first with the SELECT, and settle any refund still due.
USE paila_newtest;

SELECT * FROM payments WHERE refund_due_at IS NOT NULL;
ALTER TABLE payments DROP COLUMN IF EXISTS refund_due_at, DROP COLUMN IF EXISTS refunded_at, DROP COLUMN IF EXISTS refund_reference;
