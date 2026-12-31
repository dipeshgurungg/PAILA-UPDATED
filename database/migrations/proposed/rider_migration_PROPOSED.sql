-- PAILA Rider migration, revision 3. PROPOSED, NOT EXECUTED. Target: paila_db.
-- Built from the structure-only export; the live schema is NOT verified. Run paila_db_preflight_read_only.sql first.
-- Take a full mysqldump of paila_db before running. Additive only: no drop, enum change or data change.
-- IF NOT EXISTS skips an object that already exists, even with a different shape.
USE paila_db;


ALTER TABLE riders
  ADD COLUMN IF NOT EXISTS date_of_birth DATE NULL,
  ADD COLUMN IF NOT EXISTS address VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS licence_number VARCHAR(50) NULL,
  ADD COLUMN IF NOT EXISTS vehicle_model VARCHAR(80) NULL,
  ADD COLUMN IF NOT EXISTS insurance_expiry DATE NULL,
  ADD COLUMN IF NOT EXISTS notifications_enabled TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS location_updated_at DATETIME NULL;

-- Fixed store per delivery city. Stays NULL until you confirm the real location.
ALTER TABLE service_areas
  ADD COLUMN IF NOT EXISTS pickup_address VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS pickup_latitude DECIMAL(10,7) NULL,
  ADD COLUMN IF NOT EXISTS pickup_longitude DECIMAL(10,7) NULL;

ALTER TABLE complaints
  ADD COLUMN IF NOT EXISTS rider_read_at DATETIME NULL;

-- Online time; a rider is online while a row has ended_at NULL.
CREATE TABLE IF NOT EXISTS rider_online_sessions (
  session_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  rider_id   INT UNSIGNED NOT NULL,
  started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at   DATETIME NULL,
  KEY idx_rider_started (rider_id, started_at),
  CONSTRAINT fk_ros_rider FOREIGN KEY (rider_id) REFERENCES riders (rider_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- History that survives after orders.rider_id is cleared on reject or cancel.
CREATE TABLE IF NOT EXISTS rider_delivery_events (
  event_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id   INT UNSIGNED NOT NULL,
  rider_id   INT UNSIGNED NOT NULL,
  event      ENUM('assigned','accepted','rejected','picked_up','delivered','cancelled','failed','returned','issue') NOT NULL,
  actor_user_id INT UNSIGNED NULL,   -- who did it: rider or admin
  reason     VARCHAR(255) NULL,
  details    VARCHAR(500) NULL,
  photo      VARCHAR(80) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rider_created (rider_id, created_at),
  KEY idx_order (order_id),
  CONSTRAINT fk_rde_actor FOREIGN KEY (actor_user_id) REFERENCES users (user_id) ON DELETE SET NULL,
  CONSTRAINT fk_rde_order FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
  CONSTRAINT fk_rde_rider FOREIGN KEY (rider_id) REFERENCES riders (rider_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS rider_notifications (
  notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  rider_id   INT UNSIGNED NOT NULL,
  title      VARCHAR(180) NOT NULL,
  body       VARCHAR(500) NULL,
  order_id   INT UNSIGNED NULL,
  complaint_id INT UNSIGNED NULL,
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  is_cleared TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rider_list (rider_id, is_cleared, created_at),
  CONSTRAINT fk_rn_rider FOREIGN KEY (rider_id) REFERENCES riders (rider_id) ON DELETE CASCADE,
  CONSTRAINT fk_rn_order FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
  CONSTRAINT fk_rn_complaint FOREIGN KEY (complaint_id) REFERENCES complaints (complaint_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
