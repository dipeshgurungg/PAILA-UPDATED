-- Support tickets (customer + rider). Run this instead of 2026_12_support_returns.sql, after database.sql.
-- Safe to repeat. Adds only; deletes no data.
USE paila_db;

ALTER TABLE complaints ADD COLUMN IF NOT EXISTS priority VARCHAR(10), ADD COLUMN IF NOT EXISTS category VARCHAR(20), ADD COLUMN IF NOT EXISTS is_deleted TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS ticket_messages (message_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, complaint_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (complaint_id) REFERENCES complaints(complaint_id), FOREIGN KEY (user_id) REFERENCES users(user_id)) ENGINE=InnoDB;

ALTER TABLE ticket_messages ADD COLUMN IF NOT EXISTS is_note TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS attachments MEDIUMTEXT NULL;

CREATE TABLE IF NOT EXISTS return_requests (return_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_item_id INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL, reason VARCHAR(255) NOT NULL,
  status ENUM('requested','approved','rejected','received','closed') NOT NULL DEFAULT 'requested', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_item_id) REFERENCES order_items(order_item_id)) ENGINE=InnoDB;

ALTER TABLE return_requests
  ADD COLUMN IF NOT EXISTS stage VARCHAR(30) NOT NULL DEFAULT 'Pending Review',
  ADD COLUMN IF NOT EXISTS details TEXT NULL,
  ADD COLUMN IF NOT EXISTS photos MEDIUMTEXT NULL,
  ADD COLUMN IF NOT EXISTS history MEDIUMTEXT NULL,
  ADD COLUMN IF NOT EXISTS resolved_as VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS reject_reason VARCHAR(500) NULL,
  ADD COLUMN IF NOT EXISTS approved_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS refund_status VARCHAR(20) NOT NULL DEFAULT 'Not Eligible',
  ADD COLUMN IF NOT EXISTS refund_amount DECIMAL(10,2) NULL,
  ADD COLUMN IF NOT EXISTS refund_method VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS refund_reference VARCHAR(150) NULL,
  ADD COLUMN IF NOT EXISTS refunded_at DATETIME NULL;

ALTER TABLE addresses
  ADD COLUMN IF NOT EXISTS recipient_name VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS recipient_phone VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS zip VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS latitude DECIMAL(10,7) NULL,
  ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) NULL;

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS service_area_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS stock_restored TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS admin_activity_logs (activity_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,admin_user_id INT UNSIGNED NULL,action VARCHAR(80) NOT NULL,entity_type VARCHAR(80) NOT NULL,entity_id INT UNSIGNED NULL,details VARCHAR(1000) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_activity_created (created_at),INDEX idx_activity_entity (entity_type,entity_id),FOREIGN KEY (admin_user_id) REFERENCES users(user_id) ON DELETE SET NULL) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_notifications (notification_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,admin_user_id INT UNSIGNED NULL,notification_type VARCHAR(50) NOT NULL,title VARCHAR(180) NOT NULL,body VARCHAR(500) NULL,entity_type VARCHAR(80) NULL,entity_id INT UNSIGNED NULL,is_read TINYINT(1) NOT NULL DEFAULT 0,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_notification_read (is_read,created_at),FOREIGN KEY (admin_user_id) REFERENCES users(user_id) ON DELETE CASCADE) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS app_settings (setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT NULL,updated_by INT UNSIGNED NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,FOREIGN KEY (updated_by) REFERENCES users(user_id) ON DELETE SET NULL) ENGINE=InnoDB;

ALTER TABLE orders
  MODIFY order_status ENUM('placed','confirmed','processing','assigned','accepted','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'placed',
  ADD COLUMN IF NOT EXISTS confirmed_at DATETIME NULL;

ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS refund_due_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS refunded_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS refund_reference VARCHAR(150) NULL;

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

INSERT IGNORE INTO order_address_snapshots
  (order_id,recipient_name,recipient_phone,province,district,city,ward_no,tole,street_address,address_detail,landmark,delivery_note,latitude,longitude)
SELECT o.order_id,a.recipient_name,a.recipient_phone,a.province,a.district,a.city,a.ward_no,a.tole,a.street_address,a.address_detail,a.landmark,a.delivery_note,a.latitude,a.longitude
FROM orders o JOIN addresses a ON a.address_id = o.address_id;

