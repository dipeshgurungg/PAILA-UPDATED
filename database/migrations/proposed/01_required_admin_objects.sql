-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- REQUIRED. Admin-operations objects. Each statement is skipped when the object already exists.
-- Same definitions as 2026_12_safe_schema_sync.php (that script reads config/db.php = paila_db: do not run it).
USE paila_newtest;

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
