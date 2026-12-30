<?php
// Delivery ratings, and the rider details the customer dashboard shows.
require_once __DIR__ . '/db.php';

/** Creates the table on first use, so no manual migration is needed. */
function paila_ensure_rider_ratings(): void {
    db_exec('CREATE TABLE IF NOT EXISTS rider_ratings (
        order_id   INT UNSIGNED NOT NULL PRIMARY KEY,
        rider_id   INT UNSIGNED NOT NULL,
        rating     TINYINT UNSIGNED NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_rider (rider_id),
        FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
        FOREIGN KEY (rider_id) REFERENCES riders (rider_id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
}

/** order_id => rider shown to this customer: name, photo, average rating, whether this delivery is rated. */
function paila_order_riders(int $userId): array {
    paila_ensure_rider_ratings();
    $out = [];
    foreach (db_all('SELECT o.order_id, u.full_name, u.profile_image,
            (SELECT ROUND(AVG(x.rating), 1) FROM rider_ratings x WHERE x.rider_id = r.rider_id) AS average,
            EXISTS (SELECT 1 FROM rider_ratings y WHERE y.order_id = o.order_id) AS rated
        FROM orders o JOIN riders r ON r.rider_id = o.rider_id JOIN users u ON u.user_id = r.user_id
        WHERE o.user_id = ?', [$userId]) as $r) {
        $out[$r['order_id']] = ['name' => $r['full_name'], 'image' => $r['profile_image'],
            'rating' => $r['average'] === null ? null : (float) $r['average'], 'rated' => (bool) $r['rated']];
    }
    return $out;
}
