<?php
$page_title= 'Owner Dashboard';
$active_page= 'my_turfs';

//start the session.
if (session_status()===PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/includes/auth_functions.php';

//get the logged-in user's ID.
$user_id= $_SESSION['user_id'] ?? null;

//check if the user is logged in.
if ($user_id===null) {
    header('Location: login.php');
    exit;
}

//check whether the account is a turf owner.
$owner_sql= "SELECT user_id, business_name
             FROM turf_owner
             WHERE user_id = ?";

$owner_stmt= $conn->prepare($owner_sql);
$owner_stmt->bind_param('i', $user_id);
$owner_stmt->execute();

$owner= $owner_stmt->get_result()->fetch_assoc();

$owner_stmt->close();

if ($owner===null) {
    header('Location: find_turf.php');
    exit;
}

//get today's schedule for all courts belonging to the owner.
$today_sql= "SELECT b.booking_id, b.date, b.start_time, b.end_time,
                    b.status, b.total_price,
                    t.turf_name, c.court_no, c.sport
             FROM booking b
             JOIN turf t ON b.turf_id = t.turf_id
             JOIN court c ON b.turf_id = c.turf_id
                          AND b.court_no = c.court_no
             WHERE t.owner_id = ?
               AND b.date = CURDATE()
             ORDER BY t.turf_name, c.court_no, b.start_time";

$today_stmt= $conn->prepare($today_sql);
$today_stmt->bind_param('i', $user_id);
$today_stmt->execute();

$today_bookings= $today_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$today_stmt->close();

//get upcoming confirmed bookings.
$upcoming_sql= "SELECT b.booking_id, b.date, b.start_time, b.end_time,
                       b.total_price, t.turf_name, c.court_no, c.sport
                FROM booking b
                JOIN turf t ON b.turf_id = t.turf_id
                JOIN court c ON b.turf_id = c.turf_id
                             AND b.court_no = c.court_no
                WHERE t.owner_id = ?
                  AND b.status = 'CONFIRMED'
                  AND (
                      b.date > CURDATE()
                      OR (
                          b.date = CURDATE()
                          AND b.start_time >= CURTIME()
                      )
                  )
                ORDER BY b.date, b.start_time
                LIMIT 10";

$upcoming_stmt= $conn->prepare($upcoming_sql);
$upcoming_stmt->bind_param('i', $user_id);
$upcoming_stmt->execute();

$upcoming_bookings= $upcoming_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$upcoming_stmt->close();

//get recently cancelled bookings.
$cancelled_sql= "SELECT b.booking_id, b.date, b.start_time, b.end_time,
                        b.total_price, t.turf_name, c.court_no, c.sport
                 FROM booking b
                 JOIN turf t ON b.turf_id = t.turf_id
                 JOIN court c ON b.turf_id = c.turf_id
                              AND b.court_no = c.court_no
                 WHERE t.owner_id = ?
                   AND b.status = 'CANCELLED'
                 ORDER BY b.date DESC, b.start_time DESC
                 LIMIT 10";

$cancelled_stmt= $conn->prepare($cancelled_sql);
$cancelled_stmt->bind_param('i', $user_id);
$cancelled_stmt->execute();

$cancelled_bookings= $cancelled_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$cancelled_stmt->close();

//get payment information.
$payment_sql= "SELECT p.payment_id, p.amount, p.type, p.method,
                      p.paid_at, b.booking_id, t.turf_name
               FROM payment p
               JOIN booking b ON p.booking_id = b.booking_id
               JOIN turf t ON b.turf_id = t.turf_id
               WHERE t.owner_id = ?
               ORDER BY p.paid_at DESC
               LIMIT 10";

$payment_stmt= $conn->prepare($payment_sql);
$payment_stmt->bind_param('i', $user_id);
$payment_stmt->execute();

$payments= $payment_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$payment_stmt->close();

//calculate this month's revenue.
//calculate this month's revenue after refunds.
$revenue_sql= "SELECT COALESCE(
                   SUM(
                       CASE
                           WHEN p.type = 'REFUND' THEN -p.amount
                           ELSE p.amount
                       END
                   ), 0
               ) AS monthly_revenue
               FROM payment p
               JOIN booking b ON p.booking_id= b.booking_id
               JOIN turf t ON b.turf_id= t.turf_id
               WHERE t.owner_id= ?
                 AND YEAR(p.paid_at)= YEAR(CURDATE())
                 AND MONTH(p.paid_at)= MONTH(CURDATE())";

$revenue_stmt= $conn->prepare($revenue_sql);
$revenue_stmt->bind_param('i', $user_id);
$revenue_stmt->execute();

