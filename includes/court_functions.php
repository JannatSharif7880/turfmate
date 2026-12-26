<?php
/* Court read and management queries. */
require_once __DIR__ . '/db.php';

/** All courts belonging to a turf owned by the user. */
function get_owner_courts(mysqli $conn, int $turf_id, int $owner_id): array {
    $stmt= $conn->prepare(
        "SELECT c.court_no, c.sport, c.capacity
         FROM court c
         JOIN turf t ON c.turf_id = t.turf_id
         WHERE c.turf_id = ? AND t.owner_id = ?
         ORDER BY c.court_no"
    );

    $stmt->bind_param('ii', $turf_id, $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** One court belonging to a turf owned by the user. */
function get_owner_court(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id
): ?array {

    $stmt= $conn->prepare(
        "SELECT c.court_no, c.sport, c.capacity
         FROM court c
         JOIN turf t ON c.turf_id = t.turf_id
         WHERE c.turf_id = ?
           AND c.court_no = ?
           AND t.owner_id = ?"
    );

    $stmt->bind_param('iii', $turf_id, $court_no, $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_assoc() ?: null;
}


/** Add a court to a turf owned by the user. */
function add_owner_court(
    mysqli $conn,
    int $turf_id,
    int $owner_id,
    int $court_no,
    string $sport,
    int $capacity
): bool {

    $stmt= $conn->prepare(
        "INSERT INTO court (turf_id, court_no, sport, capacity)
         SELECT turf_id, ?, ?, ?
         FROM turf
         WHERE turf_id = ? AND owner_id = ?"
    );


    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'isiii',
        $court_no,
        $sport,
        $capacity,
        $turf_id,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


/** Update a court belonging to the user. */
function update_owner_court(
    mysqli $conn,
    int $turf_id,
    int $owner_id,
    int $court_no,
    string $sport,
    int $capacity
): bool {

    $stmt= $conn->prepare(
        "UPDATE court c
         JOIN turf t ON c.turf_id = t.turf_id
         SET c.sport = ?, c.capacity = ?
         WHERE c.turf_id = ?
           AND c.court_no = ?
           AND t.owner_id = ?"
    );


    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'siiii',
        $sport,
        $capacity,
        $turf_id,
        $court_no,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


/** Delete a court belonging to the user. */
function delete_owner_court(
    mysqli $conn,
    int $turf_id,
    int $owner_id,
    int $court_no
): bool {

    $stmt= $conn->prepare(
        "DELETE c FROM court c
         JOIN turf t ON c.turf_id = t.turf_id
         WHERE c.turf_id = ?
           AND c.court_no = ?
           AND t.owner_id = ?"
    );


    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param('iii', $turf_id, $court_no, $owner_id);

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}
