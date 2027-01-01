-- PAILA historical one-time admin-operations migration.
-- Do NOT use this file to synchronize an already-running database: its
-- unconditional ALTER/CREATE statements can fail when changes already exist.
-- Use database/migrations/2026_12_safe_schema_sync.php instead; it audits
-- every required object and adds only what is missing without dropping data.

ALTER TABLE categories
  ADD COLUMN IF NOT EXISTS slug VARCHAR(120) NULL UNIQUE AFTER category_name,
  ADD COLUMN IF NOT EXISTS display_order INT UNSIGNED NOT NULL DEFAULT 0 AFTER image_url;

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS service_area_id INT UNSIGNED NULL AFTER address_id,
  ADD COLUMN IF NOT EXISTS stock_restored TINYINT(1) NOT NULL DEFAULT 0 AFTER cancellation_reason,
  ADD FOREIGN KEY IF NOT EXISTS fk_orders_service_area (service_area_id) REFERENCES service_areas(service_area_id) ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS stock_movements (
  stock_movement_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  variant_id INT UNSIGNED NOT NULL,
  service_area_id INT UNSIGNED NOT NULL,
  quantity_change INT NOT NULL,
  previous_quantity INT UNSIGNED NOT NULL,
  new_quantity INT UNSIGNED NOT NULL,
  reason ENUM('adjustment','order_placed','order_cancelled','initial') NOT NULL,
  order_id INT UNSIGNED NULL,
  admin_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_stock_movement_variant_area (variant_id, service_area_id, created_at),
  CONSTRAINT fk_stock_movement_variant FOREIGN KEY (variant_id) REFERENCES product_variants(variant_id) ON DELETE RESTRICT,
  CONSTRAINT fk_stock_movement_area FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id) ON DELETE RESTRICT,
  CONSTRAINT fk_stock_movement_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE SET NULL,
  CONSTRAINT fk_stock_movement_admin FOREIGN KEY (admin_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_activity_logs (
  activity_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_user_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  entity_type VARCHAR(80) NOT NULL,
  entity_id INT UNSIGNED NULL,
  details VARCHAR(1000) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_activity_created (created_at),
  INDEX idx_activity_entity (entity_type, entity_id),
  CONSTRAINT fk_activity_admin FOREIGN KEY (admin_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_notifications (
  notification_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_user_id INT UNSIGNED NULL,
  notification_type VARCHAR(50) NOT NULL,
  title VARCHAR(180) NOT NULL,
  body VARCHAR(500) NULL,
  entity_type VARCHAR(80) NULL,
  entity_id INT UNSIGNED NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notification_read (is_read, created_at),
  CONSTRAINT fk_notification_admin FOREIGN KEY (admin_user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS report_history (
  report_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  generated_by INT UNSIGNED NOT NULL,
  report_type VARCHAR(60) NOT NULL,
  date_from DATE NULL,
  date_to DATE NULL,
  service_area_id INT UNSIGNED NULL,
  format ENUM('csv','xls') NOT NULL,
  file_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(500) NOT NULL,
  file_size BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_report_created (created_at),
  CONSTRAINT fk_report_admin FOREIGN KEY (generated_by) REFERENCES users(user_id) ON DELETE RESTRICT,
  CONSTRAINT fk_report_area FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS app_settings (
  setting_key VARCHAR(100) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_setting_admin FOREIGN KEY (updated_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO app_settings (setting_key, setting_value) VALUES ('low_stock_threshold', '5')
ON DUPLICATE KEY UPDATE setting_value = setting_value;

CREATE INDEX IF NOT EXISTS idx_orders_service_area_status ON orders(service_area_id, order_status, placed_at);
