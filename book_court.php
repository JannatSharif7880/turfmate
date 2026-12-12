<?php

$page_title= 'Book a Court';
$active_page= 'find_turf';

require_once __DIR__ . '/includes/booking_functions.php';
require_once __DIR__ . '/includes/turf_functions.php';

//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

//get the logged-in player's ID.
$player_id= $_SESSION['user_id'] ?? null;

//get the selected turf ID.
$turf_id= isset($_GET['turf_id']) ? (int) $_GET['turf_id'] : 0;

//retrieve turf information.
$turf= null;
$courts= [];

if ($turf_id> 0) {
    $turf= get_turf_details($conn, $turf_id);

    if ($turf!==null) {
        $courts= get_turf_courts($conn, $turf_id);
    }
}


$error_message= '';
$success_message= '';
$booking_id= null;

$court_no= isset($_POST['court_no']) ? (int) $_POST['court_no'] : 0;
$date= $_POST['date'] ?? '';
$start_time= $_POST['start_time'] ?? '';
$end_time= $_POST['end_time'] ?? '';

$estimated_price= null;
$available_gaps= [];

//handle form submission.
if ($_SERVER['REQUEST_METHOD']==='POST' && $turf!==null) {
    try {
        //check available time gaps.
        if (isset($_POST['check_availability'])) {
            if ($court_no<=0 || $date==='') {
                throw new Exception("Please select a court and booking date.");
            }

            $available_gaps= get_available_time_gaps($conn, $turf_id, $court_no, $date);
        }

    } catch (Throwable $ex) {
        $error_message= $ex->getMessage();

    }
}

include __DIR__ . '/includes/header.php';
?>


<div class="container">
    <div class="page-header">
        <div>
            <h1>Book a Court</h1>

            <?php if ($turf !== null): ?>
                <p><?= e($turf['turf_name']) ?></p>
            <?php endif; ?>

        </div>
    </div>


    <?php if ($turf===null): ?>
        <div class="empty-state">
            <h3>Turf not found</h3>
            <p>Please select a valid turf.</p>

            <a href="find_turf.php" class="btn btn-primary">
                Find a Turf
            </a>

        </div>


    <?php elseif ($success_message !== ''): ?>
        <div class="alert alert-success">
            <?= e($success_message) ?>
        </div>


        <div class="card">
            <h3>Booking Details</h3>

            <p>
                <strong>Booking ID:</strong>
                <?= e($booking_id) ?>
            </p>


            <p>Your booking is currently on hold for five minutes.</p>


            <a href="my_bookings.php" class="btn btn-primary">
                View My Bookings
            </a>
        </div>


    <?php else: ?>
        <?php if ($error_message!==''): ?>
            <div class="alert alert-error">
                <?= e($error_message) ?>
            </div>
        
        <?php endif; ?>


        <?php if (empty($courts)): ?>
            <div class="empty-state">
                <p>No courts are available at this turf.</p>
            </div>


        <?php else: ?>
            <div class="card">
                <form method="POST"
                      action="book_court.php?turf_id=<?= e($turf_id) ?>">

                    <div class="form-group">
                        <label for="court_no">Select Court</label>

                        <select name="court_no" id="court_no" required>
                            <option value="">Choose a court</option>

                            <?php foreach ($courts as $court): ?>
                                <option value="<?= e($court['court_no']) ?>"
                                    <?= $court_no===(int) $court['court_no'] ? 'selected' : '' ?>>
                                    Court <?= e($court['court_no']) ?>
                                    - <?= e($court['sport']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>


                    <div class="form-group">
                        <label for="date">Booking Date</label>

                        <input
                            type="date"
                            name="date"
                            id="date"
                            min="<?= date('Y-m-d') ?>"
                            value="<?= e($date) ?>"
                            required
                        >
                    </div>


                    <div class="form-group">
                        <label for="start_time">Starting Time</label>

                        <input
                            type="time"
                            name="start_time"
                            id="start_time"
                            value="<?= e($start_time) ?>"
                            required
                        >
                    </div>


                    <div class="form-group">
                        <label for="end_time">Ending Time</label>

                        <input
                            type="time"
                            name="end_time"
                            id="end_time"
                            value="<?= e($end_time) ?>"
                            required
                        >
                    </div>


                    <button type="submit" name="check_availability" value="1"
                        class="btn btn-primary">
                        Check Available Times
                    </button>


                    <button type="submit" name="check_price" value="1"
                        class="btn btn-primary">
                        Check Price
                    </button>

                    <?php if ($estimated_price !== null): ?>
                        <div class="card">
                            <h3>Booking Price</h3>

                            <p>
                                Estimated Total:
                                <strong>
                                    Tk <?= e(number_format((float) $estimated_price, 2)) ?>
                                </strong>
                            </p>

                            <button type="submit" name="confirm_booking" value="1"
                                    class="btn btn-primary">
                                Confirm Booking
                            </button>
                        </div>

                    <?php endif; ?>


                    <?php if (isset($_POST['check_availability'])): ?>
                        <div class="card">
                            <h3>Available Time Gaps</h3>

                            <?php if (empty($available_gaps)): ?>
                                <p>No available time slots were found for this date.</p>


                            <?php else: ?>
                                <?php foreach ($available_gaps as $gap): ?>

                                    <p>
                                        <?= e($gap['start_time']) ?>
                                        -
                                        <?= e($gap['end_time']) ?>
                                    </p>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                </form>

            </div>

        <?php endif; ?>

    <?php endif; ?>

</div>


<?php include __DIR__ . '/includes/footer.php'; ?>

