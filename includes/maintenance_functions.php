<?php
/* Maintenance read and management queries. */
require_once __DIR__ . '/db.php';

/** All maintenance blocks belonging to a court owned by the user. */
function get_owner_maintenance(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id
): array {
    $stmt= $conn->prepare(
        "SELECT m.block_start, m.block_end, m.reason
         FROM maintenance m
         JOIN turf t ON m.turf_id = t.turf_id
         WHERE m.turf_id = ?
           AND m.court_no = ?
           AND t.owner_id = ?
         ORDER BY m.block_start"
    );

    $stmt->bind_param('iii', $turf_id, $court_no, $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** Add a maintenance block to a court owned by the user. */
function add_owner_maintenance(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id,
    string $block_start,
    string $block_end,
    string $reason
): bool {
    $stmt= $conn->prepare(
        "INSERT INTO maintenance
        (turf_id, court_no, block_start, block_end, reason)
        SELECT c.turf_id, c.court_no, ?, ?, ?
        FROM court c
        JOIN turf t ON c.turf_id = t.turf_id
        WHERE c.turf_id = ?
          AND c.court_no = ?
          AND t.owner_id = ?"
    );


    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'sssiii',
        $block_start,
        $block_end,
        $reason,
        $turf_id,
        $court_no,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


/** Delete a maintenance block from a court owned by the user. */
function delete_owner_maintenance(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id,
    string $block_start
): bool {
    $stmt= $conn->prepare(
        "DELETE m FROM maintenance m
         JOIN turf t ON m.turf_id = t.turf_id
         WHERE m.turf_id = ?
           AND m.court_no = ?
           AND t.owner_id = ?
           AND m.block_start = ?"
    );


    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'iiis',
        $turf_id,
        $court_no,
        $owner_id,
        $block_start
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}
