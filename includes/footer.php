<?php
/* =====================================================================
   TurfMate shared footer (PHP)
   Put at the very bottom of every page:

       <?php include __DIR__ . '/includes/footer.php'; ?>
   ===================================================================== */
?>
</main>

<footer class="footer">
    <div class="container">
        <div class="footer-grid">
            <div>
                <div class="footer-brand">TurfMate</div>
                <p>Book turfs, find players and run tournaments in Dhaka.</p>
            </div>
            <div>
                <h4>Players</h4>
                <ul>
                    <li><a href="<?= BASE_URL ?>/find_turf.php">Find a turf</a></li>
                    <li><a href="<?= BASE_URL ?>/open_matches.php">Open matches</a></li>
                    <li><a href="<?= BASE_URL ?>/my_bookings.php">My bookings</a></li>
                </ul>
            </div>
            <div>
                <h4>Turf owners</h4>
                <ul>
                    <li><a href="<?= BASE_URL ?>/my_turfs.php">My turfs</a></li>
                    <li><a href="<?= BASE_URL ?>/owner_dashboard.php">Dashboard</a></li>
                </ul>
            </div>
            <div>
                <h4>Organisers</h4>
                <ul>
                    <li><a href="<?= BASE_URL ?>/tournaments.php">Tournaments</a></li>
                    <li><a href="<?= BASE_URL ?>/my_tournaments.php">My tournaments</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">TurfMate, database course project</div>
    </div>
</footer>

</body>
</html>
