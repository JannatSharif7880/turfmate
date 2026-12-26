<?php
$page_title= 'Edit Court';
$active_page= 'my_turfs';

//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth_functions.php';
require_once __DIR__ . '/includes/turf_functions.php';
require_once __DIR__ . '/includes/court_functions.php';

//get the logged-in user's ID and selected court details.
$user_id= $_SESSION['user_id'] ?? null;
$turf_id= isset($_GET['turf_id']) ? (int)$_GET['turf_id'] : 0;
$court_no= isset($_GET['court_no']) ? (int)$_GET['court_no'] : 0;

$error= '';

//check if the user is logged in.
if ($user_id===null) {
    header('Location: login.php');
    exit;
}

//check if valid IDs were provided.
if ($turf_id<= 0 || $court_no<= 0) {
    header('Location: my_turfs.php');
    exit;
}

//check whether this turf belongs to the logged-in owner.
$turf= get_owner_turf($conn, $turf_id, $user_id);
if ($turf===null) {
    header('Location: my_turfs.php');
    exit;
}

//get the selected court.
$court= get_owner_court($conn, $turf_id, $court_no, $user_id);
if ($court===null) {
    header('Location: manage_courts.php?id=' . $turf_id);
    exit;
}

//handle form submission.
if ($_SERVER['REQUEST_METHOD']==='POST') {
    //check the CSRF token.
    if (!csrf_ok()) {
        $error= 'Invalid form request. Please try again.';
    }

    else {
        $sport= trim($_POST['sport'] ?? '');
        $capacity= trim($_POST['capacity'] ?? '');

        //check the submitted values.
        if (
            $sport==='' ||
            strlen($sport)> 30 ||
            $capacity==='' ||
            !ctype_digit($capacity) ||
            (int)$capacity<= 0
        ) {
            $error= 'Please enter a valid sport and capacity.';
        }

        else {
            try {
                $success= update_owner_court(
                    $conn,
                    $turf_id,
                    $user_id,
                    $court_no,
                    $sport,
                    (int)$capacity
                );

                if ($success) {
                    header('Location: manage_courts.php?id=' . $turf_id);
                    exit;
                }

                $error= 'Could not update the court. Please try again.';
            }
            catch (mysqli_sql_exception $e) {
                $error= 'Could not update the court. Please try again.';
            }
        }

        //show the submitted values again if an error occurs.
        $court['sport']= $sport;
        $court['capacity']= $capacity;
    }
}


include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h2>Edit Court</h2>

    <p>
        Turf:
        <strong><?= htmlspecialchars($turf['turf_name']) ?></strong>
    </p>

    <p>
        Court Number:
        <strong><?= (int)$court['court_no'] ?></strong>
    </p>

    <?php if ($error!==''): ?>
        <p><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="POST" action="">
        <input
            type="hidden"
            name="csrf"
            value="<?= htmlspecialchars(csrf_token()) ?>"
        >

        <div class="form-group">
            <label for="sport">Sport</label>
            <input
                type="text"
                id="sport"
                name="sport"
                maxlength="30"
                value="<?= htmlspecialchars($court['sport']) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="capacity">Player Capacity</label>
            <input
                type="number"
                id="capacity"
                name="capacity"
                min="1"
                value="<?= htmlspecialchars((string)$court['capacity']) ?>"
                required
            >
        </div>

        <button type="submit" class="btn btn-primary">
            Save Changes
        </button>

        <a
            href="manage_courts.php?id=<?= $turf_id ?>"
            class="btn btn-secondary"
        >
            Cancel
        </a>
    </form>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
