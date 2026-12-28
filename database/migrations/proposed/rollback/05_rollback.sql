-- PROPOSED, NOT EXECUTED. Needs your authorization. Target: paila_newtest only.
-- Rollback of 05: restores area status from the 00b backup. Added cities and zero-stock rows are left in place.
USE paila_newtest;

UPDATE service_areas s JOIN bak_20261228_service_areas b ON b.service_area_id = s.service_area_id SET s.status = b.status;
