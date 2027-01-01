-- Additive only. Back up first. MariaDB 10.4+ (XAMPP). Select your database, then import.
-- from proposed/01_required_admin_objects.sql
-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- REQUIRED. Admin-operations objects. Each statement is skipped when the object already exists.
-- Same definitions as 2026_12_safe_schema_sync.php (that script reads config/db.php = paila_db: do not run it).

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL UNIQUE,
  ADD COLUMN IF NOT EXISTS google_id VARCHAR(255) NULL UNIQUE,
  ADD COLUMN IF NOT EXISTS profile_image VARCHAR(500) NULL,
  ADD COLUMN IF NOT EXISTS remember_token VARCHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS remember_token_expires DATETIME NULL,
  ADD COLUMN IF NOT EXISTS reset_token VARCHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS reset_token_expires DATETIME NULL,
  ADD COLUMN IF NOT EXISTS last_login DATETIME NULL;

ALTER TABLE addresses
  ADD COLUMN IF NOT EXISTS recipient_name VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS recipient_phone VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS zip VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS latitude DECIMAL(10,7) NULL,
  ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) NULL;

ALTER TABLE categories
  ADD COLUMN IF NOT EXISTS slug VARCHAR(120) NULL,
  ADD COLUMN IF NOT EXISTS display_order INT UNSIGNED NOT NULL DEFAULT 0;

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS service_area_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS stock_restored TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS complaints (complaint_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT UNSIGNED NOT NULL,order_id INT UNSIGNED NULL,issue VARCHAR(255) NOT NULL,details TEXT NULL,status ENUM('open','progress','resolved','closed') NOT NULL DEFAULT 'open',created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE SET NULL) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stock_movements (stock_movement_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,variant_id INT UNSIGNED NOT NULL,service_area_id INT UNSIGNED NOT NULL,quantity_change INT NOT NULL,previous_quantity INT UNSIGNED NOT NULL,new_quantity INT UNSIGNED NOT NULL,reason ENUM('adjustment','order_placed','order_cancelled','initial') NOT NULL,order_id INT UNSIGNED NULL,admin_user_id INT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_stock_movement_variant_area (variant_id,service_area_id,created_at),FOREIGN KEY (variant_id) REFERENCES product_variants(variant_id) ON DELETE RESTRICT,FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id) ON DELETE RESTRICT,FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE SET NULL,FOREIGN KEY (admin_user_id) REFERENCES users(user_id) ON DELETE SET NULL) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_activity_logs (activity_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,admin_user_id INT UNSIGNED NULL,action VARCHAR(80) NOT NULL,entity_type VARCHAR(80) NOT NULL,entity_id INT UNSIGNED NULL,details VARCHAR(1000) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_activity_created (created_at),INDEX idx_activity_entity (entity_type,entity_id),FOREIGN KEY (admin_user_id) REFERENCES users(user_id) ON DELETE SET NULL) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_notifications (notification_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,admin_user_id INT UNSIGNED NULL,notification_type VARCHAR(50) NOT NULL,title VARCHAR(180) NOT NULL,body VARCHAR(500) NULL,entity_type VARCHAR(80) NULL,entity_id INT UNSIGNED NULL,is_read TINYINT(1) NOT NULL DEFAULT 0,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_notification_read (is_read,created_at),FOREIGN KEY (admin_user_id) REFERENCES users(user_id) ON DELETE CASCADE) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS report_history (report_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,generated_by INT UNSIGNED NOT NULL,report_type VARCHAR(60) NOT NULL,date_from DATE NULL,date_to DATE NULL,service_area_id INT UNSIGNED NULL,format ENUM('csv','xls') NOT NULL,file_name VARCHAR(255) NOT NULL,file_path VARCHAR(500) NOT NULL,file_size BIGINT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_report_created (created_at),FOREIGN KEY (generated_by) REFERENCES users(user_id) ON DELETE RESTRICT,FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id) ON DELETE SET NULL) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS app_settings (setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT NULL,updated_by INT UNSIGNED NULL,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,FOREIGN KEY (updated_by) REFERENCES users(user_id) ON DELETE SET NULL) ENGINE=InnoDB;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('low_stock_threshold', '5');
-- from proposed/02_required_confirmed_status.sql
-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- REQUIRED for Confirm Order. Existing rows do not change. Needs: orders.order_status, orders.placed_at.

ALTER TABLE orders
  MODIFY order_status ENUM('placed','confirmed','processing','assigned','accepted','out_for_delivery','delivered','cancelled') NOT NULL DEFAULT 'placed',
  ADD COLUMN IF NOT EXISTS confirmed_at DATETIME NULL;
-- from proposed/03_required_refund_tracking.sql
-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- REQUIRED to cancel a paid eSewa order. Needs: payments, and 01 (admin_notifications, admin_activity_logs).

-- Refund due: refund_due_at set and payment_status 'paid'. Completed: payment_status 'refunded'.
ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS refund_due_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS refunded_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS refund_reference VARCHAR(150) NULL;
-- from proposed/04_required_address_snapshots.sql
-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- REQUIRED for order address snapshots, ward, landmark, note and photo. Needs: orders, addresses, and 01 (addresses contact columns).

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

