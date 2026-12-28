-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- REQUIRED to cancel a paid eSewa order. Needs: payments, and 01 (admin_notifications, admin_activity_logs).
USE paila_newtest;

-- Refund due: refund_due_at set and payment_status 'paid'. Completed: payment_status 'refunded'.
ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS refund_due_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS refunded_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS refund_reference VARCHAR(150) NULL;
