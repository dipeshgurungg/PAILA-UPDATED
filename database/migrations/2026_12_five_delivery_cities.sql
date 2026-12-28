UPDATE service_areas SET status='inactive' WHERE city_name IN ('Lalitpur','Bhaktapur');
INSERT INTO service_areas(city_name,status) VALUES('Kathmandu','active'),('Pokhara','active'),('Butwal','active'),('Chitwan','active'),('Biratnagar','active') ON DUPLICATE KEY UPDATE status='active';
INSERT IGNORE INTO variant_location_stock(variant_id,service_area_id,stock_quantity) SELECT v.variant_id,s.service_area_id,0 FROM product_variants v JOIN service_areas s ON s.city_name IN ('Chitwan','Biratnagar');
