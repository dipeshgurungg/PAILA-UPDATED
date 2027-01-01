-- PAILA admin business data extension. Apply once after the core schema,
-- admin-operations and reviews/reports migrations.
-- No demo rows or integration credentials are inserted here.
CREATE TABLE IF NOT EXISTS suppliers (
  supplier_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  supplier_name VARCHAR(150) NOT NULL,
  contact_name VARCHAR(100) NULL,
  phone VARCHAR(30) NULL,
  alternate_phone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  street_address VARCHAR(200) NULL,
  city VARCHAR(100) NULL,
  district VARCHAR(100) NULL,
  province VARCHAR(100) NULL,
  postal_code VARCHAR(20) NULL,
  pan_number VARCHAR(50) NULL,
  registration_number VARCHAR(80) NULL,
  vat_number VARCHAR(50) NULL,
  registered_on DATE NULL,
  payment_terms VARCHAR(100) NOT NULL DEFAULT 'Due on receipt',
  service_notes VARCHAR(1000) NULL,
  quality_remarks VARCHAR(1000) NULL,
  internal_notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_suppliers_active_name (is_active, supplier_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS supplier_categories (
  supplier_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (supplier_id, category_id),
  CONSTRAINT fk_supplier_category_supplier FOREIGN KEY (supplier_id)
    REFERENCES suppliers(supplier_id) ON DELETE CASCADE,
  CONSTRAINT fk_supplier_category_category FOREIGN KEY (category_id)
    REFERENCES categories(category_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS supplier_purchases (
  purchase_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT UNSIGNED NOT NULL,
  service_area_id INT UNSIGNED NOT NULL,
  purchase_date DATE NOT NULL,
  expected_date DATE NULL,
  supplier_reference VARCHAR(100) NULL,
  terms_snapshot VARCHAR(100) NOT NULL,
  status ENUM('draft','ordered','partially_received','received','cancelled') NOT NULL DEFAULT 'ordered',
  shipping_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  notes VARCHAR(1000) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_supplier_purchase_date (purchase_date),
  INDEX idx_supplier_purchase_status (status, expected_date),
  CONSTRAINT fk_supplier_purchase_supplier FOREIGN KEY (supplier_id)
    REFERENCES suppliers(supplier_id) ON DELETE RESTRICT,
  CONSTRAINT fk_supplier_purchase_area FOREIGN KEY (service_area_id)
    REFERENCES service_areas(service_area_id) ON DELETE RESTRICT,
  CONSTRAINT fk_supplier_purchase_admin FOREIGN KEY (created_by)
    REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT chk_supplier_purchase_charges CHECK (shipping_cost >= 0 AND discount_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS supplier_purchase_items (
  purchase_item_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_id BIGINT UNSIGNED NOT NULL,
  variant_id INT UNSIGNED NOT NULL,
  quantity_ordered INT UNSIGNED NOT NULL,
  quantity_received INT UNSIGNED NOT NULL DEFAULT 0,
  unit_cost DECIMAL(12,2) NOT NULL,
  INDEX idx_supplier_purchase_item (purchase_id),
  CONSTRAINT fk_supplier_purchase_item_purchase FOREIGN KEY (purchase_id)
    REFERENCES supplier_purchases(purchase_id) ON DELETE CASCADE,
  CONSTRAINT fk_supplier_purchase_item_variant FOREIGN KEY (variant_id)
    REFERENCES product_variants(variant_id) ON DELETE RESTRICT,
  CONSTRAINT chk_supplier_purchase_item_qty CHECK (quantity_ordered > 0 AND quantity_received <= quantity_ordered),
  CONSTRAINT chk_supplier_purchase_item_cost CHECK (unit_cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS supplier_purchase_receipts (
  receipt_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_id BIGINT UNSIGNED NOT NULL,
  received_by INT UNSIGNED NULL,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  notes VARCHAR(500) NULL,
  INDEX idx_supplier_receipt_purchase (purchase_id, received_at),
  CONSTRAINT fk_supplier_receipt_purchase FOREIGN KEY (purchase_id)
    REFERENCES supplier_purchases(purchase_id) ON DELETE RESTRICT,
  CONSTRAINT fk_supplier_receipt_admin FOREIGN KEY (received_by)
    REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS supplier_purchase_receipt_items (
  receipt_id BIGINT UNSIGNED NOT NULL,
  purchase_item_id BIGINT UNSIGNED NOT NULL,
  quantity_received INT UNSIGNED NOT NULL,
  PRIMARY KEY (receipt_id, purchase_item_id),
  CONSTRAINT fk_supplier_receipt_line_receipt FOREIGN KEY (receipt_id)
    REFERENCES supplier_purchase_receipts(receipt_id) ON DELETE CASCADE,
  CONSTRAINT fk_supplier_receipt_line_item FOREIGN KEY (purchase_item_id)
    REFERENCES supplier_purchase_items(purchase_item_id) ON DELETE RESTRICT,
  CONSTRAINT chk_supplier_receipt_line_qty CHECK (quantity_received > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS supplier_purchase_payments (
  supplier_payment_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_id BIGINT UNSIGNED NOT NULL,
  payment_date DATE NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  payment_method VARCHAR(50) NOT NULL,
  reference VARCHAR(100) NULL,
  notes VARCHAR(500) NULL,
  recorded_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_supplier_payment_purchase (purchase_id, payment_date),
  CONSTRAINT fk_supplier_payment_purchase FOREIGN KEY (purchase_id)
    REFERENCES supplier_purchases(purchase_id) ON DELETE RESTRICT,
  CONSTRAINT fk_supplier_payment_admin FOREIGN KEY (recorded_by)
    REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT chk_supplier_payment_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_expenses (
  expense_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT UNSIGNED NULL,
  service_area_id INT UNSIGNED NULL,
  expense_date DATE NOT NULL,
  category VARCHAR(80) NOT NULL,
  description VARCHAR(500) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  payment_method VARCHAR(50) NOT NULL,
  reference VARCHAR(100) NULL,
  notes VARCHAR(1000) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_admin_expenses_date (expense_date),
  INDEX idx_admin_expenses_supplier (supplier_id),
  CONSTRAINT fk_admin_expense_supplier FOREIGN KEY (supplier_id)
    REFERENCES suppliers(supplier_id) ON DELETE SET NULL,
  CONSTRAINT fk_admin_expense_admin FOREIGN KEY (created_by)
    REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT chk_admin_expense_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_system_settings (
  settings_id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
  store_name VARCHAR(60) NOT NULL DEFAULT 'PAILA',
  support_phone VARCHAR(30) NULL,
  max_active_deliveries_per_rider SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  reviews_enabled TINYINT(1) NOT NULL DEFAULT 1,
  reviews_auto_approve TINYINT(1) NOT NULL DEFAULT 0,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_admin_system_settings_singleton CHECK (settings_id = 1),
  CONSTRAINT fk_admin_system_settings_admin FOREIGN KEY (updated_by)
    REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_notification_preferences (
  admin_user_id INT UNSIGNED PRIMARY KEY,
  in_app_enabled TINYINT(1) NOT NULL DEFAULT 1,
  notify_orders TINYINT(1) NOT NULL DEFAULT 1,
  notify_tickets TINYINT(1) NOT NULL DEFAULT 1,
  notify_reviews TINYINT(1) NOT NULL DEFAULT 1,
  notify_low_stock TINYINT(1) NOT NULL DEFAULT 1,
  notify_out_of_stock TINYINT(1) NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_admin_notification_preferences_admin FOREIGN KEY (admin_user_id)
    REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_blocked_keywords (
  keyword_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  keyword VARCHAR(80) NOT NULL UNIQUE,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_review_keyword_admin FOREIGN KEY (created_by)
    REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_admin_notes (
  note_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_user_id INT UNSIGNED NOT NULL,
  admin_user_id INT UNSIGNED NULL,
  note_text VARCHAR(2000) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_customer_admin_notes (customer_user_id, created_at),
  CONSTRAINT fk_customer_admin_note_customer FOREIGN KEY (customer_user_id)
    REFERENCES users(user_id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_admin_note_admin FOREIGN KEY (admin_user_id)
    REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS complaint_messages (
  message_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  complaint_id INT UNSIGNED NOT NULL,
  admin_user_id INT UNSIGNED NULL,
  is_internal TINYINT(1) NOT NULL DEFAULT 0,
  message_text TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_complaint_messages (complaint_id, created_at),
  CONSTRAINT fk_complaint_message_complaint FOREIGN KEY (complaint_id)
    REFERENCES complaints(complaint_id) ON DELETE CASCADE,
  CONSTRAINT fk_complaint_message_admin FOREIGN KEY (admin_user_id)
    REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_deals (
  deal_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL UNIQUE,
  category_id INT UNSIGNED NOT NULL,
  discount_type ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
  discount_value DECIMAL(10,2) NOT NULL,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  show_on_homepage TINYINT(1) NOT NULL DEFAULT 0,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_product_deals_active (is_enabled, starts_at, ends_at),
  CONSTRAINT fk_product_deal_product FOREIGN KEY (product_id)
    REFERENCES products(product_id) ON DELETE CASCADE,
  CONSTRAINT fk_product_deal_category FOREIGN KEY (category_id)
    REFERENCES categories(category_id) ON DELETE RESTRICT,
  CONSTRAINT fk_product_deal_creator FOREIGN KEY (created_by)
    REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT fk_product_deal_updater FOREIGN KEY (updated_by)
    REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT chk_product_deal_value CHECK (discount_value > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE complaints
  ADD COLUMN IF NOT EXISTS support_category VARCHAR(80) NOT NULL DEFAULT 'General',
  ADD COLUMN IF NOT EXISTS priority VARCHAR(10) NULL;
ALTER TABLE complaints MODIFY priority VARCHAR(10) NULL;

CREATE TABLE IF NOT EXISTS stock_movements (stock_movement_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,variant_id INT UNSIGNED NOT NULL,service_area_id INT UNSIGNED NOT NULL,quantity_change INT NOT NULL,previous_quantity INT UNSIGNED NOT NULL,new_quantity INT UNSIGNED NOT NULL,reason ENUM('adjustment','order_placed','order_cancelled','initial') NOT NULL,order_id INT UNSIGNED NULL,admin_user_id INT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX idx_stock_movement_variant_area (variant_id,service_area_id,created_at),FOREIGN KEY (variant_id) REFERENCES product_variants(variant_id) ON DELETE RESTRICT,FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id) ON DELETE RESTRICT,FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE SET NULL,FOREIGN KEY (admin_user_id) REFERENCES users(user_id) ON DELETE SET NULL) ENGINE=InnoDB;

ALTER TABLE stock_movements
  MODIFY reason ENUM('adjustment','order_placed','order_cancelled','initial','purchase_received') NOT NULL;

ALTER TABLE payments
  ADD COLUMN IF NOT EXISTS refund_due_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS refunded_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS refund_reference VARCHAR(150) NULL;

-- Upgrade the initial admin-business migration if it was already applied.
ALTER TABLE suppliers
  ADD COLUMN IF NOT EXISTS address VARCHAR(500) NULL,
  ADD COLUMN IF NOT EXISTS alternate_phone VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS street_address VARCHAR(200) NULL,
  ADD COLUMN IF NOT EXISTS city VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS district VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS province VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS postal_code VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS pan_number VARCHAR(50) NULL,
  ADD COLUMN IF NOT EXISTS registration_number VARCHAR(80) NULL,
  ADD COLUMN IF NOT EXISTS vat_number VARCHAR(50) NULL,
  ADD COLUMN IF NOT EXISTS registered_on DATE NULL,
  ADD COLUMN IF NOT EXISTS payment_terms VARCHAR(100) NOT NULL DEFAULT 'Due on receipt',
  ADD COLUMN IF NOT EXISTS service_notes VARCHAR(1000) NULL,
  ADD COLUMN IF NOT EXISTS quality_remarks VARCHAR(1000) NULL,
  ADD COLUMN IF NOT EXISTS internal_notes TEXT NULL;

-- Both migrations create `suppliers`; make either order end with the columns the app reads.
ALTER TABLE suppliers ADD COLUMN IF NOT EXISTS name VARCHAR(150) NOT NULL DEFAULT '', ADD COLUMN IF NOT EXISTS supplier_name VARCHAR(150) NOT NULL DEFAULT '';
ALTER TABLE suppliers MODIFY supplier_name VARCHAR(150) NOT NULL DEFAULT '';

UPDATE suppliers SET street_address=address WHERE street_address IS NULL AND address IS NOT NULL;

ALTER TABLE admin_expenses
  ADD COLUMN IF NOT EXISTS service_area_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS payment_method VARCHAR(50) NOT NULL DEFAULT 'Cash',
  ADD COLUMN IF NOT EXISTS reference VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS notes VARCHAR(1000) NULL,
  ADD COLUMN IF NOT EXISTS updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE admin_expenses
  ADD FOREIGN KEY IF NOT EXISTS fk_admin_expense_area (service_area_id)
    REFERENCES service_areas(service_area_id) ON DELETE SET NULL;
