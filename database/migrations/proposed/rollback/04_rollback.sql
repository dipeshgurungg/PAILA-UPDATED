-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- Rollback of 04. DESTROYS order address history, ward, landmark and note data: take a mysqldump first.
USE paila_newtest;

DROP TABLE IF EXISTS order_address_snapshots;
ALTER TABLE addresses DROP COLUMN IF EXISTS province, DROP COLUMN IF EXISTS district, DROP COLUMN IF EXISTS ward_no, DROP COLUMN IF EXISTS tole,
  DROP COLUMN IF EXISTS address_detail, DROP COLUMN IF EXISTS landmark, DROP COLUMN IF EXISTS delivery_note;
