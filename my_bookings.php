<?php

$page_title= 'My Bookings';
$active_page= 'my_bookings';

require_once __DIR__ . '/includes/booking_functions.php';

//start the session if it has not already started.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

//get the logged-in player's ID.
$player_id= $_SESSION['user_id'] ?? null;

//get any message saved from the previous page.
$flash= $_SESSION['flash'] ?? null;

//remove it so it only appears once.
unset($_SESSION['flash']);


//handle booking cancellation.
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['cancel_booking_id'])) {
    if ($player_id===null) {
        $error_message= "Please log in first.";
    } 
    
    else {
        try {
            $booking_id= (int) $_POST['cancel_booking_id'];
            cancel_booking($conn, $player_id, $booking_id);

            $_SESSION['flash']= [
                'type'=> 'success',
                'text'=> 'Your booking has been cancelled.'
            ];

            header('Location: my_bookings.php');
            exit;

        } catch (Throwable $ex) {
            $error_message = $ex->getMessage();

        }
    }
}


$bookings= [];
$error_message= '';

//retrieve this player's bookings.
if ($player_id!==null) {

    $sql= "SELECT
                b.booking_id,
                b.date,
                b.start_time,
                b.end_time,
                b.status,
                b.total_price,
                b.hold_expires_at,
                t.turf_name,
                t.area,
                c.court_no,
                c.sport
            FROM booking b
            JOIN turf t
                ON b.turf_id= t.turf_id
            JOIN court c
                ON b.turf_id= c.turf_id
                AND b.court_no= c.court_no
            WHERE b.player_id= ?
            ORDER BY b.date DESC, b.start_time DESC";

    try {
        $stmt= $conn->prepare($sql);
        $stmt->bind_param("i", $player_id);
        $stmt->execute();

        $result= $stmt->get_result();
        while ($row= $result->fetch_assoc()) {
            $bookings[]= $row;
        }

        $stmt->close();

    } catch (Throwable $ex) {
        $error_message= "Could not retrieve your bookings.";
    }
}

include __DIR__ . '/includes/header.php';
?>


<div class="container">
    <?php if ($flash!==null): ?>

    <div class="alert alert-<?= e($flash['type']) ?>">
        <?= e($flash['text']) ?>
    </div>

    <?php endif; ?>


    <div class="page-header">
        <div>
            <h1>My Bookings</h1>
            <p>View and keep track of your turf bookings.</p>
        </div>
    </div>


    <?php if ($player_id===null): ?>

        <div class="alert alert-error">
            Please log in to view your bookings.
        </div>


    <?php elseif ($error_message!==''): ?>

        <div class="alert alert-error">
            <?= e($error_message) ?>
        </div>


    <?php elseif (empty($bookings)): ?>
        <div class="empty-state">
            <h3>No bookings yet</h3>
            <p>You haven't made any turf bookings.</p>
            <a href="find_turf.php" class="btn btn-primary">
                Find a Turf
            </a>
        </div>


    <?php else: ?>
        <div class="turf-list">
            <?php foreach ($bookings as $booking): ?>

                <?php
                    $status_class = strtolower($booking['status']);
                ?>


                <div class="card">
                    <h3><?= e($booking['turf_name']) ?></h3>

                    <p>
                        <?= e($booking['area']) ?> |
                        <?= e($booking['sport']) ?> |
                        Court <?= e($booking['court_no']) ?>
                    </p>


                    <p>
                        <strong>Date:</strong>
                        <?= e($booking['date']) ?>
                    </p>
]

                    <p>
                        <strong>Time:</strong>
                        <?= e(date('h:i A', strtotime($booking['start_time']))) ?>
                        -
                        <?= e(date('h:i A', strtotime($booking['end_time']))) ?>
                    </p>


                    <p>
                        <strong>Total price:</strong>
                        Tk <?= e(number_format((float) $booking['total_price'], 2)) ?>
                    </p>


                    <p>
                        <strong>Booking ID:</strong>
                        <?= e($booking['booking_id']) ?>
                    </p>


                    <p>
                        <strong>Status:</strong>
                        <span class="badge badge-<?= e($status_class) ?>">
                            <?= e($booking['status']) ?>
                        </span>
                    </p>


                    <?php if ($booking['status']==='HELD'): ?>
                        <p>
                            <strong>Hold expires:</strong>
                            <?= e($booking['hold_expires_at']) ?>
                        </p>
                    <?php endif; ?>


                    <?php if (
                        $booking['status']==='HELD' || $booking['status'] === 'CONFIRMED'): ?>

                        <form method="POST" action="my_bookings.php"
                            onsubmit="return confirm('Are you sure you want to cancel this booking?');">

                            <input
                                type="hidden"
                                name="cancel_booking_id"
                                value="<?= e($booking['booking_id']) ?>"
                            >

                            <button type="submit" class="btn btn-danger">
                                Cancel Booking
                            </button>

                        </form>

                    <?php endif; ?>



                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>


<?php include __DIR__ . '/includes/footer.php'; ?>

