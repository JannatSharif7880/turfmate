<?php
/*
 * Database connection for TurfMate.
 * Every file that needs the database loads this with:
 *     require_once __DIR__ . '/db.php';        (from inside includes/)
 *     require_once __DIR__ . '/includes/db.php';  (from a page in the main folder)
 * and then uses the variable $conn.
 */

// XAMPP's default login: user "root" with no password.
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'turfmate';

// Turn SQL mistakes into clear error messages instead of silent failures.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
    $conn->set_charset('utf8mb4');   // so names in any language are stored correctly
} catch (mysqli_sql_exception $ex) {
    http_response_code(500);
    exit('Could not connect to the database. Check that MySQL is running in XAMPP '
       . 'and that the turfmate database has been imported.');
}
