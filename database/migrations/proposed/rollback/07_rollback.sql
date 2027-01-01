-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- Rollback of 07. Products keep working; Admin and the category pages go back to the JSON lists.
USE paila_newtest;

ALTER TABLE products DROP INDEX IF EXISTS idx_products_subcategory, DROP COLUMN IF EXISTS subcategory_id;
DROP TABLE IF EXISTS subcategories;