$revenue_result= $revenue_stmt->get_result()->fetch_assoc();
$monthly_revenue= $revenue_result['monthly_revenue'] ?? 0;

$revenue_stmt->close();

//find the busiest days and booking hours using all confirmed bookings.
$busiest_sql= "SELECT DAYNAME(b.date) AS booking_day,
                      DAYOFWEEK(b.date) AS day_number,
                      HOUR(b.start_time) AS booking_hour,
                      COUNT(*) AS total_bookings
               FROM booking b
               JOIN turf t ON b.turf_id = t.turf_id
               WHERE t.owner_id = ?
                 AND b.status = 'CONFIRMED'
               GROUP BY DAYNAME(b.date),
                        DAYOFWEEK(b.date),
                        HOUR(b.start_time)
               ORDER BY total_bookings DESC,
                        day_number,
                        booking_hour
               LIMIT 5";

$busiest_stmt= $conn->prepare($busiest_sql);
$busiest_stmt->bind_param('i', $user_id);
$busiest_stmt->execute();

$busiest_hours= $busiest_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$busiest_stmt->close();

//calculate the number of confirmed and cancelled bookings.
$rate_sql= "SELECT
                SUM(CASE WHEN b.status = 'CANCELLED'
                    THEN 1 ELSE 0 END) AS cancelled_bookings,
                SUM(CASE WHEN b.status = 'CONFIRMED'
                    THEN 1 ELSE 0 END) AS confirmed_bookings
            FROM booking b
            JOIN turf t ON b.turf_id = t.turf_id
            WHERE t.owner_id = ?";

$rate_stmt= $conn->prepare($rate_sql);
$rate_stmt->bind_param('i', $user_id);
$rate_stmt->execute();

$rate_result= $rate_stmt->get_result()->fetch_assoc();

$rate_stmt->close();

$cancelled_count= (int)($rate_result['cancelled_bookings'] ?? 0);
$confirmed_count= (int)($rate_result['confirmed_bookings'] ?? 0);

$total_bookings= $cancelled_count + $confirmed_count;

$cancellation_rate= 0;

if ($total_bookings> 0) {
    $cancellation_rate= ($cancelled_count / $total_bookings) * 100;
}

//count the owner's courts.
$court_sql= "SELECT COUNT(*) AS total_courts
             FROM court c
             JOIN turf t ON c.turf_id = t.turf_id
             WHERE t.owner_id = ?";

$court_stmt= $conn->prepare($court_sql);
$court_stmt->bind_param('i', $user_id);
$court_stmt->execute();

$court_result= $court_stmt->get_result()->fetch_assoc();
$total_courts= (int)($court_result['total_courts'] ?? 0);

$court_stmt->close();

//calculate this month's estimated occupancy.
$occupancy_sql= "SELECT COALESCE(
                    SUM(TIMESTAMPDIFF(MINUTE, b.start_time, b.end_time)),
                    0
                 ) AS booked_minutes
                 FROM booking b
                 JOIN turf t ON b.turf_id = t.turf_id
                 WHERE t.owner_id = ?
                   AND b.status = 'CONFIRMED'
                   AND YEAR(b.date) = YEAR(CURDATE())
                   AND MONTH(b.date) = MONTH(CURDATE())";

$occupancy_stmt= $conn->prepare($occupancy_sql);
$occupancy_stmt->bind_param('i', $user_id);
$occupancy_stmt->execute();

$occupancy_result= $occupancy_stmt->get_result()->fetch_assoc();

$booked_minutes= (int)($occupancy_result['booked_minutes'] ?? 0);

$occupancy_stmt->close();

//calculate the total available minutes in this month.
$days_in_month= (int)(new DateTime('last day of this month'))->format('j');

$available_minutes= $total_courts * 24 * $days_in_month * 60;

$occupancy_rate= 0;

if ($available_minutes> 0) {
    $occupancy_rate= ($booked_minutes / $available_minutes) * 100;
}

//prevent the estimated occupancy from exceeding 100%.
$occupancy_rate= min($occupancy_rate, 100);


