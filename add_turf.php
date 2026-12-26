<?php
$page_title= 'Add New Turf';
$active_page= 'my_turfs';

//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/turf_functions.php';
require_once __DIR__ . '/includes/auth_functions.php';

//get the logged-in user's ID.
$user_id= $_SESSION['user_id'] ?? null;
$error= '';

//check if the user is logged in.
if ($user_id===null) {
    header('Location: login.php');
    exit;
}

//check if the user is a turf owner.
$owner_sql= "SELECT user_id
              FROM turf_owner
              WHERE user_id = ?";

$owner_stmt= $conn->prepare($owner_sql);
$owner_stmt->bind_param("i", $user_id);
$owner_stmt->execute();

$owner_result= $owner_stmt->get_result();
$owner= $owner_result->fetch_assoc();

$owner_stmt->close();

if ($owner===null) {
    header('Location: find_turf.php');
    exit;
}

//handle form submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
            $error= "Please fill in all the required fields.";
        }

        elseif (!is_numeric($advance_pct) || $advance_pct< 0 || $advance_pct> 100) {
            $error= "Advance percentage must be between 0 and 100.";
        }

        else {
            //upload the turf photo if one was selected.
            if (isset($_FILES['photo']) && $_FILES['photo']['error']!==UPLOAD_ERR_NO_FILE) {
                $photo_path= upload_turf_photo($_FILES['photo'], $error);
            }

            //add the turf if there are no errors.
            if ($error==='') {

                $success= add_owner_turf(
                    $conn,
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
                    $has_prayer_room,
                    $user_id
                );

                if ($success) {
                    header('Location: my_turfs.php');
                    exit;
                }

                else {
                    $error= "Could not add the turf. Please try again.";

                    //remove the uploaded photo if adding the turf fails.
                    if ($photo_path!==null) {
                        unlink(__DIR__ . '/' . $photo_path);
                    }
                }
            }
        }
    }
}


include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h2>Add New Turf</h2>

    <p>Enter your turf details below.</p>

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
                value="<?= htmlspecialchars($_POST['turf_name'] ?? '') ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="road">Road / Address</label>

            <input
                type="text"
                id="road"
                name="road"
                value="<?= htmlspecialchars($_POST['road'] ?? '') ?>"
            >
        </div>

        <div class="form-group">
            <label for="area">Area</label>

            <input
                type="text"
                id="area"
                name="area"
                value="<?= htmlspecialchars($_POST['area'] ?? '') ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="city">City</label>

            <input
                type="text"
                id="city"
                name="city"
                value="<?= htmlspecialchars($_POST['city'] ?? '') ?>"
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
                value="<?= htmlspecialchars($_POST['advance_pct'] ?? '25') ?>"
                required
            >
        </div>

        <div class="form-group">
            <label for="photo">Turf Photo</label>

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
                <input type="checkbox" name="has_parking"
                    <?= isset($_POST['has_parking']) ? 'checked' : '' ?>>
                Parking
            </label>

            <label>
                <input type="checkbox" name="has_floodlights"
                    <?= isset($_POST['has_floodlights']) ? 'checked' : '' ?>>
                Floodlights
            </label>

            <label>
                <input type="checkbox" name="has_changing_rooms"
                    <?= isset($_POST['has_changing_rooms']) ? 'checked' : '' ?>>
                Changing Rooms
            </label>

            <label>
                <input type="checkbox" name="has_cafe"
                    <?= isset($_POST['has_cafe']) ? 'checked' : '' ?>>
                Cafe
            </label>

            <label>
                <input type="checkbox" name="has_prayer_room"
                    <?= isset($_POST['has_prayer_room']) ? 'checked' : '' ?>>
                Prayer Room
            </label>

        </div>

        <button type="submit" class="btn btn-primary">
            Add Turf
        </button>

        <a href="my_turfs.php" class="btn btn-secondary">
            Cancel
        </a>

    </form>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
