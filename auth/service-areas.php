<?php
/**
 * PAILA — Active service areas ("Deliver to" locations).
 * Guest-safe, same pattern as auth/nav-counts.php: this is public catalog
 * data, not per-user data, so no login required to read it.
 */
require_once __DIR__ . '/../config/db.php';
header('Content-Type: application/json');

try {
    $areas = db_all("SELECT service_area_id AS id, city_name AS name
                     FROM service_areas WHERE status = 'active' ORDER BY service_area_id ASC");
    echo json_encode(['ok' => true, 'areas' => $areas]);
} catch (Throwable $e) {
    db_log('service-areas', $e);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Service areas are temporarily unavailable.', 'kind' => db_error_kind($e), 'areas' => []]);
}
