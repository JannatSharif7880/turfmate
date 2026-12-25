<?php
/* Features 10 and 11 (Person D): the organiser's own tournaments, with links to approve
   team registrations (feature 11). Fixtures and scores (feature 12) link from here too. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/tournament_functions.php';

if (empty($_SESSION['user_id'])) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in as an organiser to see your tournaments.'];
    header('Location: login.php');
    exit;
}
if (!is_organiser()) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Only organiser accounts have tournaments to manage.'];
    header('Location: tournaments.php');
    exit;
}

$tournaments = get_organiser_tournaments((int) $_SESSION['user_id']);

$page_title  = 'My tournaments';
$active_page = 'my_tournaments';
$extra_css   = 'tournament.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <div class="page-header">
        <div>
            <h1>My tournaments</h1>
            <p>Tournaments you organise, with the teams approved so far and requests waiting for you.</p>
        </div>
        <a class="btn btn-accent" href="create_tournament.php">Create a tournament</a>
    </div>

    <?php if (empty($tournaments)): ?>

        <div class="empty-state">
            <h3>You have not created a tournament yet</h3>
            <p>Set the sport, format, dates and fee, and teams can start registering straight away.</p>
            <a class="btn btn-primary" href="create_tournament.php">Create a tournament</a>
        </div>

    <?php else: ?>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Tournament</th>
                        <th>Dates</th>
                        <th>Status</th>
                        <th class="num">Teams</th>
                        <th class="num">Waiting</th>
                        <th class="actions"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tournaments as $t):
                        $status = tournament_status($t);
                        $taken  = $t['max_teams'] - $t['places_left'];
                    ?>
                        <tr>
                            <td>
                                <strong><?= e($t['t_name']) ?></strong><br>
                                <span class="text-small text-muted"><?= e($t['sport']) ?>, <?= e(strtolower(TOURNAMENT_FORMATS[$t['format']])) ?></span>
                            </td>
                            <td><?= e(format_date_range($t['start_date'], $t['end_date'])) ?></td>
                            <td><span class="badge <?= $status['badge'] ?>"><?= e($status['label']) ?></span></td>
                            <td class="num"><?= $taken ?> / <?= (int) $t['max_teams'] ?></td>
                            <td class="num">
                                <?php if ($t['pending_count'] > 0): ?>
                                    <strong><?= (int) $t['pending_count'] ?></strong>
                                <?php else: ?>
                                    <span class="text-muted">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions">
                                <a class="btn btn-<?= $t['pending_count'] > 0 ? 'primary' : 'secondary' ?> btn-sm" href="tournament_registrations.php?id=<?= (int) $t['tournament_id'] ?>">Registrations</a>
                                <a class="btn btn-secondary btn-sm" href="manage_fixtures.php?id=<?= (int) $t['tournament_id'] ?>">Fixtures</a>
                                <a class="btn btn-secondary btn-sm" href="tournament.php?id=<?= (int) $t['tournament_id'] ?>">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
