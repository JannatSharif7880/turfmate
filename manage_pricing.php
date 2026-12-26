<?php
$page_title= 'Manage Pricing';
$active_page= 'my_turfs';

//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth_functions.php';
require_once __DIR__ . '/includes/turf_functions.php';
require_once __DIR__ . '/includes/court_functions.php';
require_once __DIR__ . '/includes/pricing_functions.php';

//get the logged-in user's ID and selected court details.
$user_id= $_SESSION['user_id'] ?? null;
$turf_id= isset($_GET['turf_id']) ? (int)$_GET['turf_id'] : 0;
$court_no= isset($_GET['court_no']) ? (int)$_GET['court_no'] : 0;

$error= '';
$pricing_rules= [];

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
$day_type= 'WEEKDAY';
$band_start= '';
$band_end= '';
$rate= '';

//handle form submission.
if ($_SERVER['REQUEST_METHOD']==='POST') {
    //check the CSRF token.
    if (!csrf_ok()) {
        $error= 'Invalid form request. Please try again.';
    }

    else {
        $action= $_POST['action'] ?? '';

        //add a new pricing rule.
        if ($action==='add') {
            $day_type= $_POST['day_type'] ?? '';
            $band_start= trim($_POST['band_start'] ?? '');
            $band_end= trim($_POST['band_end'] ?? '');
            $rate= trim($_POST['rate'] ?? '');

            //check the submitted values.
            if (
                !in_array($day_type, ['WEEKDAY', 'WEEKEND'], true) ||
                !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $band_start) ||
                !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $band_end) ||
                $band_end<= $band_start ||
                $rate==='' ||
                !is_numeric($rate) ||
                (float)$rate< 0
            ) {
                $error= 'Please enter valid pricing details and a correct time period.';
            }

            else {
                //check whether another pricing period overlaps.
                $exists= pricing_period_exists(
                    $conn,
                    $turf_id,
                    $court_no,
                    $user_id,
                    $day_type,
                    $band_start,
                    $band_end
                );

                if ($exists) {
                    $error= 'This pricing period overlaps with an existing rule.';
                }

                else {
                    try {
                        $success= add_owner_pricing(
                            $conn,
                            $turf_id,
                            $court_no,
                            $user_id,
                            $day_type,
                            $band_start,
                            $band_end,
                            (float)$rate
                        );

                        if ($success) {
                            header(
                                'Location: manage_pricing.php?turf_id=' .
                                $turf_id . '&court_no=' . $court_no
                            );
                            exit;
                        }

                        $error= 'Could not add the pricing rule. Please try again.';
                    }
                    catch (mysqli_sql_exception $e) {
                        $error= 'Could not add the pricing rule. Check whether it already exists.';
                    }
                }
            }
        }


        //delete an existing pricing rule.
        elseif ($action==='delete') {
            $delete_day_type= $_POST['day_type'] ?? '';
            $delete_band_start= trim($_POST['band_start'] ?? '');

            if (
                !in_array($delete_day_type, ['WEEKDAY', 'WEEKEND'], true) ||
                !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $delete_band_start)
            ) {
                $error= 'Invalid pricing rule selected.';
            }

            else {
                try {
                    $success= delete_owner_pricing(
                        $conn,
                        $turf_id,
                        $court_no,
                        $user_id,
                        $delete_day_type,
                        $delete_band_start
                    );

                    if ($success) {
                        header(
                            'Location: manage_pricing.php?turf_id=' .
                            $turf_id . '&court_no=' . $court_no
                        );
                        exit;
                    }

                    $error= 'Could not delete the pricing rule. Please try again.';
                }
                catch (mysqli_sql_exception $e) {
                    $error= 'Could not delete the pricing rule. Please try again.';
                }
            }
        }
    }
}

//get all pricing rules for this court.
$pricing_rules= get_owner_pricing($conn, $turf_id, $court_no, $user_id);

include __DIR__ . '/includes/header.php';
?>


<div class="container">
    <h2>Manage Pricing</h2>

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

    <h3>Add Pricing Rule</h3>

    <form
        method="POST"
        action="manage_pricing.php?turf_id=<?= $turf_id ?>&court_no=<?= $court_no ?>"
    >
        <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
        <input type="hidden" name="action" value="add">

        <div class="form-group">
            <label for="day_type">Day Type</label>
            <select id="day_type" name="day_type" required>
                <option value="WEEKDAY"
                    <?= $day_type==='WEEKDAY' ? 'selected' : '' ?>>
                    Weekday
                </option>

                <option value="WEEKEND"
                    <?= $day_type==='WEEKEND' ? 'selected' : '' ?>>
                    Weekend
                </option>
            </select>
        </div>

        <div class="form-group">
            <label for="band_start">Starting Time</label>
            <input
                type="time"
                id="band_start"
                name="band_start"
                value="<?= htmlspecialchars($band_start) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="band_end">Ending Time</label>
            <input
                type="time"
                id="band_end"
                name="band_end"
                value="<?= htmlspecialchars($band_end) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="rate">Price (BDT)</label>
            <input
                type="number"
                id="rate"
                name="rate"
                min="0"
                step="0.01"
                value="<?= htmlspecialchars($rate) ?>"
                required
            >
        </div>

        <button type="submit" class="btn btn-primary">
            Add Pricing Rule
        </button>
    </form>

    <hr>

    <h3>Existing Pricing Rules</h3>

    <?php if (empty($pricing_rules)): ?>
        <p>No pricing rules have been added to this court yet.</p>

    <?php else: ?>
        <?php foreach ($pricing_rules as $rule): ?>
            <div class="card">
                <h4>
                    <?= htmlspecialchars($rule['day_type']) ?>
                </h4>

                <p>
                    Time:
                    <?= htmlspecialchars(substr($rule['band_start'], 0, 5)) ?>
                    -
                    <?= htmlspecialchars(substr($rule['band_end'], 0, 5)) ?>
                </p>

                <p>
                    Price:
                    BDT <?= htmlspecialchars((string)$rule['rate']) ?>
                </p>

                <form
                    method="POST"
                    action="manage_pricing.php?turf_id=<?= $turf_id ?>&court_no=<?= $court_no ?>"
                    onsubmit="return confirm('Are you sure you want to delete this pricing rule?');"
                >
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete">

                    <input
                        type="hidden"
                        name="day_type"
                        value="<?= htmlspecialchars($rule['day_type']) ?>"
                    >

                    <input
                        type="hidden"
                        name="band_start"
                        value="<?= htmlspecialchars($rule['band_start']) ?>"
                    >

                    <button type="submit" class="btn btn-danger">
                        Delete Rule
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
