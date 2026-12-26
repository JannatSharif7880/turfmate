<?php
//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth_functions.php';
require_once __DIR__ . '/includes/turf_functions.php';

//get the logged-in user's ID.
$user_id= $_SESSION['user_id'] ?? null;

//check if the user is logged in.
if ($user_id===null) {
    header('Location: login.php');
    exit;
}

//only allow deletion through a POST request.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: my_turfs.php');
    exit;
}

//get the selected turf ID.
$turf_id= isset($_POST['turf_id']) ? (int)$_POST['turf_id'] : 0;

//check if a valid turf ID was provided.
if ($turf_id<= 0) {
    $_SESSION['turf_error']= 'Invalid turf selected.';
    header('Location: my_turfs.php');
    exit;
}

//check the CSRF token.
if (!csrf_ok()) {
    $_SESSION['turf_error']= 'Invalid request. Please try again.';
    header('Location: my_turfs.php');
    exit;
}

//check whether this turf belongs to the logged-in owner.
$turf= get_owner_turf($conn, $turf_id, $user_id);
if ($turf===null) {
    $_SESSION['turf_error']= 'You are not allowed to delete this turf.';
    header('Location: my_turfs.php');
    exit;
}


//delete the turf.
try {
    $success= delete_owner_turf($conn, $turf_id, $user_id);

    if ($success) {
        header('Location: my_turfs.php');
        exit;
    }

    $_SESSION['turf_error']= 'Could not delete this turf. Please try again.';
}
catch (mysqli_sql_exception $e) {
    $_SESSION['turf_error']= 'This turf cannot be deleted because it may have existing bookings or other database restrictions.';
}

header('Location: my_turfs.php');
exit;
