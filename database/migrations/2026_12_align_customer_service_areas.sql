-- PAILA customer delivery cities requested for the mobile shopping experience.
-- This keeps the existing five service_area_id values intact, so all
-- variant_location_stock rows and historical orders remain connected.
-- Review before running in production if your real service area list differs.
UPDATE service_areas SET city_name = CASE service_area_id
  WHEN 1 THEN 'Kathmandu'
  WHEN 2 THEN 'Pokhara'
  WHEN 3 THEN 'Butwal'
  WHEN 4 THEN 'Chitwan'
  WHEN 5 THEN 'Biratnagar'
  ELSE city_name END
WHERE service_area_id BETWEEN 1 AND 5;
