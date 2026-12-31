-- Deletes Lalitpur/Bhaktapur only if nothing refers to them. Back up paila_db first.
USE paila_db;
DELETE FROM service_areas
WHERE city_name IN ('Lalitpur','Bhaktapur') AND status = 'inactive'
  AND service_area_id NOT IN (SELECT service_area_id FROM addresses WHERE service_area_id IS NOT NULL)
  AND service_area_id NOT IN (SELECT service_area_id FROM orders WHERE service_area_id IS NOT NULL)
  AND service_area_id NOT IN (SELECT service_area_id FROM riders WHERE service_area_id IS NOT NULL)
  AND service_area_id NOT IN (SELECT service_area_id FROM expenses WHERE service_area_id IS NOT NULL)
  AND service_area_id NOT IN (SELECT service_area_id FROM purchases WHERE service_area_id IS NOT NULL)
  AND service_area_id NOT IN (SELECT service_area_id FROM report_history WHERE service_area_id IS NOT NULL)
  AND service_area_id NOT IN (SELECT service_area_id FROM stock_movements WHERE service_area_id IS NOT NULL)
  AND service_area_id NOT IN (SELECT service_area_id FROM variant_location_stock);
SELECT * FROM service_areas;
