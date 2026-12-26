<?php
/* Turf read and management queries. */
require_once __DIR__ . '/db.php';

/** One turf with its rating, or null if it does not exist. */
function get_turf_details(mysqli $conn, int $turf_id): ?array {
    $stmt= $conn->prepare(
        "SELECT t.turf_id, t.turf_name, COALESCE(t.road, '') AS road,
                t.area, t.city, t.advance_pct, t.photo,
                t.has_parking, t.has_floodlights, t.has_changing_rooms,
                t.has_cafe, t.has_prayer_room,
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
    $stmt= $conn->prepare(
        'SELECT court_no, sport, capacity
         FROM court
         WHERE turf_id = ?
         ORDER BY court_no'
    );

    $stmt->bind_param('i', $turf_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** Price bands of one court, weekdays first. */
function get_court_pricing(mysqli $conn, int $turf_id, int $court_no): array {
    $stmt= $conn->prepare(
        "SELECT day_type, band_start, band_end, rate
         FROM court_pricing
         WHERE turf_id = ? AND court_no = ?
         ORDER BY FIELD(day_type, 'WEEKDAY', 'WEEKEND'), band_start"
    );

    $stmt->bind_param('ii', $turf_id, $court_no);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** All turfs belonging to one owner. */
function get_owner_turfs(mysqli $conn, int $owner_id): array {
    $stmt= $conn->prepare(
        "SELECT turf_id, turf_name, road, area, city,
                advance_pct, photo
         FROM turf
         WHERE owner_id = ?
         ORDER BY turf_name"
    );

    $stmt->bind_param('i', $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** One turf belonging to a particular owner. */
function get_owner_turf(mysqli $conn, int $turf_id, int $owner_id): ?array {
    $stmt= $conn->prepare(
        "SELECT *
         FROM turf
         WHERE turf_id = ? AND owner_id = ?"
    );

    $stmt->bind_param('ii', $turf_id, $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_assoc() ?: null;
}


/** Upload a turf photo and return its relative path. */
function upload_turf_photo(array $photo, ?string &$error = null): ?string {
    if (!isset($photo['error']) || $photo['error']===UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($photo['error']!==UPLOAD_ERR_OK) {
        $error= 'There was a problem uploading the photo.';
        return null;
    }

    if (!isset($photo['tmp_name']) || !is_uploaded_file($photo['tmp_name'])) {
        $error= 'Invalid photo upload.';
        return null;
    }

    $file_size= filesize($photo['tmp_name']);
    if ($file_size===false || $file_size> 5000000) {
        $error= 'Photo size must be 5 MB or less.';
        return null;
    }

    $image_info= getimagesize($photo['tmp_name']);
    if ($image_info===false) {
        $error= 'Please upload a valid image.';
        return null;
    }

    
    $extension= '';

    if ($image_info[2]===IMAGETYPE_JPEG) {
        $extension= 'jpg';
    }
    elseif ($image_info[2]===IMAGETYPE_PNG) {
        $extension= 'png';
    }
    elseif ($image_info[2]===IMAGETYPE_WEBP) {
        $extension= 'webp';
    }
    else {
        $error= 'Only JPG, PNG and WEBP photos are allowed.';
        return null;
    }

    $upload_folder= dirname(__DIR__) . '/uploads/turfs/';
    if (!is_dir($upload_folder)) {
        if (!mkdir($upload_folder, 0755, true)) {
            $error= 'Could not create the photo upload folder.';
            return null;
        }
    }

    if (!is_writable($upload_folder)) {
        $error= 'The photo upload folder is not writable.';
        return null;
    }

    $photo_name= bin2hex(random_bytes(16)) . '.' . $extension;
    $destination= $upload_folder . $photo_name;

    if (!move_uploaded_file($photo['tmp_name'], $destination)) {
        $error= 'Could not save the uploaded photo.';
        return null;
    }

    return 'uploads/turfs/' . $photo_name;
}


/** Add a new turf for an owner. */
function add_owner_turf(
    mysqli $conn,
    string $turf_name,
    string $road,
    string $area,
    string $city,
    float $advance_pct,
    ?string $photo,
    int $has_parking,
    int $has_floodlights,
    int $has_changing_rooms,
    int $has_cafe,
    int $has_prayer_room,
    int $owner_id
): bool {
    $stmt= $conn->prepare(
        "INSERT INTO turf
        (
            turf_name, road, area, city, advance_pct, photo,
            has_parking, has_floodlights, has_changing_rooms,
            has_cafe, has_prayer_room, owner_id
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'ssssdsiiiiii',
        $turf_name,
        $road,
        $area,
        $city,
        $advance_pct,
        $photo,
        $has_parking,
        $has_floodlights,
        $has_changing_rooms,
        $has_cafe,
        $has_prayer_room,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


/** Update a turf belonging to a particular owner. */
function update_owner_turf(
    mysqli $conn,
    int $turf_id,
    int $owner_id,
    string $turf_name,
    string $road,
    string $area,
    string $city,
    float $advance_pct,
    ?string $photo,
    int $has_parking,
    int $has_floodlights,
    int $has_changing_rooms,
    int $has_cafe,
    int $has_prayer_room
): bool {
    $stmt= $conn->prepare(
        "UPDATE turf
         SET turf_name= ?,
             road= ?,
             area= ?,
             city= ?,
             advance_pct= ?,
             photo= COALESCE(?, photo),
             has_parking= ?,
             has_floodlights= ?,
             has_changing_rooms= ?,
             has_cafe= ?,
             has_prayer_room= ?
         WHERE turf_id= ? AND owner_id= ?"
    );

    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'ssssdsiiiiiii',
        $turf_name,
        $road,
        $area,
        $city,
        $advance_pct,
        $photo,
        $has_parking,
        $has_floodlights,
        $has_changing_rooms,
        $has_cafe,
        $has_prayer_room,
        $turf_id,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


/** Delete a turf belonging to the owner. */
function delete_owner_turf(
    mysqli $conn,
    int $turf_id,
    int $owner_id
): bool {
    $stmt= $conn->prepare(
        "DELETE FROM turf
         WHERE turf_id = ? AND owner_id = ?"
    );

    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param('ii', $turf_id, $owner_id);

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}

<?php
/* Turf read and management queries. */
require_once __DIR__ . '/db.php';

/** One turf with its rating, or null if it does not exist. */
function get_turf_details(mysqli $conn, int $turf_id): ?array {
    $stmt= $conn->prepare(
        "SELECT t.turf_id, t.turf_name, COALESCE(t.road, '') AS road,
                t.area, t.city, t.advance_pct, t.photo,
                t.has_parking, t.has_floodlights, t.has_changing_rooms,
                t.has_cafe, t.has_prayer_room,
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
    $stmt= $conn->prepare(
        'SELECT court_no, sport, capacity
         FROM court
         WHERE turf_id = ?
         ORDER BY court_no'
    );

    $stmt->bind_param('i', $turf_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** Price bands of one court, weekdays first. */
function get_court_pricing(mysqli $conn, int $turf_id, int $court_no): array {
    $stmt= $conn->prepare(
        "SELECT day_type, band_start, band_end, rate
         FROM court_pricing
         WHERE turf_id = ? AND court_no = ?
         ORDER BY FIELD(day_type, 'WEEKDAY', 'WEEKEND'), band_start"
    );

    $stmt->bind_param('ii', $turf_id, $court_no);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** All turfs belonging to one owner. */
function get_owner_turfs(mysqli $conn, int $owner_id): array {
    $stmt= $conn->prepare(
        "SELECT turf_id, turf_name, road, area, city,
                advance_pct, photo
         FROM turf
         WHERE owner_id = ?
         ORDER BY turf_name"
    );

    $stmt->bind_param('i', $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** One turf belonging to a particular owner. */
function get_owner_turf(mysqli $conn, int $turf_id, int $owner_id): ?array {
    $stmt= $conn->prepare(
        "SELECT *
         FROM turf
         WHERE turf_id = ? AND owner_id = ?"
    );

    $stmt->bind_param('ii', $turf_id, $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_assoc() ?: null;
}


/** Upload a turf photo and return its relative path. */
function upload_turf_photo(array $photo, ?string &$error = null): ?string {
    if (!isset($photo['error']) || $photo['error']===UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($photo['error']!==UPLOAD_ERR_OK) {
        $error= 'There was a problem uploading the photo.';
        return null;
    }

    if (
        !isset($photo['tmp_name']) ||
        !is_uploaded_file($photo['tmp_name'])
    ) {
        $error= 'Invalid photo upload.';
        return null;
    }

    $file_size= filesize($photo['tmp_name']);

    if ($file_size===false || $file_size> 5000000) {
        $error= 'Photo size must be 5 MB or less.';
        return null;
    }

    $image_info= getimagesize($photo['tmp_name']);

    if ($image_info===false) {
        $error= 'Please upload a valid image.';
        return null;
    }

    $extension= '';

    if ($image_info[2]===IMAGETYPE_JPEG) {
        $extension= 'jpg';
    }
    elseif ($image_info[2]===IMAGETYPE_PNG) {
        $extension= 'png';
    }
    elseif ($image_info[2]===IMAGETYPE_WEBP) {
        $extension= 'webp';
    }
    else {
        $error= 'Only JPG, PNG and WEBP photos are allowed.';
        return null;
    }

    $upload_folder= dirname(__DIR__) . '/uploads/turfs/';

    if (!is_dir($upload_folder)) {
        if (!mkdir($upload_folder, 0755, true)) {
            $error= 'Could not create the photo upload folder.';
            return null;
        }
    }

    if (!is_writable($upload_folder)) {
        $error= 'The photo upload folder is not writable.';
        return null;
    }

    $photo_name= bin2hex(random_bytes(16)) . '.' . $extension;
    $destination= $upload_folder . $photo_name;

    if (!move_uploaded_file($photo['tmp_name'], $destination)) {
        $error= 'Could not save the uploaded photo.';
        return null;
    }

    return 'uploads/turfs/' . $photo_name;
}


/** Add a new turf for an owner. */
function add_owner_turf(
    mysqli $conn,
    string $turf_name,
    string $road,
    string $area,
    string $city,
    float $advance_pct,
    ?string $photo,
    int $has_parking,
    int $has_floodlights,
    int $has_changing_rooms,
    int $has_cafe,
    int $has_prayer_room,
    int $owner_id
): bool {
    $stmt= $conn->prepare(
        "INSERT INTO turf
        (
            turf_name, road, area, city, advance_pct, photo,
            has_parking, has_floodlights, has_changing_rooms,
            has_cafe, has_prayer_room, owner_id
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'ssssdsiiiiii',
        $turf_name,
        $road,
        $area,
        $city,
        $advance_pct,
        $photo,
        $has_parking,
        $has_floodlights,
        $has_changing_rooms,
        $has_cafe,
        $has_prayer_room,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


/** Update a turf belonging to a particular owner. */
function update_owner_turf(
    mysqli $conn,
    int $turf_id,
    int $owner_id,
    string $turf_name,
    string $road,
    string $area,
    string $city,
    float $advance_pct,
    ?string $photo,
    int $has_parking,
    int $has_floodlights,
    int $has_changing_rooms,
    int $has_cafe,
    int $has_prayer_room
): bool {
    $stmt= $conn->prepare(
        "UPDATE turf
         SET turf_name= ?,
             road= ?,
             area= ?,
             city= ?,
             advance_pct= ?,
             photo= COALESCE(?, photo),
             has_parking= ?,
             has_floodlights= ?,
             has_changing_rooms= ?,
             has_cafe= ?,
             has_prayer_room= ?
         WHERE turf_id= ? AND owner_id= ?"
    );

    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'ssssdsiiiiiii',
        $turf_name,
        $road,
        $area,
        $city,
        $advance_pct,
        $photo,
        $has_parking,
        $has_floodlights,
        $has_changing_rooms,
        $has_cafe,
        $has_prayer_room,
        $turf_id,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


/** Delete a turf belonging to the owner. */
function delete_owner_turf(
    mysqli $conn,
    int $turf_id,
    int $owner_id
): bool {
    $stmt= $conn->prepare(
        "DELETE FROM turf
         WHERE turf_id = ? AND owner_id = ?"
    );

    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param('ii', $turf_id, $owner_id);

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}

<?php
/* Turf read and management queries. */
require_once __DIR__ . '/db.php';

/** One turf with its rating, or null if it does not exist. */
function get_turf_details(mysqli $conn, int $turf_id): ?array {
    $stmt= $conn->prepare(
        "SELECT t.turf_id, t.turf_name, COALESCE(t.road, '') AS road,
                t.area, t.city, t.advance_pct, t.photo,
                t.has_parking, t.has_floodlights, t.has_changing_rooms,
                t.has_cafe, t.has_prayer_room,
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
    $stmt= $conn->prepare(
        'SELECT court_no, sport, capacity
         FROM court
         WHERE turf_id = ?
         ORDER BY court_no'
    );

    $stmt->bind_param('i', $turf_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** Price bands of one court, weekdays first. */
function get_court_pricing(mysqli $conn, int $turf_id, int $court_no): array {

    $stmt= $conn->prepare(
        "SELECT day_type, band_start, band_end, rate
         FROM court_pricing
         WHERE turf_id = ? AND court_no = ?
         ORDER BY FIELD(day_type, 'WEEKDAY', 'WEEKEND'), band_start"
    );

    $stmt->bind_param('ii', $turf_id, $court_no);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** All turfs belonging to one owner. */
function get_owner_turfs(mysqli $conn, int $owner_id): array {

    $stmt= $conn->prepare(
        "SELECT turf_id, turf_name, road, area, city,
                advance_pct, photo
         FROM turf
         WHERE owner_id = ?
         ORDER BY turf_name"
    );

    $stmt->bind_param('i', $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}


/** One turf belonging to a particular owner. */
function get_owner_turf(mysqli $conn, int $turf_id, int $owner_id): ?array {
    $stmt= $conn->prepare(
        "SELECT *
         FROM turf
         WHERE turf_id = ? AND owner_id = ?"
    );

    $stmt->bind_param('ii', $turf_id, $owner_id);
    $stmt->execute();

    return $stmt->get_result()->fetch_assoc() ?: null;
}


/** Upload a turf photo and return its relative path. */
function upload_turf_photo(array $photo, ?string &$error = null): ?string {
    if ($photo['error']===UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($photo['error']!==UPLOAD_ERR_OK) {
        $error = 'There was a problem uploading the photo.';
        return null;
    }

    if ($photo['size']> 5000000) {
        $error= 'Photo size must be 5 MB or less.';
        return null;
    }

    
    $image_info= getimagesize($photo['tmp_name']);
    if ($image_info===false) {
        $error= 'Please upload a valid image.';
        return null;
    }

    
    $extension= '';
    if ($image_info[2]===IMAGETYPE_JPEG) {
        $extension= 'jpg';
    }
    
    elseif ($image_info[2]===IMAGETYPE_PNG) {
        $extension= 'png';
    }
    
    elseif ($image_info[2]===IMAGETYPE_WEBP) {
        $extension= 'webp';
    }
        
    else {
        $error= 'Only JPG, PNG and WEBP photos are allowed.';
        return null;
    }

    $upload_folder= dirname(__DIR__) . '/uploads/turfs/';

    if (!is_dir($upload_folder)) {
        mkdir($upload_folder, 0755, true);
    }

    $photo_name= bin2hex(random_bytes(16)) . '.' . $extension;
    $destination= $upload_folder . $photo_name;

    if (!move_uploaded_file($photo['tmp_name'], $destination)) {
        $error= 'Could not save the uploaded photo.';
        return null;
    }

    return 'uploads/turfs/'. $photo_name;
}



/** Add a new turf for an owner. */
function add_owner_turf(
    mysqli $conn,
    string $turf_name,
    string $road,
    string $area,
    string $city,
    float $advance_pct,
    ?string $photo,
    int $has_parking,
    int $has_floodlights,
    int $has_changing_rooms,
    int $has_cafe,
    int $has_prayer_room,
    int $owner_id
): bool {

    $stmt = $conn->prepare(
        "INSERT INTO turf
        (
            turf_name, road, area, city, advance_pct, photo,
            has_parking, has_floodlights, has_changing_rooms,
            has_cafe, has_prayer_room, owner_id
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    if ($stmt === false) {
        return false;
    }

    $stmt->bind_param(
        'ssssdsiiiiii',
        $turf_name,
        $road,
        $area,
        $city,
        $advance_pct,
        $photo,
        $has_parking,
        $has_floodlights,
        $has_changing_rooms,
        $has_cafe,
        $has_prayer_room,
        $owner_id
    );

    $success = $stmt->execute();
    $stmt->close();

    return $success;
}

/** Update a turf belonging to a particular owner. */
function update_owner_turf(
    mysqli $conn,
    int $turf_id,
    int $owner_id,
    string $turf_name,
    string $road,
    string $area,
    string $city,
    float $advance_pct,
    ?string $photo,
    int $has_parking,
    int $has_floodlights,
    int $has_changing_rooms,
    int $has_cafe,
    int $has_prayer_room
): bool {

    $stmt = $conn->prepare(
        "UPDATE turf
         SET turf_name= ?,
             road= ?,
             area= ?,
             city= ?,
             advance_pct= ?,
             photo= COALESCE(?, photo),
             has_parking= ?,
             has_floodlights= ?,
             has_changing_rooms= ?,
             has_cafe= ?,
             has_prayer_room= ?
         WHERE turf_id= ? AND owner_id= ?"
    );

    
    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param(
        'ssssdsiiiiiii',
        $turf_name,
        $road,
        $area,
        $city,
        $advance_pct,
        $photo,
        $has_parking,
        $has_floodlights,
        $has_changing_rooms,
        $has_cafe,
        $has_prayer_room,
        $turf_id,
        $owner_id
    );

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}



/** Delete a turf belonging to the owner. */
function delete_owner_turf(
    mysqli $conn,
    int $turf_id,
    int $owner_id
): bool {
    $stmt= $conn->prepare(
        "DELETE FROM turf
         WHERE turf_id= ? AND owner_id= ?"
    );

    if ($stmt===false) {
        return false;
    }

    $stmt->bind_param('ii', $turf_id, $owner_id);

    $success= $stmt->execute();
    $stmt->close();

    return $success;
}


