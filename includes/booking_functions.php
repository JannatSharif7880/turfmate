<?php


$page_title= 'Turf Details';
$active_page= 'find_turf';

require_once __DIR__ . '/includes/turf_functions.php';

//get the turf ID from the URL.
$turf_id= isset($_GET['id']) ? (int) $_GET['id'] : 0;

//retrieve turf information.
$turf= null;
$courts= [];
$pricing= [];

if ($turf_id> 0) {

    $turf= get_turf_details($conn, $turf_id);

    if ($turf!==null) {
        //retrieve all courts belonging to this turf.
        $courts= get_turf_courts($conn, $turf_id);

        //retrieve pricing for each court.
        foreach ($courts as $court) {
            $court_no= $court['court_no'];
            $pricing[$court_no]= get_court_pricing($conn, $turf_id, $court_no);
        }
    }
}

include __DIR__ . '/includes/header.php';
?>


<div class="container">
    <?php if ($turf===null): ?>
        <div class="empty-state">
            <h3>Turf not found</h3>
            <p>The turf you are looking for does not exist.</p>

            <a href="find_turf.php" class="btn btn-primary">
                Back to Find Turf
            </a>
        </div>


    <?php else: ?>
        <div class="page-header">
            <div>
                <h1><?= e($turf['turf_name']) ?></h1>

                <p>
                    <?= e($turf['road']) ?>,
                    <?= e($turf['area']) ?>,
                    <?= e($turf['city']) ?>
                </p>
            </div>
        </div>


        <!-- Turf information -->
        <div class="card">
            <h3>About this Turf</h3>

            <p>
                <strong>Average Rating:</strong>

                <?php if ($turf['avg_rating'] !== null): ?>
                    <?= e($turf['avg_rating']) ?>/5
                    (<?= e($turf['rating_count']) ?> reviews)
                <?php else: ?>
                    No ratings yet
                <?php endif; ?>

            </p>

        </div>


        <!-- Facilities -->
        <div class="card">
            <h3>Facilities</h3>

            <ul>
                <?php
                $facilities= [
                    'has_parking' => 'Parking',
                    'has_floodlights' => 'Floodlights',
                    'has_changing_rooms' => 'Changing Rooms',
                    'has_cafe' => 'Cafe',
                    'has_prayer_room' => 'Prayer Room'
                ];

                $has_facility= false;
                ?>

                <?php foreach ($facilities as $column => $facility_name): ?>
                    <?php if (!empty($turf[$column])): ?>
                        <?php $has_facility= true; ?>
                        <li><?= e($facility_name) ?></li>

                    <?php endif; ?>


                <?php endforeach; ?>


                <?php if (!$has_facility): ?>
                    <li>No facility information available.</li>
                <?php endif; ?>

            </ul>

        </div>


        <!-- Courts and pricing -->
        <h2>Available Courts</h2>
        <?php if (empty($courts)): ?>

            <div class="empty-state">
                <p>No courts are currently listed for this turf.</p>
            </div>


        <?php else: ?>
            <div class="turf-list">
                <?php foreach ($courts as $court): ?>
                    <div class="card">
                        <h3>Court <?= e($court['court_no']) ?></h3>

                        <p>
                            <strong>Sport:</strong>
                            <?= e($court['sport']) ?>
                        </p>


                        <p>
                            <strong>Capacity:</strong>
                            <?= e($court['capacity']) ?> players
                        </p>


                        <h4>Pricing</h4>
                        <?php if (!empty($pricing[$court['court_no']])): ?>
                            <table>
                                <tr>
                                    <th>Day Type</th>
                                    <th>Start Time</th>
                                    <th>End Time</th>
                                    <th>Rate per Hour</th>
                                </tr>

                                <?php foreach ($pricing[$court['court_no']] as $rate): ?>
                                    <tr>
                                        <td><?= e($rate['day_type']) ?></td>

                                        <td>
                                            <?= e(date('h:i A', strtotime($rate['band_start']))) ?>
                                        </td>

                                        <td>
                                            <?= e(date('h:i A', strtotime($rate['band_end']))) ?>
                                        </td>

                                        <td>
                                            Tk <?= e(number_format((float) $rate['rate'], 2)) ?>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            </table>

                        <?php else: ?>
                            <p>No pricing information available.</p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>


        <a href="book_court.php?turf_id=<?= e($turf['turf_id']) ?>"
            class="btn btn-primary">
            Book a Court
        </a>

        <a href="find_turf.php" class="btn btn-primary">
            Back to Find Turf
        </a>

    <?php endif; ?>

</div>


<?php include __DIR__ . '/includes/footer.php'; ?>

