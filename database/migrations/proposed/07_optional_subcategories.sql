-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- Subcategories: the Admin Categories page and the category pages both read this table. Before it exists,
-- Admin shows the storefront's lists (read from app/data/categories/*.json) and cannot save subcategory changes.
-- Safe to re-run. Depends on 01. Rollback: rollback/07_rollback.sql
USE paila_newtest;

CREATE TABLE IF NOT EXISTS subcategories (
  subcategory_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id    INT UNSIGNED NOT NULL,
  name           VARCHAR(100) NOT NULL,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  display_order  INT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_subcategory_name (category_id, name),
  CONSTRAINT fk_subcategory_category FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE products
  ADD COLUMN IF NOT EXISTS subcategory_id INT UNSIGNED NULL,
  ADD INDEX IF NOT EXISTS idx_products_subcategory (subcategory_id);

-- The lists the storefront shows today (app/data/categories/*.json).
INSERT IGNORE INTO subcategories (category_id, name, display_order)
SELECT c.category_id, v.n, v.o FROM categories c JOIN (
  SELECT 'Tech' cn, 'Laptops' n, 1 o
  UNION ALL
  SELECT 'Tech' cn, 'Tablets' n, 2 o
  UNION ALL
  SELECT 'Tech' cn, 'Audio' n, 3 o
  UNION ALL
  SELECT 'Tech' cn, 'Smart Devices' n, 4 o
  UNION ALL
  SELECT 'Footwear' cn, 'Sneakers' n, 1 o
  UNION ALL
  SELECT 'Footwear' cn, 'Sports Shoes' n, 2 o
  UNION ALL
  SELECT 'Footwear' cn, 'Formal Shoes' n, 3 o
  UNION ALL
  SELECT 'Footwear' cn, 'Sandals' n, 4 o
  UNION ALL
  SELECT 'Footwear' cn, 'Boots' n, 5 o
  UNION ALL
  SELECT 'Footwear' cn, 'Slippers' n, 6 o
  UNION ALL
  SELECT 'Bags' cn, 'Handbags' n, 1 o
  UNION ALL
  SELECT 'Bags' cn, 'Totes' n, 2 o
  UNION ALL
  SELECT 'Bags' cn, 'Duffels' n, 3 o
  UNION ALL
  SELECT 'Bags' cn, 'Backpacks' n, 4 o
  UNION ALL
  SELECT 'Bags' cn, 'Laptop Sleeves' n, 5 o
  UNION ALL
  SELECT 'Travel' cn, 'Duffels' n, 1 o
  UNION ALL
  SELECT 'Travel' cn, 'Bottles' n, 2 o
  UNION ALL
  SELECT 'Travel' cn, 'Cameras' n, 3 o
  UNION ALL
  SELECT 'Travel' cn, 'Accessories' n, 4 o
  UNION ALL
  SELECT 'Books' cn, 'Fiction' n, 1 o
  UNION ALL
  SELECT 'Books' cn, 'Non-Fiction' n, 2 o
  UNION ALL
  SELECT 'Books' cn, 'Kids' n, 3 o
  UNION ALL
  SELECT 'Books' cn, 'Academic' n, 4 o
  UNION ALL
  SELECT 'Furniture' cn, 'Sofas' n, 1 o
  UNION ALL
  SELECT 'Furniture' cn, 'Chairs' n, 2 o
  UNION ALL
  SELECT 'Furniture' cn, 'Living Room' n, 3 o
) v ON v.cn = c.category_name;
