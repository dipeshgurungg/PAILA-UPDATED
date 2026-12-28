-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- Backup copies of the tables that later files change. Stops with an error if a copy already exists. Take a full mysqldump as well.
USE paila_newtest;

CREATE TABLE bak_20261228_orders LIKE orders;
INSERT INTO bak_20261228_orders SELECT * FROM orders;
CREATE TABLE bak_20261228_payments LIKE payments;
INSERT INTO bak_20261228_payments SELECT * FROM payments;
CREATE TABLE bak_20261228_addresses LIKE addresses;
INSERT INTO bak_20261228_addresses SELECT * FROM addresses;
CREATE TABLE bak_20261228_service_areas LIKE service_areas;
INSERT INTO bak_20261228_service_areas SELECT * FROM service_areas;
CREATE TABLE bak_20261228_variant_location_stock LIKE variant_location_stock;
INSERT INTO bak_20261228_variant_location_stock SELECT * FROM variant_location_stock;