include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <h2>Owner Dashboard</h2>

    <p>
        Welcome,
        <strong><?= htmlspecialchars($owner['business_name']) ?></strong>.
    </p>

    <hr>

    <h3>Monthly Overview</h3>

    <div class="card">
        <h4>Monthly Revenue</h4>
        <p>
            BDT <?= number_format((float)$monthly_revenue, 2) ?>
        </p>
    </div>

    <div class="card">
        <h4>Total Courts</h4>
        <p><?= $total_courts ?></p>
    </div>

    <div class="card">
        <h4>Occupancy Rate</h4>
        <p><?= number_format($occupancy_rate, 2) ?>%</p>
        <small>
            Estimated using 24 hours of availability per court per day.
            Maintenance periods are not deducted.
        </small>
    </div>

    <div class="card">
        <h4>Cancellation Rate</h4>
        <p><?= number_format($cancellation_rate, 2) ?>%</p>
    </div>

    <hr>

    <h3>Today's Schedule</h3>

    <?php if (empty($today_bookings)): ?>
        <p>No bookings scheduled for today.</p>
    <?php else: ?>
        <?php foreach ($today_bookings as $booking): ?>
            <div class="card">
                <h4>
                    <?= htmlspecialchars($booking['turf_name']) ?>
                    - Court <?= (int)$booking['court_no'] ?>
                </h4>

                <p>
                    Sport: <?= htmlspecialchars($booking['sport']) ?>
                </p>

                <p>
                    Booking:
                    #<?= (int)$booking['booking_id'] ?>
                </p>

                <p>
                    Time:
                    <?= htmlspecialchars(substr($booking['start_time'], 0, 5)) ?>
                    -
                    <?= htmlspecialchars(substr($booking['end_time'], 0, 5)) ?>
                </p>

                <p>
                    Status:
                    <?= htmlspecialchars($booking['status']) ?>
                </p>

                <p>
                    Total Price:
                    BDT <?= number_format((float)$booking['total_price'], 2) ?>
                </p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <hr>

    <h3>Upcoming Confirmed Bookings</h3>

    <?php if (empty($upcoming_bookings)): ?>
        <p>No upcoming confirmed bookings.</p>
    <?php else: ?>
        <?php foreach ($upcoming_bookings as $booking): ?>
            <div class="card">
                <h4>
                    <?= htmlspecialchars($booking['turf_name']) ?>
                    - Court <?= (int)$booking['court_no'] ?>
                </h4>

                <p>
                    Date: <?= htmlspecialchars($booking['date']) ?>
                </p>

                <p>
                    Time:
                    <?= htmlspecialchars(substr($booking['start_time'], 0, 5)) ?>
                    -
                    <?= htmlspecialchars(substr($booking['end_time'], 0, 5)) ?>
                </p>

                <p>
                    Price:
                    BDT <?= number_format((float)$booking['total_price'], 2) ?>
                </p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <hr>

    <h3>Cancelled Bookings</h3>

    <?php if (empty($cancelled_bookings)): ?>
        <p>No cancelled bookings.</p>
    <?php else: ?>
        <?php foreach ($cancelled_bookings as $booking): ?>
            <div class="card">
                <h4>
                    <?= htmlspecialchars($booking['turf_name']) ?>
                    - Court <?= (int)$booking['court_no'] ?>
                </h4>

                <p>
                    Booking:
                    #<?= (int)$booking['booking_id'] ?>
                </p>

                <p>
                    Date: <?= htmlspecialchars($booking['date']) ?>
                </p>

                <p>
                    Sport: <?= htmlspecialchars($booking['sport']) ?>
                </p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <hr>

    <h3>Payment Information</h3>

    <?php if (empty($payments)): ?>
        <p>No payment records found.</p>
    <?php else: ?>
        <?php foreach ($payments as $payment): ?>
            <div class="card">
                <h4>
                    Payment #<?= (int)$payment['payment_id'] ?>
                </h4>

                <p>
                    Turf: <?= htmlspecialchars($payment['turf_name']) ?>
                </p>

                <p>
                    Booking:
                    #<?= (int)$payment['booking_id'] ?>
                </p>

                <p>
                    Amount:
                    BDT <?= number_format((float)$payment['amount'], 2) ?>
                </p>

                <p>
                    Type: <?= htmlspecialchars($payment['type']) ?>
                </p>

                <p>
                    Method: <?= htmlspecialchars($payment['method']) ?>
                </p>

                <p>
                    Paid At: <?= htmlspecialchars($payment['paid_at']) ?>
                </p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <hr>

    <h3>Busiest Days and Booking Hours</h3>

    <?php if (empty($busiest_hours)): ?>
        <p>No confirmed bookings have been recorded yet.</p>
    <?php else: ?>
        <?php foreach ($busiest_hours as $hour): ?>
            <div class="card">
                <p>
                    <strong>
                        <?= htmlspecialchars($hour['booking_day']) ?>
                        -
                        <?= sprintf('%02d:00', (int)$hour['booking_hour']) ?>
                    </strong>
                    -
                    <?= (int)$hour['total_bookings'] ?> bookings
                </p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <hr>

    <a href="my_turfs.php" class="btn btn-secondary">
        Back to My Turfs
    </a>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
