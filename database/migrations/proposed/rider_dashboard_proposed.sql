-- PAILA Rider dashboard proposal (review only; NOT executed).
-- Prepared from database/database.sql and current Rider/admin code because the
-- local MySQL service was unavailable for the requested read-only inspection.
-- Confirm the live paila_db schema read-only before applying this to paila_test_db.
-- Never apply this file to paila_db.

-- Rider settings UI currently edits these fields, but riders has no columns for them.
ALTER TABLE riders
  ADD COLUMN IF NOT EXISTS date_of_birth DATE NULL,
  ADD COLUMN IF NOT EXISTS home_address VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS license_number VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS vehicle_model VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS insurance_expires DATE NULL,
  ADD COLUMN IF NOT EXISTS notifications_enabled TINYINT(1) NOT NULL DEFAULT 1;

-- The dashboard has an online/offline toggle. Existing available/busy values are
-- retained for compatibility with admin rider management and order assignment.
ALTER TABLE riders
  MODIFY COLUMN rider_status ENUM('offline','available','busy') NOT NULL DEFAULT 'available';

-- Existing orders already hold rider_id, assignment/accept/delivery timestamps,
-- payment method, delivery fee, and delivered status. No earnings ledger is added
-- here: the project has no agreed rider pay/commission or settlement rule yet.
-- Existing complaints + ticket_messages can represent Rider support using the
-- authenticated Rider's users.user_id as owner; no duplicate ticket tables added.
-- Existing order_status does not define delivery failure/rejection behavior; those
-- transitions need product approval before changing the shared order workflow.
