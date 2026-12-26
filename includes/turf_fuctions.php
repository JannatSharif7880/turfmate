<?php
/* Turf read queries used by view_turf.php. */
require_once __DIR__ . '/db.php';

/** One turf with its rating, or null if it does not exist. */
function get_turf_details(mysqli $conn, int $turf_id): ?array {
    $stmt = $conn->prepare(
        "SELECT t.turf_id, t.turf_name, COALESCE(t.road, '') AS road, t.area, t.city,
                t.has_parking, t.has_floodlights, t.has_changing_rooms, t.has_cafe, t.has_prayer_room,
                IF(v.rating_count > 0, v.avg_rating, NULL) AS avg_rating,
                COALESCE(v.rating_count, 0) AS rating_count
         FROM turf t
         LEFT JOIN v_turf_avg_rating v ON v.turf_id = t.turf_id
         WHERE t.turf_id = ?"
    );
    $stmt->bind_param('i', $turf_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/** All courts of a turf. */
function get_turf_courts(mysqli $conn, int $turf_id): array {
    $stmt = $conn->prepare('SELECT court_no, sport, capacity FROM court WHERE turf_id = ? ORDER BY court_no');
    $stmt->bind_param('i', $turf_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Price bands of one court, weekdays first. */
function get_court_pricing(mysqli $conn, int $turf_id, int $court_no): array {
    $stmt = $conn->prepare(
        "SELECT day_type, band_start, band_end, rate FROM court_pricing
         WHERE turf_id = ? AND court_no = ?
         ORDER BY FIELD(day_type, 'WEEKDAY', 'WEEKEND'), band_start"
    );
    $stmt->bind_param('ii', $turf_id, $court_no);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
