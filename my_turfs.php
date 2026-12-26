<?php
$page_title= 'My Turfs';
$active_page= 'my_turfs';

//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth_functions.php';
require_once __DIR__ . '/includes/turf_functions.php';

//get the logged-in user's ID.
$user_id= $_SESSION['user_id'] ?? null;

$turfs= [];
$error= '';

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

//get any error message from a previous action.
if (isset($_SESSION['turf_error'])) {
    $error= $_SESSION['turf_error'];
    unset($_SESSION['turf_error']);
}

//get the owner's business name.
$owner_sql= "SELECT user_id, business_name
             FROM turf_owner
             WHERE user_id = ?";

$owner_stmt= $conn->prepare($owner_sql);
$owner_stmt->bind_param("i", $user_id);
$owner_stmt->execute();

$owner_result= $owner_stmt->get_result();
$owner= $owner_result->fetch_assoc();

$owner_stmt->close();

//check whether the account is a turf owner.
if ($owner===null) {
    header('Location: find_turf.php');
    exit;
}

//get all turfs belonging to this owner.
$turfs= get_owner_turfs($conn, $user_id);


include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h2>My Turfs</h2>

    <p>
        Welcome, <?= htmlspecialchars($owner['business_name']) ?>.
        Manage your turfs from here.
    </p>

    <a href="add_turf.php" class="btn btn-primary">
        Add New Turf
    </a>

    <?php if ($error!==''): ?>
        <p><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <?php if (empty($turfs)): ?>
        <p>You have not added any turfs yet.</p>

    <?php else: ?>
        <?php foreach ($turfs as $turf): ?>
            <div class="card">
                <h3>
                    <?= htmlspecialchars($turf['turf_name']) ?>
                </h3>

                <p>
                    Address:
                    <?= htmlspecialchars($turf['road'] . ', ' .
                        $turf['area'] . ', ' . $turf['city']) ?>
                </p>

                <p>
                    Advance Percentage:
                    <?= htmlspecialchars($turf['advance_pct']) ?>%
                </p>

                <?php if (!empty($turf['photo'])): ?>
                    <img
                        src="<?= htmlspecialchars($turf['photo']) ?>"
                        alt="Turf Photo"
                        style="max-width: 250px;"
                    >
                <?php endif; ?>

                <a href="edit_turf.php?turf_id=<?= (int)$turf['turf_id'] ?>"
                   class="btn btn-primary">
                    Edit Turf
                </a>

                <a href="manage_courts.php?id=<?= (int)$turf['turf_id'] ?>"
                   class="btn btn-secondary">
                    Manage Courts
                </a>

                <form method="POST" action="delete_turf.php"
                    onsubmit="return confirm('Are you sure you want to delete this turf?');">

                    <input type="hidden" name="csrf"
                        value="<?= htmlspecialchars(csrf_token()) ?>">

                    <input type="hidden" name="turf_id"
                        value="<?= (int)$turf['turf_id'] ?>">

                    <button type="submit" class="btn btn-danger">
                        Delete Turf
                    </button>

                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