-- Modules with no table yet
CREATE TABLE IF NOT EXISTS suppliers (supplier_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, contact_name VARCHAR(100), phone VARCHAR(30), email VARCHAR(150), address VARCHAR(255),
  is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS purchases (purchase_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, supplier_id INT UNSIGNED NOT NULL, service_area_id INT UNSIGNED NOT NULL, purchase_date DATE NOT NULL,
  total DECIMAL(12,2) NOT NULL, received_at DATETIME NULL, created_by INT UNSIGNED NULL,
  FOREIGN KEY (supplier_id) REFERENCES suppliers(supplier_id), FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS purchase_items (purchase_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, purchase_id INT UNSIGNED NOT NULL, variant_id INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL, unit_cost DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (purchase_id) REFERENCES purchases(purchase_id), FOREIGN KEY (variant_id) REFERENCES product_variants(variant_id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS supplier_payments (supplier_payment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, purchase_id INT UNSIGNED NOT NULL, amount DECIMAL(12,2) NOT NULL, method VARCHAR(30) NOT NULL, reference VARCHAR(150), paid_on DATE NOT NULL,
  FOREIGN KEY (purchase_id) REFERENCES purchases(purchase_id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS expenses (expense_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, category VARCHAR(80) NOT NULL, description VARCHAR(255), amount DECIMAL(12,2) NOT NULL, expense_date DATE NOT NULL, service_area_id INT UNSIGNED NULL,
  purchase_id INT UNSIGNED NULL UNIQUE, is_void TINYINT(1) NOT NULL DEFAULT 0, created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id), FOREIGN KEY (purchase_id) REFERENCES purchases(purchase_id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS return_requests (return_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_item_id INT UNSIGNED NOT NULL, quantity INT UNSIGNED NOT NULL, reason VARCHAR(255) NOT NULL,
  status ENUM('requested','approved','rejected','received','closed') NOT NULL DEFAULT 'requested', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_item_id) REFERENCES order_items(order_item_id)) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS ticket_messages (message_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, complaint_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (complaint_id) REFERENCES complaints(complaint_id), FOREIGN KEY (user_id) REFERENCES users(user_id)) ENGINE=InnoDB;

-- Reviews
-- PAILA: customer reviews + review reports. Safe to run more than once.
-- (config/reviews.php also creates these on first use, so XAMPP works without running this by hand.)
CREATE TABLE IF NOT EXISTS reviews (
  review_id  INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  rating     TINYINT UNSIGNED NOT NULL,
  title      VARCHAR(100) NOT NULL,
  body       TEXT NOT NULL,
  status     ENUM('published','hidden') NOT NULL DEFAULT 'published',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_review_user_product (product_id, user_id),
  KEY idx_reviews_product (product_id, status, created_at),
  CONSTRAINT fk_reviews_product FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user    FOREIGN KEY (user_id)    REFERENCES users (user_id)       ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_reports (
  report_id  INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  review_id  INT UNSIGNED NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  reason     ENUM('spam','inappropriate','misleading','other') NOT NULL,
  details    VARCHAR(300) NULL,
  status     ENUM('open','reviewed','dismissed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_report_once (review_id, user_id),
  KEY idx_reports_status (status, created_at),
  CONSTRAINT fk_reports_review FOREIGN KEY (review_id) REFERENCES reviews (review_id) ON DELETE CASCADE,
  CONSTRAINT fk_reports_user   FOREIGN KEY (user_id)   REFERENCES users (user_id)     ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fields used by the expense form
ALTER TABLE expenses ADD COLUMN IF NOT EXISTS method VARCHAR(40), ADD COLUMN IF NOT EXISTS city VARCHAR(100), ADD COLUMN IF NOT EXISTS reference VARCHAR(100), ADD COLUMN IF NOT EXISTS notes VARCHAR(500),
  ADD COLUMN IF NOT EXISTS receipt_name VARCHAR(150), ADD COLUMN IF NOT EXISTS receipt_type VARCHAR(100), ADD COLUMN IF NOT EXISTS receipt_data MEDIUMTEXT,
  ADD COLUMN IF NOT EXISTS updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- Supplier form fields
ALTER TABLE suppliers ADD COLUMN IF NOT EXISTS profile LONGTEXT;
-- Both migrations create `suppliers`; make either order end with the columns the app reads.
ALTER TABLE suppliers ADD COLUMN IF NOT EXISTS name VARCHAR(150) NOT NULL DEFAULT '', ADD COLUMN IF NOT EXISTS supplier_name VARCHAR(150) NOT NULL DEFAULT '';
ALTER TABLE suppliers MODIFY supplier_name VARCHAR(150) NOT NULL DEFAULT '';
ALTER TABLE suppliers ADD COLUMN IF NOT EXISTS address VARCHAR(255) NULL;

-- Purchase form fields; cities are stored per item
ALTER TABLE purchases MODIFY service_area_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS expected_date DATE NULL, ADD COLUMN IF NOT EXISTS reference VARCHAR(100), ADD COLUMN IF NOT EXISTS notes VARCHAR(500),
  ADD COLUMN IF NOT EXISTS charges DECIMAL(12,2) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS discount DECIMAL(12,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS status ENUM('Draft','Ordered','Cancelled') NOT NULL DEFAULT 'Ordered', ADD COLUMN IF NOT EXISTS receipts LONGTEXT;
ALTER TABLE purchase_items ADD COLUMN IF NOT EXISTS allocation TEXT;

-- Support page fields
ALTER TABLE complaints ADD COLUMN IF NOT EXISTS priority VARCHAR(10), ADD COLUMN IF NOT EXISTS category VARCHAR(20), ADD COLUMN IF NOT EXISTS is_deleted TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE ticket_messages ADD COLUMN IF NOT EXISTS is_note TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE complaints MODIFY priority VARCHAR(10) NULL;

-- Review removal keeps the row
ALTER TABLE reviews ADD COLUMN IF NOT EXISTS is_deleted TINYINT(1) NOT NULL DEFAULT 0;

-- Support attachments (JSON list of images)
ALTER TABLE ticket_messages ADD COLUMN IF NOT EXISTS attachments MEDIUMTEXT NULL;
