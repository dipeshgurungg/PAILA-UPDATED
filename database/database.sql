-- ═══════════════════════════════════════════════════════════════════
-- PAILA — Complete MySQL Database Schema
-- Authoritative schema: client-provided design + auth-required additions
--
-- ADDITIONS made to the client-provided `users` table (auth needs only):
--   phone                    — supports "Email or Phone" login
--   google_id                — Google OAuth account linking
--   profile_image             — user avatar
--   remember_token / _expires — "Remember me" persistent login
--   reset_token / _expires    — Forgot Password flow
--   last_login                — security/audit tracking
-- No other tables were changed, renamed, or removed.
-- ═══════════════════════════════════════════════════════════════════

CREATE DATABASE IF NOT EXISTS paila_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE paila_db;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS complaints;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS cart_items;
DROP TABLE IF EXISTS carts;
DROP TABLE IF EXISTS wishlist_items;
DROP TABLE IF EXISTS wishlists;
DROP TABLE IF EXISTS variant_location_stock;
DROP TABLE IF EXISTS product_specifications;
DROP TABLE IF EXISTS product_images;
DROP TABLE IF EXISTS product_size_options;
DROP TABLE IF EXISTS product_variants;
DROP TABLE IF EXISTS coupons;
DROP TABLE IF EXISTS riders;
DROP TABLE IF EXISTS service_areas;
DROP TABLE IF EXISTS addresses;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ─────────────────────────────────────────────
-- USERS  (core authentication table — extended)
-- ─────────────────────────────────────────────
CREATE TABLE users (
    user_id                 INT UNSIGNED     AUTO_INCREMENT PRIMARY KEY,
    full_name               VARCHAR(100)     NOT NULL,
    email                   VARCHAR(150)     NOT NULL UNIQUE,
    phone                   VARCHAR(30)      NULL UNIQUE,           -- AUTH ADDITION
    password_hash           VARCHAR(255)     NOT NULL,
    role                    ENUM('customer','admin','rider') NOT NULL DEFAULT 'customer',
    status                  ENUM('active','inactive')        NOT NULL DEFAULT 'active',
    google_id               VARCHAR(255)     NULL UNIQUE,           -- AUTH ADDITION
    profile_image           VARCHAR(500)     NULL,                  -- AUTH ADDITION
    remember_token          VARCHAR(64)      NULL,                  -- AUTH ADDITION
    remember_token_expires  DATETIME         NULL,                  -- AUTH ADDITION
    reset_token             VARCHAR(64)      NULL,                  -- AUTH ADDITION
    reset_token_expires     DATETIME         NULL,                  -- AUTH ADDITION
    last_login              DATETIME         NULL,                  -- AUTH ADDITION
    date_joined              DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- SERVICE AREAS  (client schema — unchanged)
-- ─────────────────────────────────────────────
CREATE TABLE service_areas (
    service_area_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    city_name       VARCHAR(100) NOT NULL UNIQUE,
    status          ENUM('active','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- ADDRESSES  (client schema — unchanged)
-- ─────────────────────────────────────────────
CREATE TABLE addresses (
    address_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NOT NULL,
    service_area_id  INT UNSIGNED NULL,            -- CHANGED: nullable — dashboard address form doesn't collect a city dropdown yet
    label            VARCHAR(50)  DEFAULT 'Home',
    recipient_name   VARCHAR(100) NULL,             -- ADDED: delivery contact name
    recipient_phone  VARCHAR(30)  NULL,              -- ADDED: delivery contact phone
    street_address   VARCHAR(255) NOT NULL,
    city             VARCHAR(100) NOT NULL,
    zip              VARCHAR(20)  NULL,              -- ADDED: postal/zip code
    latitude         DECIMAL(10,7) NULL,             -- CHANGED: nullable — no map-pin UI wired up yet
    longitude        DECIMAL(10,7) NULL,             -- CHANGED: nullable
    is_default       BOOLEAN      NOT NULL DEFAULT FALSE,
    FOREIGN KEY (user_id)         REFERENCES users(user_id)             ON DELETE CASCADE,
    FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- CATEGORIES  (client schema — unchanged)
-- ─────────────────────────────────────────────
CREATE TABLE categories (
    category_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(100) NOT NULL UNIQUE,
    description   TEXT,
    image_url     VARCHAR(500),
    is_active     BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- PRODUCTS  (client schema — unchanged)
-- ─────────────────────────────────────────────
CREATE TABLE products (
    product_id          INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    category_id         INT UNSIGNED  NOT NULL,
    product_name        VARCHAR(200)  NOT NULL,
    description         TEXT,
    price               DECIMAL(10,2) NOT NULL,
    discount_percentage DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    is_active           BOOLEAN       NOT NULL DEFAULT TRUE,
    created_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE product_variants (
    variant_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id     INT UNSIGNED NOT NULL,
    color_name     VARCHAR(50),
    color_code     VARCHAR(20),
    stock_quantity INT UNSIGNED NOT NULL DEFAULT 20,
    sku            VARCHAR(100) UNIQUE,
    is_active      BOOLEAN      NOT NULL DEFAULT TRUE,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE product_size_options (
    size_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    size_value VARCHAR(20)  NOT NULL,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    UNIQUE (product_id, size_value)
) ENGINE=InnoDB;

CREATE TABLE product_images (
    image_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    variant_id    INT UNSIGNED NOT NULL,
    image_url     VARCHAR(500) NOT NULL,
    is_primary    BOOLEAN      NOT NULL DEFAULT FALSE,
    display_order INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (variant_id) REFERENCES product_variants(variant_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE product_specifications (
    spec_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id    INT UNSIGNED NOT NULL,
    spec_label    VARCHAR(100) NOT NULL,
    spec_value    VARCHAR(255) NOT NULL,
    display_order INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Stock per color variant + location. Size is not a stock dimension (yet) —
-- all sizes of a variant share this row. Extend later with a size_id column
-- + composite PK if per-size stock is ever needed.
CREATE TABLE variant_location_stock (
    variant_id      INT UNSIGNED NOT NULL,
    service_area_id INT UNSIGNED NOT NULL,
    stock_quantity  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (variant_id, service_area_id),
    FOREIGN KEY (variant_id)      REFERENCES product_variants(variant_id) ON DELETE CASCADE,
    FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- WISHLISTS / CARTS  (client schema — unchanged)
-- ─────────────────────────────────────────────
CREATE TABLE wishlists (
    wishlist_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL UNIQUE,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE wishlist_items (
    wishlist_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wishlist_id      INT UNSIGNED NOT NULL,
    product_id       INT UNSIGNED NOT NULL,
    added_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (wishlist_id) REFERENCES wishlists(wishlist_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id)  REFERENCES products(product_id)  ON DELETE CASCADE,
    UNIQUE (wishlist_id, product_id)
) ENGINE=InnoDB;

CREATE TABLE carts (
    cart_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL UNIQUE,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE cart_items (
    cart_item_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cart_id      INT UNSIGNED NOT NULL,
    variant_id   INT UNSIGNED NOT NULL,
    size_id      INT UNSIGNED NULL,
    quantity     INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (cart_id)    REFERENCES carts(cart_id)                    ON DELETE CASCADE,
    FOREIGN KEY (variant_id) REFERENCES product_variants(variant_id)      ON DELETE RESTRICT,
    FOREIGN KEY (size_id)    REFERENCES product_size_options(size_id)     ON DELETE SET NULL
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- COUPONS  (client schema — unchanged)
-- ─────────────────────────────────────────────
CREATE TABLE coupons (
    coupon_id            INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    coupon_code          VARCHAR(50)   NOT NULL UNIQUE,
    discount_type        ENUM('percentage','fixed') NOT NULL,
    discount_value       DECIMAL(10,2) NOT NULL,
    minimum_order_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    maximum_discount     DECIMAL(10,2) NULL,
    expiry_date          DATETIME      NULL,
    is_active            BOOLEAN       NOT NULL DEFAULT TRUE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- RIDERS  (client schema — unchanged)
-- ─────────────────────────────────────────────
CREATE TABLE riders (
    rider_id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id           INT UNSIGNED NOT NULL UNIQUE,
    service_area_id   INT UNSIGNED NOT NULL,
    phone             VARCHAR(30),
    vehicle_type      VARCHAR(50),
    vehicle_number    VARCHAR(50),
    current_latitude  DECIMAL(10,7) NULL,
    current_longitude DECIMAL(10,7) NULL,
    rider_status      ENUM('available','busy') NOT NULL DEFAULT 'available',
    FOREIGN KEY (user_id)         REFERENCES users(user_id)                  ON DELETE CASCADE,
    FOREIGN KEY (service_area_id) REFERENCES service_areas(service_area_id)  ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- ORDERS / PAYMENTS  (client schema — unchanged)
-- ─────────────────────────────────────────────
CREATE TABLE orders (
    order_id                  INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    user_id                   INT UNSIGNED  NOT NULL,
    address_id                INT UNSIGNED  NOT NULL,
    rider_id                  INT UNSIGNED  NULL,
    coupon_id                 INT UNSIGNED  NULL,
    subtotal                  DECIMAL(10,2) NOT NULL,
    automatic_discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    coupon_discount_amount    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    delivery_fee              DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount              DECIMAL(10,2) NOT NULL,
    payment_method            ENUM('cod','esewa') NOT NULL DEFAULT 'cod',
    order_status ENUM('placed','assigned','accepted','out_for_delivery','delivered','cancelled')
                              NOT NULL DEFAULT 'placed',
    cancellation_reason       VARCHAR(255)  NULL,
    placed_at                 DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    assigned_at               DATETIME      NULL,
    accepted_at                DATETIME      NULL,
    out_for_delivery_at       DATETIME      NULL,
    delivered_at              DATETIME      NULL,
    cancelled_at               DATETIME      NULL,
    FOREIGN KEY (user_id)    REFERENCES users(user_id)       ON DELETE RESTRICT,
    FOREIGN KEY (address_id) REFERENCES addresses(address_id) ON DELETE RESTRICT,
    FOREIGN KEY (rider_id)   REFERENCES riders(rider_id)     ON DELETE SET NULL,
    FOREIGN KEY (coupon_id)  REFERENCES coupons(coupon_id)   ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE order_items (
    order_item_id       INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    order_id             INT UNSIGNED  NOT NULL,
    variant_id           INT UNSIGNED  NOT NULL,
    size_id              INT UNSIGNED  NULL,
    product_name         VARCHAR(200)  NOT NULL,
    color_name           VARCHAR(50)   NULL,
    size_value            VARCHAR(20)   NULL,
    quantity             INT UNSIGNED  NOT NULL,
    unit_price            DECIMAL(10,2) NOT NULL,
    discount_percentage   DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    subtotal              DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (order_id)   REFERENCES orders(order_id)                  ON DELETE CASCADE,
    FOREIGN KEY (variant_id) REFERENCES product_variants(variant_id)      ON DELETE RESTRICT,
    FOREIGN KEY (size_id)    REFERENCES product_size_options(size_id)     ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE payments (
    payment_id     INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    order_id       INT UNSIGNED  NOT NULL UNIQUE,
    payment_method ENUM('cod','esewa')                              NOT NULL,
    payment_status ENUM('pending','paid','failed','refunded')       NOT NULL DEFAULT 'pending',
    amount         DECIMAL(10,2) NOT NULL,
    transaction_id VARCHAR(150)  NULL,
    paid_at        DATETIME      NULL,
    created_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- COMPLAINTS  (ADDED — needed for the "Complaints & Support"
-- customer dashboard section. Not in the original client schema.)
-- ─────────────────────────────────────────────
CREATE TABLE complaints (
    complaint_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    order_id     INT UNSIGNED NULL,
    issue        VARCHAR(255) NOT NULL,
    details      TEXT NULL,
    status       ENUM('open','progress','resolved','closed') NOT NULL DEFAULT 'open',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id)  REFERENCES users(user_id)   ON DELETE CASCADE,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ─────────────────────────────────────────────
-- INDEXES  (client schema — unchanged)
-- ─────────────────────────────────────────────
CREATE INDEX idx_products_category   ON products(category_id);
CREATE INDEX idx_variants_product    ON product_variants(product_id);
CREATE INDEX idx_images_variant      ON product_images(variant_id);
CREATE INDEX idx_addresses_user      ON addresses(user_id);
CREATE INDEX idx_riders_area_status  ON riders(service_area_id, rider_status);
CREATE INDEX idx_orders_user         ON orders(user_id);
CREATE INDEX idx_orders_status       ON orders(order_status);
CREATE INDEX idx_orders_rider        ON orders(rider_id);
CREATE INDEX idx_orders_date         ON orders(placed_at);
CREATE INDEX idx_complaints_user     ON complaints(user_id);

-- ─────────────────────────────────────────────
-- SEED DATA  (client schema — unchanged)
-- ─────────────────────────────────────────────
INSERT INTO service_areas (city_name) VALUES
    ('Pokhara'),('Kathmandu'),('Lalitpur'),('Bhaktapur'),('Butwal');

INSERT INTO categories (category_name, description) VALUES
    ('Footwear',  'Shoes, sandals and other footwear products.'),
    ('Bags',      'Backpacks, handbags and everyday bags.'),
    ('Travel',    'Travel bags, luggage and travel essentials.'),
    ('Tech',      'Technology products and accessories.'),
    ('Furniture', 'Furniture and home furnishing products.'),
    ('Books',     'Books and reading materials.');

INSERT INTO coupons
    (coupon_code, discount_type, discount_value, minimum_order_amount, maximum_discount, is_active)
VALUES
    ('PAILA10','percentage',10.00,2000.00,1000.00,TRUE);

-- End of PAILA database schema.

-- ─────────────────────────────────────────────
-- SEED DATA — homepage demo products
-- Extracted from index.html's 81 product cards (21 unique products,
-- deduped by name+image). Category assignment is a best-fit guess
-- for these placeholder Webflow products, not real catalog data.
--
-- categories and service_areas are NOT re-seeded here — the client
-- schema above already inserts both (line ~337 categories, in the
-- same order used below, so category_id 1..6 still lines up; line
-- ~334 service_areas: Pokhara(1), Kathmandu(2), Lalitpur(3),
-- Bhaktapur(4), Butwal(5)). variant_location_stock below uses those
-- 5 real ids — the "5 locations" are whichever cities end up in that
-- table when the real list is finalized, not a fixed name mapping.
-- ─────────────────────────────────────────────
INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (1, 4, 'AirPods Max', 'High-fidelity audio with active noise cancellation.', 549.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (1, 1, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (1, 'assets/images/products/electronics/airpod-max.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (2, 4, 'Wireless Earbuds, IPX8', 'Organic Cotton, fairtrade certified', 11500.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (2, 2, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (2, 'assets/images/banners/banner-product-1.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (3, 4, 'Instax Mini 9', 'Selfie mode and selfie mirror, Macro mode', 99.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (3, 3, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (3, 'assets/images/products/electronics/instax-mini-9.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (4, 2, 'Base Camp Duffel M', 'Table with air purifier, stained veneer/black', 159.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (4, 4, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (4, 'assets/images/products/accessories/base-camp-duffel.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (5, 2, 'Tot e Medium', 'Canvas, full grain leather', 239.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (5, 5, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (5, 'assets/images/products/accessories/tote-medium.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (6, 4, 'HomePod mini', 'Table with air purifier, stained veneer/black', 239.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (6, 6, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (6, 'assets/images/products/electronics/headphone.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (7, 4, 'HomePod mini', 'Table with air purifier, stained veneer/black', 239.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (7, 7, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (7, 'assets/images/products/fashion/tomford-watch.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (8, 4, 'Gaming Headphone', 'Table with air purifier, stained veneer/black', 239.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (8, 8, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (8, 'assets/images/products/electronics/headphone.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (9, 4, 'Tomford Watch', 'Table with air purifier, stained veneer/black', 39.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (9, 9, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (9, 'assets/images/products/fashion/tomford-watch.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (10, 3, 'Cabin', 'Table with air purifier, stained veneer/black', 239.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (10, 10, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (10, 'assets/images/misc/cabin.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (11, 3, 'Pendleton Water Bottle', 'Stainless steel, Food safe, Hand wash', 89.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (11, 11, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (11, 'assets/images/products/accessories/pendleton-water-bottle.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (12, 2, 'Laptop sleeve MacBook', 'Organic Cotton, fairtrade certified', 59.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (12, 12, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (12, 'assets/images/products/accessories/laptop-sleeve.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (13, 2, 'Flower Laptop Sleeve', '15 in. x 10 in. -Flap top closure', 39.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (13, 13, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (13, 'assets/images/products/accessories/laptop-sleeve-flower.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (14, 3, 'Supreme Water Bottle', 'Table with air purifier, stained veneer/black', 19.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (14, 14, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (14, 'assets/images/products/accessories/water-pot.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (15, 2, 'Laptop sleeve MacBook', 'Organic Cotton, fairtrade certified', 59.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (15, 15, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (15, 'assets/images/products/accessories/laptop-sleeve-macbook.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (16, 4, 'Macbook pro 13"', '256, 8 core GPU, 8 GB', 1099.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (16, 16, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (16, 'assets/images/products/electronics/macbook-13.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (17, 4, 'HomePod mini', '5 Colors Available', 59.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (17, 17, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (17, 'assets/images/products/electronics/homepad-mini.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (18, 4, 'Ipad Mini', 'Table with air purifier, stained veneer/black', 539.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (18, 18, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (18, 'assets/images/products/electronics/ipad-mini.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (19, 4, 'Instax Mini 11', 'Selfie mode and selfie mirror, Macro mode', 89.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (19, 19, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (19, 'assets/images/products/electronics/instax-mini-11.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (20, 4, 'Hand Watch', 'Citizen 650M, W-69g', 59.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (20, 20, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (20, 'assets/images/products/fashion/watch.png', TRUE, 1);

INSERT IGNORE INTO products (product_id, category_id, product_name, description, price) VALUES (21, 1, 'adidas Sneakers', 'x Sean Wotherspoon Superstar sneakers', 159.00);
INSERT IGNORE INTO product_variants (variant_id, product_id, color_name, stock_quantity) VALUES (21, 21, NULL, 20);
INSERT IGNORE INTO product_images (variant_id, image_url, is_primary, display_order) VALUES (21, 'assets/images/products/fashion/adidas-sneakers.png', TRUE, 1);

-- Default stock: 20 per variant across all 5 locations (matches 'All 5
-- locations' admin default). service_area_id 1..5 = insert order above.
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (1, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (1, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (1, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (1, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (1, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (2, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (2, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (2, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (2, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (2, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (3, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (3, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (3, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (3, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (3, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (4, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (4, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (4, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (4, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (4, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (5, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (5, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (5, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (5, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (5, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (6, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (6, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (6, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (6, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (6, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (7, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (7, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (7, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (7, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (7, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (8, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (8, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (8, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (8, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (8, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (9, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (9, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (9, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (9, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (9, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (10, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (10, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (10, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (10, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (10, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (11, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (11, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (11, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (11, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (11, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (12, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (12, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (12, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (12, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (12, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (13, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (13, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (13, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (13, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (13, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (14, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (14, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (14, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (14, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (14, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (15, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (15, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (15, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (15, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (15, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (16, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (16, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (16, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (16, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (16, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (17, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (17, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (17, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (17, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (17, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (18, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (18, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (18, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (18, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (18, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (19, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (19, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (19, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (19, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (19, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (20, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (20, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (20, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (20, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (20, 5, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (21, 1, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (21, 2, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (21, 3, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (21, 4, 20);
INSERT IGNORE INTO variant_location_stock (variant_id, service_area_id, stock_quantity) VALUES (21, 5, 20);
