<?php
// Current active rider from the existing session, rechecked in the database on every request.
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/session.php';

function current_rider(): ?array
{
    if (!is_logged_in()) return null;
    return db_row(
        "SELECT r.rider_id, r.vehicle_type, r.vehicle_number, r.rider_status, r.service_area_id, s.city_name,
                u.user_id, u.full_name, u.email, u.phone
         FROM users u JOIN riders r ON r.user_id = u.user_id
         LEFT JOIN service_areas s ON s.service_area_id = r.service_area_id
         WHERE u.user_id = ? AND u.role = 'rider' AND u.status = 'active'",
        [$_SESSION['user_id']]
    );
}
