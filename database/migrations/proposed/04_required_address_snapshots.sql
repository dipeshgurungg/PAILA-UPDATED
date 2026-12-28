-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- REQUIRED for order address snapshots, ward, landmark, note and photo. Needs: orders, addresses, and 01 (addresses contact columns).
USE paila_newtest;

-- tole and address_detail are PROPOSED columns: no checkout input fills them yet.
ALTER TABLE addresses
  ADD COLUMN IF NOT EXISTS province VARCHAR(60) NULL,
  ADD COLUMN IF NOT EXISTS district VARCHAR(60) NULL,
  ADD COLUMN IF NOT EXISTS ward_no SMALLINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS tole VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS address_detail VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS landmark VARCHAR(150) NULL,
  ADD COLUMN IF NOT EXISTS delivery_note VARCHAR(250) NULL;

CREATE TABLE IF NOT EXISTS order_address_snapshots (
  order_id INT UNSIGNED NOT NULL PRIMARY KEY,
  recipient_name VARCHAR(100) NULL,
  recipient_phone VARCHAR(30) NULL,
  province VARCHAR(60) NULL,
  district VARCHAR(60) NULL,
  city VARCHAR(100) NULL,
  ward_no SMALLINT UNSIGNED NULL,
  tole VARCHAR(100) NULL,
  street_address VARCHAR(255) NULL,
  address_detail VARCHAR(255) NULL,
  landmark VARCHAR(150) NULL,
  delivery_note VARCHAR(250) NULL,
  landmark_photo VARCHAR(80) NULL,
  latitude DECIMAL(10,7) NULL,
  longitude DECIMAL(10,7) NULL,
  FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Older orders get the address as it is NOW; earlier edits cannot be recovered.
INSERT IGNORE INTO order_address_snapshots
  (order_id,recipient_name,recipient_phone,province,district,city,ward_no,tole,street_address,address_detail,landmark,delivery_note,latitude,longitude)
SELECT o.order_id,a.recipient_name,a.recipient_phone,a.province,a.district,a.city,a.ward_no,a.tole,a.street_address,a.address_detail,a.landmark,a.delivery_note,a.latitude,a.longitude
FROM orders o JOIN addresses a ON a.address_id = o.address_id;
