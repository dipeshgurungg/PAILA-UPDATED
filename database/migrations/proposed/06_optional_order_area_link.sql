-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- OPTIONAL. Run only after 00 shows these are missing. Needs: 01. Old orders need a service area before a rider can be assigned.
USE paila_newtest;

UPDATE orders o JOIN addresses a ON a.address_id = o.address_id SET o.service_area_id = a.service_area_id WHERE o.service_area_id IS NULL;
ALTER TABLE orders ADD CONSTRAINT fk_orders_service_area FOREIGN KEY IF NOT EXISTS (service_area_id) REFERENCES service_areas(service_area_id) ON DELETE RESTRICT;
CREATE INDEX IF NOT EXISTS idx_orders_service_area_status ON orders(service_area_id, order_status, placed_at);
