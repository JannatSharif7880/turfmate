<?php
$page_title= 'Manage Courts';
$active_page= 'my_turfs';

//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/turf_functions.php';
require_once __DIR__ . '/includes/court_functions.php';
require_once __DIR__ . '/includes/auth_functions.php';

//get the logged-in user's ID and selected turf ID.
$user_id= $_SESSION['user_id'] ?? null;
$turf_id= isset($_GET['id']) ? (int)$_GET['id'] : 0;

$error= '';
$courts= [];

//check if the user is logged in.
if ($user_id===null) {
    header('Location: login.php');
    exit;
}

//check if a valid turf ID was provided.
if ($turf_id<= 0) {
    header('Location: my_turfs.php');
    exit;
}

//make sure this turf belongs to the logged-in owner.
$turf= get_owner_turf($conn, $turf_id, $user_id);

if ($turf===null) {
    header('Location: my_turfs.php');
    exit;
}

//keep the submitted values.
$court_no= '';
$sport= '';
$capacity= '';

//handle form submission.
if ($_SERVER['REQUEST_METHOD']==='POST') {
    //check the CSRF token.
    if (!csrf_ok()) {
        $error= 'Invalid request. Please reload and try again.';
    }

    else {
        $action= $_POST['action'] ?? '';

        //add a new court.
        if ($action==='add') {
            $court_no= trim($_POST['court_no'] ?? '');
            $sport= trim($_POST['sport'] ?? '');
            $capacity= trim($_POST['capacity'] ?? '');

            //check the submitted values.
            if (
                $court_no==='' ||
                !ctype_digit($court_no) ||
                (int)$court_no<= 0 ||
                $sport==='' ||
                strlen($sport)> 30 ||
                $capacity==='' ||
                !ctype_digit($capacity) ||
                (int)$capacity<= 0
            ) {
                $error= 'Please enter a valid court number, sport and capacity.';
            }

            else {
                try {
                    $success= add_owner_court(
                        $conn,
                        $turf_id,
                        $user_id,
                        (int)$court_no,
                        $sport,
                        (int)$capacity
                    );

                    if ($success) {
                        header('Location: manage_courts.php?id=' . $turf_id);
                        exit;
                    }

                    $error= 'Could not add the court. Please try again.';
                }
                catch (mysqli_sql_exception $e) {
                    $error= 'This court number already exists, or the court could not be added.';
                }
            }
        }

        //delete an existing court.
        elseif ($action==='delete') {
            $delete_court_no= (int)($_POST['court_no'] ?? 0);

            if ($delete_court_no<= 0) {
                $error= 'Invalid court selected.';
            }

            else {
                try {
                    $success= delete_owner_court(
                        $conn,
                        $turf_id,
                        $user_id,
                        $delete_court_no
                    );

                    if ($success) {
                        header('Location: manage_courts.php?id=' . $turf_id);
                        exit;
                    }

                    $error= 'Could not delete the court. Please try again.';
                }
                catch (mysqli_sql_exception $e) {
                    $error= 'This court cannot be deleted because it has existing bookings.';
                }
            }
        }
    }
}


//get all courts belonging to this turf.
$courts= get_owner_courts($conn, $turf_id, $user_id);

include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h2>Manage Courts</h2>

    <p>
        Turf:
        <strong><?= htmlspecialchars($turf['turf_name']) ?></strong>
    </p>

    <?php if ($error!==''): ?>
        <p><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <h3>Add a New Court</h3>

    <form method="POST" action="manage_courts.php?id=<?= $turf_id ?>">

        <input type="hidden" name="csrf"
            value="<?= htmlspecialchars(csrf_token()) ?>">

        <input type="hidden" name="action" value="add">

        <div class="form-group">
            <label for="court_no">Court Number</label>

            <input
                type="number"
                id="court_no"
                name="court_no"
                min="1"
                value="<?= htmlspecialchars($court_no) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="sport">Sport</label>

            <input
                type="text"
                id="sport"
                name="sport"
                maxlength="30"
                placeholder="e.g. Football, Cricket, Badminton"
                value="<?= htmlspecialchars($sport) ?>"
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
                value="<?= htmlspecialchars($capacity) ?>"
                required
            >
        </div>

        <button type="submit" class="btn btn-primary">
            Add Court
        </button>
    </form>

    <hr>

    <h3>Existing Courts</h3>

    <?php if (empty($courts)): ?>
        <p>You have not added any courts to this turf yet.</p>

    <?php else: ?>
        <?php foreach ($courts as $court): ?>
            <div class="card">

                <h4>Court <?= (int)$court['court_no'] ?></h4>

                <p>
                    Sport:
                    <?= htmlspecialchars($court['sport']) ?>
                </p>

                <p>
                    Capacity:
                    <?= (int)$court['capacity'] ?> players
                </p>

                <a
                    href="edit_court.php?turf_id=<?= $turf_id ?>&court_no=<?= (int)$court['court_no'] ?>"
                    class="btn btn-primary"
                >
                    Edit Court
                </a>

                <a
                    href="manage_pricing.php?turf_id=<?= $turf_id ?>&court_no=<?= (int)$court['court_no'] ?>"
                    class="btn btn-secondary"
                >
                    Manage Pricing
                </a>

                <a
                    href="manage_maintenance.php?turf_id=<?= $turf_id ?>&court_no=<?= (int)$court['court_no'] ?>"
                    class="btn btn-secondary"
                >
                    Manage Maintenance
                </a>

                <form
                    method="POST"
                    action="manage_courts.php?id=<?= $turf_id ?>"
                    onsubmit="return confirm('Are you sure you want to delete this court?');"
                >
                    <input type="hidden" name="csrf"
                        value="<?= htmlspecialchars(csrf_token()) ?>">

                    <input type="hidden" name="action" value="delete">

                    <input
                        type="hidden"
                        name="court_no"
                        value="<?= (int)$court['court_no'] ?>"
                    >

                    <button type="submit" class="btn btn-danger">
                        Delete Court
                    </button>
                </form>

            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <a href="my_turfs.php" class="btn btn-secondary">
        Back to My Turfs
    </a>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
