<?php
$page_title= 'Manage Maintenance';
$active_page= 'my_turfs';

//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth_functions.php';
require_once __DIR__ . '/includes/turf_functions.php';
require_once __DIR__ . '/includes/court_functions.php';
require_once __DIR__ . '/includes/maintenance_functions.php';


//get the logged-in user's ID and selected court details.
$user_id= $_SESSION['user_id'] ?? null;
$turf_id= isset($_GET['turf_id']) ? (int)$_GET['turf_id'] : 0;
$court_no= isset($_GET['court_no']) ? (int)$_GET['court_no'] : 0;

$error= '';
$maintenance_blocks= [];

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

//check whether this court belongs to the owner.
$court= get_owner_court($conn, $turf_id, $court_no, $user_id);
if ($court===null) {
    header('Location: manage_courts.php?id=' . $turf_id);
    exit;
}

//keep submitted values.
$block_start= '';
$block_end= '';
$reason= '';

//handle form submission.
if ($_SERVER['REQUEST_METHOD']==='POST') {
    //check the CSRF token.
    if (!csrf_ok()) {
        $error= 'Invalid form request. Please try again.';
    }

    else {
        $action= $_POST['action'] ?? '';

        //add a maintenance block.
        if ($action==='add') {
            $block_start= str_replace('T', ' ', trim($_POST['block_start'] ?? ''));
            $block_end= str_replace('T', ' ', trim($_POST['block_end'] ?? ''));
            $reason= trim($_POST['reason'] ?? '');

            //check the submitted values.
            $start_time= strtotime($block_start);
            $end_time= strtotime($block_end);

            if (
                $start_time===false ||
                $end_time===false ||
                $end_time<= $start_time ||
                $reason==='' ||
                strlen($reason)> 100
            ) {
                $error= 'Please enter valid dates, times and a reason.';
            }

            else {
                try {
                    $success= add_owner_maintenance(
                        $conn,
                        $turf_id,
                        $court_no,
                        $user_id,
                        $block_start,
                        $block_end,
                        $reason
                    );

                    if ($success) {
                        header(
                            'Location: manage_maintenance.php?turf_id=' .
                            $turf_id . '&court_no=' . $court_no
                        );
                        exit;
                    }

                    $error= 'Could not add the maintenance block. Please try again.';
                }
                catch (mysqli_sql_exception $e) {
                    $error= 'Maintenance could not be added. It may overlap with a confirmed booking or an existing maintenance block.';
                }
            }
        }

        //delete an existing maintenance block.
        elseif ($action==='delete') {
            $delete_block_start= trim($_POST['block_start'] ?? '');

            if ($delete_block_start==='') {
                $error= 'Invalid maintenance block selected.';
            }

            else {
                try {
                    $success= delete_owner_maintenance(
                        $conn,
                        $turf_id,
                        $court_no,
                        $user_id,
                        $delete_block_start
                    );

                    if ($success) {
                        header(
                            'Location: manage_maintenance.php?turf_id=' .
                            $turf_id . '&court_no=' . $court_no
                        );
                        exit;
                    }

                    $error= 'Could not delete the maintenance block. Please try again.';
                }
                catch (mysqli_sql_exception $e) {
                    $error= 'Could not delete the maintenance block. Please try again.';
                }
            }
        }
    }
}


//get all maintenance blocks for this court.
$maintenance_blocks= get_owner_maintenance(
    $conn,
    $turf_id,
    $court_no,
    $user_id
);


include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h2>Manage Maintenance</h2>

    <p>
        Turf:
        <strong><?= htmlspecialchars($turf['turf_name']) ?></strong>
    </p>

    <p>
        Court:
        <strong><?= (int)$court['court_no'] ?></strong>
    </p>

    <?php if ($error!==''): ?>
        <p><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <h3>Add Maintenance Block</h3>

    <form
        method="POST"
        action="manage_maintenance.php?turf_id=<?= $turf_id ?>&court_no=<?= $court_no ?>"
    >
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
        <input type="hidden" name="action" value="add">

        <div class="form-group">
            <label for="block_start">Starting Date and Time</label>
            <input
                type="datetime-local"
                id="block_start"
                name="block_start"
                value="<?= htmlspecialchars(str_replace(' ', 'T', $block_start)) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="block_end">Ending Date and Time</label>
            <input
                type="datetime-local"
                id="block_end"
                name="block_end"
                value="<?= htmlspecialchars(str_replace(' ', 'T', $block_end)) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="reason">Reason</label>
            <input
                type="text"
                id="reason"
                name="reason"
                maxlength="100"
                value="<?= htmlspecialchars($reason) ?>"
                placeholder="e.g. Court repairs"
                required
            >
        </div>

        <button type="submit" class="btn btn-primary">
            Add Maintenance
        </button>
    </form>

    <hr>

    <h3>Existing Maintenance Blocks</h3>

    <?php if (empty($maintenance_blocks)): ?>
        <p>No maintenance blocks have been added to this court.</p>

    <?php else: ?>
        <?php foreach ($maintenance_blocks as $block): ?>
            <div class="card">
                <p>
                    <strong>Starts:</strong>
                    <?= htmlspecialchars($block['block_start']) ?>
                </p>

                <p>
                    <strong>Ends:</strong>
                    <?= htmlspecialchars($block['block_end']) ?>
                </p>

                <p>
                    <strong>Reason:</strong>
                    <?= htmlspecialchars($block['reason'] ?? '') ?>
                </p>

                <form
                    method="POST"
                    action="manage_maintenance.php?turf_id=<?= $turf_id ?>&court_no=<?= $court_no ?>"
                    onsubmit="return confirm('Are you sure you want to remove this maintenance block?');"
                >
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete">

                    <input
                        type="hidden"
                        name="block_start"
                        value="<?= htmlspecialchars($block['block_start']) ?>"
                    >

                    <button type="submit" class="btn btn-danger">
                        Remove Maintenance
                    </button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <a
        href="manage_courts.php?id=<?= $turf_id ?>"
        class="btn btn-secondary"
    >
        Back to Manage Courts
    </a>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
