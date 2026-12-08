<?php
/* =====================================================================
   Example page: copy this file to start any new page.
   1. Set the page title and which navbar link is active.
   2. Write ONLY your page content between the header and footer.
   ===================================================================== */
$page_title  = 'Tournaments';
$active_page = 'tournaments';
// $extra_css = 'tournament.css';   // optional: your own CSS file inside assets/
include __DIR__ . '/includes/header.php';
?>

<div class="container">
    <div class="page-header">
        <div>
            <h1>Tournaments</h1>
            <p>Leagues and knockouts you can enter with your team.</p>
        </div>
        <a class="btn btn-primary" href="#">Create a tournament</a>
    </div>

    <!-- your feature goes here: forms, tables, cards from the style guide -->
    <div class="empty-state">
        <h3>No tournaments yet</h3>
        <p>When an organiser creates a tournament, it will show up here.</p>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
