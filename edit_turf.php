<?php
$page_title= 'Edit Turf';
$active_page= 'my_turfs';

//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth_functions.php';
require_once __DIR__ . '/includes/turf_functions.php';

//get the logged-in user's ID.
$user_id= $_SESSION['user_id'] ?? null;

//get the turf ID from the URL.
$turf_id= isset($_GET['turf_id']) ? (int)$_GET['turf_id'] : 0;

$error= '';
$turf= null;

//check if the user is logged in.
if ($user_id===null) {
    header('Location: login.php');
    exit;
}

//check if the user is a turf owner.
if (!in_array('owner', $_SESSION['roles'] ?? [], true)) {
    header('Location: find_turf.php');
    exit;
}

//check if a valid turf ID was provided.
if ($turf_id<= 0) {
    header('Location: my_turfs.php');
    exit;
}

//get the selected turf and verify its owner.
$turf= get_owner_turf($conn, $turf_id, $user_id);

if ($turf===null) {
    header('Location: my_turfs.php');
    exit;
}

//handle form submission.
if ($_SERVER['REQUEST_METHOD']==='POST') {
    //check the CSRF token.
    if (!csrf_ok()) {
        $error= 'Invalid request. Please reload and try again.';
    }


    else {
        $turf_name= trim($_POST['turf_name'] ?? '');
        $road= trim($_POST['road'] ?? '');
        $area= trim($_POST['area'] ?? '');
        $city= trim($_POST['city'] ?? '');
        $advance_pct= trim($_POST['advance_pct'] ?? '');

        //get the selected facilities.
        $has_parking= isset($_POST['has_parking']) ? 1 : 0;
        $has_floodlights= isset($_POST['has_floodlights']) ? 1 : 0;
        $has_changing_rooms= isset($_POST['has_changing_rooms']) ? 1 : 0;
        $has_cafe= isset($_POST['has_cafe']) ? 1 : 0;
        $has_prayer_room= isset($_POST['has_prayer_room']) ? 1 : 0;

        $photo_path= null;

        //check required fields.
        if ($turf_name==='' || $area==='' || $city==='' || $advance_pct==='') {
            $error= 'Please fill in all the required fields.';
        }

        elseif (!is_numeric($advance_pct) || $advance_pct< 0 || $advance_pct> 100) {
            $error= 'Advance percentage must be between 0 and 100.';
        }
        
        else {
            //upload a replacement photo if one was selected.
            if (isset($_FILES['photo']) && $_FILES['photo']['error']!==UPLOAD_ERR_NO_FILE) {
                $photo_path= upload_turf_photo($_FILES['photo'], $error);
            }

            //update the turf if there are no errors.
            if ($error==='') {
                $old_photo= $turf['photo'];

                try {
                    $success= update_owner_turf(
                        $conn,
                        $turf_id,
                        $user_id,
                        $turf_name,
                        $road,
                        $area,
                        $city,
                        (float)$advance_pct,
                        $photo_path,
                        $has_parking,
                        $has_floodlights,
                        $has_changing_rooms,
                        $has_cafe,
                        $has_prayer_room
                    );

                    if ($success) {
                        //remove the old photo after a successful replacement.
                        if ($photo_path!==null && $old_photo!==null && $old_photo!=='') {
                            $old_photo_file= __DIR__ . '/' . $old_photo;

                            if (is_file($old_photo_file)) {
                                unlink($old_photo_file);
                            }
                        }

                        header('Location: my_turfs.php');
                        exit;
                    }

                    $error= 'Could not update the turf. Please try again.';
                }
                catch (mysqli_sql_exception $e) {
                    $error= 'Could not update the turf. Please try again.';
                }

                //remove the new photo if the database update fails.
                if ($error!=='' && $photo_path!==null) {
                    $new_photo_file= __DIR__ . '/' . $photo_path;

                    if (is_file($new_photo_file)) {
                        unlink($new_photo_file);
                    }
                }
            }
        }

        //keep the submitted information on the page.
        $turf['turf_name']= $turf_name;
        $turf['road']= $road;
        $turf['area']= $area;
        $turf['city']= $city;
        $turf['advance_pct']= $advance_pct;

        $turf['has_parking']= $has_parking;
        $turf['has_floodlights']= $has_floodlights;
        $turf['has_changing_rooms']= $has_changing_rooms;
        $turf['has_cafe']= $has_cafe;
        $turf['has_prayer_room']= $has_prayer_room;
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h2>Edit Turf</h2>

    <p>Update your turf information below.</p>

    <?php if ($error !== ''): ?>
        <p><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="POST" action="" enctype="multipart/form-data">

        <input type="hidden" name="csrf"
            value="<?= htmlspecialchars(csrf_token()) ?>">

        <div class="form-group">
            <label for="turf_name">Turf Name</label>

            <input
                type="text"
                id="turf_name"
                name="turf_name"
                value="<?= htmlspecialchars($turf['turf_name']) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="road">Road / Address</label>

            <input
                type="text"
                id="road"
                name="road"
                value="<?= htmlspecialchars($turf['road'] ?? '') ?>"
            >
        </div>

        <div class="form-group">
            <label for="area">Area</label>

            <input
                type="text"
                id="area"
                name="area"
                value="<?= htmlspecialchars($turf['area']) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="city">City</label>

            <input
                type="text"
                id="city"
                name="city"
                value="<?= htmlspecialchars($turf['city']) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="advance_pct">Advance Percentage</label>

            <input
                type="number"
                id="advance_pct"
                name="advance_pct"
                min="0"
                max="100"
                step="0.01"
                value="<?= htmlspecialchars((string)$turf['advance_pct']) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label>Current Turf Photo</label>

            <?php if (!empty($turf['photo'])): ?>
                <p>
                    <img
                        src="<?= htmlspecialchars($turf['photo']) ?>"
                        alt="Current turf photo"
                        width="200"
                    >
                </p>
            <?php else: ?>
                <p>No photo uploaded yet.</p>
            <?php endif; ?>

            <label for="photo">Replace Turf Photo</label>

            <input
                type="file"
                id="photo"
                name="photo"
                accept=".jpg,.jpeg,.png,.webp"
            >

            <small>JPG, PNG or WEBP. Maximum size: 5 MB.</small>
        </div>

        <h3>Available Facilities</h3>

        <div class="form-group">
            <label>
                <input
                    type="checkbox"
                    name="has_parking"
                    <?= $turf['has_parking'] ? 'checked' : '' ?>
                >
                Parking
            </label>

            <label>
                <input
                    type="checkbox"
                    name="has_floodlights"
                    <?= $turf['has_floodlights'] ? 'checked' : '' ?>
                >
                Floodlights
            </label>

            <label>
                <input
                    type="checkbox"
                    name="has_changing_rooms"
                    <?= $turf['has_changing_rooms'] ? 'checked' : '' ?>
                >
                Changing Rooms
            </label>

            <label>
                <input
                    type="checkbox"
                    name="has_cafe"
                    <?= $turf['has_cafe'] ? 'checked' : '' ?>
                >
                Cafe
            </label>

            <label>
                <input
                    type="checkbox"
                    name="has_prayer_room"
                    <?= $turf['has_prayer_room'] ? 'checked' : '' ?>
                >
                Prayer Room
            </label>
        </div>

        <button type="submit" class="btn btn-primary">
            Save Changes
        </button>

        <a href="my_turfs.php" class="btn btn-secondary">
            Cancel
        </a>

    </form>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
