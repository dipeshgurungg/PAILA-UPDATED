-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- REQUIRED for Confirm Order. Existing rows do not change. Needs: orders.order_status, orders.placed_at.
USE paila_newtest;

ALTER TABLE orders
  MODIFY order_status ENUM('placed','confirmed','assigned','accepted','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'placed',
  ADD COLUMN IF NOT EXISTS confirmed_at DATETIME NULL;
