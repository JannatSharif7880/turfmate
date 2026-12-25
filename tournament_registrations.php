<?php
/* Feature 11 (Person D): the organiser approves or rejects team requests.
   Open as tournament_registrations.php?id=2 (from My tournaments). */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/team_functions.php';

$id = (int) ($_GET['id'] ?? 0);

if (empty($_SESSION['user_id'])) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in as an organiser to manage registrations.'];
    header('Location: login.php');
    exit;
}

$t = $id > 0 ? get_tournament($id) : null;

// only the organiser who created this tournament can see its requests
if ($t === null || !is_organiser() || (int) $t['organiser_id'] !== (int) $_SESSION['user_id']) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'You can only manage registrations for your own tournaments.'];
    header('Location: my_tournaments.php');
    exit;
}

$started = date('Y-m-d') >= $t['start_date'];
$has_fixtures = tournament_has_fixtures($id);   // fixtures made: the list of teams is final

/* ---------- Approve / Reject buttons ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $team_id = (int) ($_POST['team_id'] ?? 0);
    $action  = $_POST['action'] ?? '';
    $team    = get_team($team_id);
    $name    = $team ? $team['team_name'] : 'That team';

    if ($started) {
        $flash = ['type' => 'error', 'text' => 'The tournament has started, so requests can no longer change.'];
    } elseif ($has_fixtures && $action === 'approve') {
        $flash = ['type' => 'error', 'text' => 'The fixtures are already made, so no more teams can be approved. You can still reject waiting requests.'];
    } elseif ($action === 'approve') {
        $squad = count(get_team_members($team_id));
        if ($t['places_left'] <= 0) {
            $flash = ['type' => 'error', 'text' => 'All ' . $t['max_teams'] . ' places are taken. Reject a request or keep it waiting.'];
        } elseif ($squad < $t['min_team_size'] || $squad > $t['max_team_size']) {
            $flash = ['type' => 'error', 'text' => $name . ' now has ' . $squad . ' players, outside the ' . $t['min_team_size'] . ' to ' . $t['max_team_size'] . ' limit. Ask the captain to fix the squad first.'];
        } elseif (decide_registration($team_id, $id, 'APPROVED')) {
            $flash = ['type' => 'success', 'text' => $name . ' is approved and takes a place in the tournament.'];
        } else {
            $flash = ['type' => 'warning', 'text' => $name . ' was not waiting for a decision.'];
        }
    } elseif ($action === 'reject') {
        $flash = decide_registration($team_id, $id, 'REJECTED')
            ? ['type' => 'success', 'text' => $name . ' is rejected.']
            : ['type' => 'warning', 'text' => $name . ' was not waiting for a decision.'];
    } else {
        $flash = ['type' => 'error', 'text' => 'Unknown action.'];
    }

    $_SESSION['flash'] = $flash;
    header('Location: tournament_registrations.php?id=' . $id);
    exit;
}

$regs = get_tournament_registrations($id);
$groups = ['PENDING' => [], 'APPROVED' => [], 'REJECTED' => []];
foreach ($regs as $r) {
    $groups[$r['reg_status']][] = $r;
}

$page_title  = 'Registrations: ' . $t['t_name'];
$active_page = 'my_tournaments';
$extra_css   = 'tournament.css';
include __DIR__ . '/includes/header.php';

/* one table of requests; $with_buttons adds Approve / Reject */
function registration_table(array $rows, array $t, bool $with_buttons): void { ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Team</th><th>Captain</th><th class="num">Players</th><th>Requested</th><th>Fee</th>
                    <?php if ($with_buttons): ?><th class="actions"></th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r):
                    $size_ok = $r['squad_size'] >= $t['min_team_size'] && $r['squad_size'] <= $t['max_team_size'];
                ?>
                    <tr>
                        <td><strong><?= e($r['team_name']) ?></strong></td>
                        <td><?= e($r['captain']) ?><br><span class="text-small text-muted"><?= e($r['captain_phone']) ?></span></td>
                        <td class="num">
                            <?= (int) $r['squad_size'] ?>
                            <?php if (!$size_ok): ?><br><span class="text-small text-danger">Needs <?= (int) $t['min_team_size'] ?> to <?= (int) $t['max_team_size'] ?></span><?php endif; ?>
                        </td>
                        <td><?= e(format_date($r['reg_date'])) ?></td>
                        <td><?= $r['fee_paid'] ? 'Paid' : '<span class="text-muted">Not paid</span>' ?></td>
                        <?php if ($with_buttons): ?>
                            <td class="actions">
                                <form method="post" class="decision">
                                    <input type="hidden" name="team_id" value="<?= (int) $r['team_id'] ?>">
                                    <button class="btn btn-primary btn-sm" name="action" value="approve" type="submit"
                                        <?= ($t['places_left'] <= 0 || !$size_ok || !empty($GLOBALS['has_fixtures'])) ? 'disabled' : '' ?>>Approve</button>
                                    <button class="btn btn-danger btn-sm" name="action" value="reject" type="submit">Reject</button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php }
?>

<div class="container">

    <p class="text-small"><a href="my_tournaments.php">Back to my tournaments</a></p>

    <div class="page-header">
        <div>
            <h1>Registrations</h1>
            <p><?= e($t['t_name']) ?>, <?= e(format_date_range($t['start_date'], $t['end_date'])) ?>. Teams need <?= (int) $t['min_team_size'] ?> to <?= (int) $t['max_team_size'] ?> players.</p>
        </div>
        <a class="btn btn-secondary" href="tournament.php?id=<?= $id ?>">View tournament page</a>
    </div>

    <div class="places places-lg" aria-label="<?= $t['max_teams'] - $t['places_left'] ?> of <?= (int) $t['max_teams'] ?> places taken">
        <div class="places-bar"><span style="width: <?= places_taken_pct($t) ?>%"></span></div>
        <div class="places-text"><strong><?= $t['max_teams'] - $t['places_left'] ?></strong> of <?= (int) $t['max_teams'] ?> places taken, <?= max(0, (int) $t['places_left']) ?> left</div>
    </div>

    <?php if ($started): ?>
        <div class="alert alert-info">The tournament has started on <?= e(format_date($t['start_date'])) ?>, so the list of teams is final.</div>
    <?php elseif ($has_fixtures && $groups['PENDING']): ?>
        <div class="alert alert-warning">The fixtures are already made, so the requests still waiting can only be rejected.</div>
    <?php elseif ($t['places_left'] <= 0 && $groups['PENDING']): ?>
        <div class="alert alert-warning">All places are taken. The requests still waiting can only be rejected.</div>
    <?php endif; ?>

    <section class="section">
        <div class="section-title"><h2>Waiting for you (<?= count($groups['PENDING']) ?>)</h2></div>
        <?php if (empty($groups['PENDING'])): ?>
            <p class="text-muted">No requests are waiting.</p>
        <?php else: ?>
            <?php registration_table($groups['PENDING'], $t, !$started); ?>
        <?php endif; ?>
    </section>

    <section class="section">
        <div class="section-title"><h2>Approved (<?= count($groups['APPROVED']) ?>)</h2></div>
        <?php if (empty($groups['APPROVED'])): ?>
            <p class="text-muted">No teams approved yet.</p>
        <?php else: ?>
            <?php registration_table($groups['APPROVED'], $t, false); ?>
        <?php endif; ?>
    </section>

    <?php if ($groups['REJECTED']): ?>
        <section class="section">
            <div class="section-title"><h2>Rejected (<?= count($groups['REJECTED']) ?>)</h2></div>
            <?php registration_table($groups['REJECTED'], $t, false); ?>
        </section>
    <?php endif; ?>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
