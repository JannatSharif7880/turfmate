<?php
/* Pricing read and management queries. */
require_once __DIR__ . '/db.php';


/** All pricing rules belonging to a court owned by the user. */
function get_owner_pricing(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id
): array {
    $stmt= $conn->prepare(
        "SELECT p.day_type, p.band_start, p.band_end, p.rate
         FROM court_pricing p
         JOIN turf t ON p.turf_id= t.turf_id
         WHERE p.turf_id= ?
           AND p.court_no= ?
           AND t.owner_id= ?
         ORDER BY FIELD(p.day_type, 'WEEKDAY', 'WEEKEND'),
                  p.band_start"
    );

    $stmt->bind_param('iii', $turf_id, $court_no, $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** Check whether a pricing period overlaps another period. */
function pricing_period_exists(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id,
    string $day_type,
    string $band_start,
    string $band_end
): bool {
    $stmt= $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM court_pricing p
         JOIN turf t ON p.turf_id= t.turf_id
         WHERE p.turf_id= ?
           AND p.court_no= ?
           AND t.owner_id= ?
           AND p.day_type= ?
           AND p.band_start< ?
           AND p.band_end> ?"
    );

    $stmt->bind_param(
        'iiisss',
        $turf_id,
        $court_no,
        $owner_id,
        $day_type,
        $band_end,
        $band_start
    );

    $stmt->execute();
    $result= $stmt->get_result()->fetch_assoc();

    return (int)$result['total']> 0;
}


/** Add a pricing rule to a court owned by the user. */
function add_owner_pricing(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id,
    string $day_type,
    string $band_start,
    string $band_end,
    float $rate
): bool {
    $stmt= $conn->prepare(
        "INSERT INTO court_pricing
        (turf_id, court_no, day_type, band_start, band_end, rate)
        SELECT c.turf_id, c.court_no, ?, ?, ?, ?
        FROM court c
        JOIN turf t ON c.turf_id= t.turf_id
        WHERE c.turf_id= ?
          AND c.court_no= ?
          AND t.owner_id= ?"
    );

    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'sssdiii',
        $day_type,
        $band_start,
        $band_end,
        $rate,
        $turf_id,
        $court_no,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


/** Delete a pricing rule from a court owned by the user. */
function delete_owner_pricing(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id,
    string $day_type,
    string $band_start
): bool {
    $stmt= $conn->prepare(
        "DELETE p FROM court_pricing p
         JOIN turf t ON p.turf_id= t.turf_id
         WHERE p.turf_id= ?
           AND p.court_no= ?
           AND t.owner_id= ?
           AND p.day_type= ?
           AND p.band_start= ?"
    );

    
    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'iiiss',
        $turf_id,
        $court_no,
        $owner_id,
        $day_type,
        $band_start
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}
<?php
/* Pricing read and management queries. */
require_once __DIR__ . '/db.php';


/** All pricing rules belonging to a court owned by the user. */
function get_owner_pricing(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id
): array {
    $stmt= $conn->prepare(
        "SELECT p.day_type, p.band_start, p.band_end, p.rate
         FROM court_pricing p
         JOIN turf t ON p.turf_id = t.turf_id
         WHERE p.turf_id = ?
           AND p.court_no = ?
           AND t.owner_id = ?
         ORDER BY FIELD(p.day_type, 'WEEKDAY', 'WEEKEND'),
                  p.band_start"
    );


    $stmt->bind_param('iii', $turf_id, $court_no, $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** Check whether a pricing period overlaps another period. */
function pricing_period_exists(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id,
    string $day_type,
    string $band_start,
    string $band_end
): bool {
    $stmt= $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM court_pricing p
         JOIN turf t ON p.turf_id= t.turf_id
         WHERE p.turf_id= ?
           AND p.court_no= ?
           AND t.owner_id= ?
           AND p.day_type= ?
           AND p.band_start< ?
           AND p.band_end> ?"
    );


    $stmt->bind_param(
        'iiisss',
        $turf_id,
        $court_no,
        $owner_id,
        $day_type,
        $band_end,
        $band_start
    );

    $stmt->execute();
    $result= $stmt->get_result()->fetch_assoc();

    return (int)$result['total']> 0;
}


/** Add a pricing rule to a court owned by the user. */
function add_owner_pricing(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id,
    string $day_type,
    string $band_start,
    string $band_end,
    float $rate
): bool {
    $stmt= $conn->prepare(
        "INSERT INTO court_pricing
        (turf_id, court_no, day_type, band_start, band_end, rate)
        SELECT c.turf_id, c.court_no, ?, ?, ?, ?
        FROM court c
        JOIN turf t ON c.turf_id= t.turf_id
        WHERE c.turf_id= ?
          AND c.court_no= ?
          AND t.owner_id= ?"
    );


    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'sss d iii',
        $day_type,
        $band_start,
        $band_end,
        $rate,
        $turf_id,
        $court_no,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


/** Delete a pricing rule from a court owned by the user. */
function delete_owner_pricing(
    mysqli $conn,
    int $turf_id,
    int $court_no,
    int $owner_id,
    string $day_type,
    string $band_start
): bool {
    $stmt= $conn->prepare(
        "DELETE p FROM court_pricing p
         JOIN turf t ON p.turf_id = t.turf_id
         WHERE p.turf_id = ?
           AND p.court_no = ?
           AND t.owner_id = ?
           AND p.day_type = ?
           AND p.band_start = ?"
    );


    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'iiiss',
        $turf_id,
        $court_no,
        $owner_id,
        $day_type,
        $band_start
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}

