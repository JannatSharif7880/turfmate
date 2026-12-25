<?php
/* Feature 10 (Person D): one tournament's details. Open as tournament.php?id=1
   Links to register_team.php (feature 11) and standings.php (feature 12). */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/fixture_functions.php';

$id = (int) ($_GET['id'] ?? 0);
$t  = $id > 0 ? get_tournament($id) : null;

if ($t === null) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'That tournament does not exist. Pick one from the list.'];
    header('Location: tournaments.php');
    exit;
}

$status = tournament_status($t);
$teams  = get_approved_teams($id);
$closes = days_until($t['reg_deadline']);
$taken  = $t['max_teams'] - $t['places_left'];
$fixture_count = count_fixtures($id)['total'];

$format_rules = [
    'LEAGUE'   => 'Every team plays every other team once. A win is worth 3 points and a draw 1. The team with the most points wins.',
    'KNOCKOUT' => 'Teams are drawn into pairs. The winner of each game goes through to the next round and the loser is out.',
];

$page_title  = $t['t_name'];
$active_page = 'tournaments';
$extra_css   = 'tournament.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <p class="text-small"><a href="tournaments.php">Back to tournaments</a></p>

    <div class="page-header">
        <div>
            <h1><?= e($t['t_name']) ?></h1>
            <p>
                <?= e($t['sport']) ?> <?= e(strtolower(TOURNAMENT_FORMATS[$t['format']])) ?>,
                <?= e(format_date_range($t['start_date'], $t['end_date'])) ?>.
                Run by <?= e($t['organiser_name']) ?>.
            </p>
            <span class="badge <?= $status['badge'] ?>"><?= e($status['label']) ?></span>
        </div>

        <?php if ($status['can_register']): ?>
            <!-- register_team.php is feature 11 -->
            <a class="btn btn-accent" href="register_team.php?id=<?= (int) $t['tournament_id'] ?>">Register your team</a>
        <?php elseif ($fixture_count > 0 || in_array($status['key'], ['in_progress', 'finished'], true)): ?>
            <!-- standings.php is feature 12 -->
            <a class="btn btn-primary" href="standings.php?id=<?= (int) $t['tournament_id'] ?>">Fixtures and standings</a>
        <?php endif; ?>
    </div>

    <?php if ($status['key'] === 'full'): ?>
        <div class="alert alert-info">All <?= (int) $t['max_teams'] ?> places are taken. If a team withdraws before <?= e(format_date($t['reg_deadline'])) ?>, a place opens again.</div>
    <?php elseif ($status['key'] === 'closed'): ?>
        <div class="alert alert-info">Registration closed on <?= e(format_date($t['reg_deadline'])) ?>. The tournament starts on <?= e(format_date($t['start_date'])) ?>.</div>
    <?php endif; ?>

    <div class="grid grid-4 tournament-stats">
        <div class="stat stat-dark">
            <div class="stat-label">Places left</div>
            <div class="stat-value"><?= max(0, (int) $t['places_left']) ?><small>of <?= (int) $t['max_teams'] ?></small></div>
        </div>
        <div class="stat">
            <div class="stat-label">Entry fee per team</div>
            <div class="stat-value">
                <?php if ((float) $t['entry_fee'] == 0): ?>Free<?php else: ?><?= number_format((float) $t['entry_fee']) ?><small>BDT</small><?php endif; ?>
            </div>
        </div>
        <div class="stat">
            <div class="stat-label">Registration closes</div>
            <div class="stat-value"><?= e(date('j M', strtotime($t['reg_deadline']))) ?></div>
            <?php if ($status['can_register'] && $closes): ?>
                <div class="text-small text-muted"><?= e(ucfirst($closes)) ?></div>
            <?php endif; ?>
        </div>
        <div class="stat">
            <div class="stat-label">Players per team</div>
            <div class="stat-value"><?= (int) $t['min_team_size'] ?> to <?= (int) $t['max_team_size'] ?></div>
        </div>
    </div>

    <section class="section">
        <div class="panel how-it-works">
            <h2>How it works</h2>
            <p><strong><?= e(TOURNAMENT_FORMATS[$t['format']]) ?>.</strong> <?= e($format_rules[$t['format']]) ?></p>
            <dl class="facts">
                <dt>Dates</dt>
                <dd><?= e(format_date($t['start_date'])) ?> to <?= e(format_date($t['end_date'])) ?></dd>
                <dt>Register by</dt>
                <dd><?= e(format_date($t['reg_deadline'])) ?></dd>
                <dt>Team size</dt>
                <dd><?= (int) $t['min_team_size'] ?> to <?= (int) $t['max_team_size'] ?> players, including the captain</dd>
                <dt>Entry fee</dt>
                <dd><?= e(format_fee($t['entry_fee'])) ?>, paid by the captain when registering</dd>
                <dt>Organiser</dt>
                <dd><?= e($t['organiser_name']) ?></dd>
            </dl>
        </div>
    </section>

    <section class="section">
        <div class="section-title"><h2>Teams in this tournament</h2></div>
        <div class="places places-lg" aria-label="<?= $taken ?> of <?= (int) $t['max_teams'] ?> places taken">
            <div class="places-bar"><span style="width: <?= places_taken_pct($t) ?>%"></span></div>
            <div class="places-text"><strong><?= $taken ?></strong> of <?= (int) $t['max_teams'] ?> places taken. Only teams the organiser has approved take a place.</div>
        </div>

        <?php if (empty($teams)): ?>
            <div class="empty-state">
                <h3>No teams approved yet</h3>
                <?php if ($status['can_register']): ?>
                    <p>Be the first. Captains can register their team until <?= e(format_date($t['reg_deadline'])) ?>.</p>
                    <a class="btn btn-primary" href="register_team.php?id=<?= (int) $t['tournament_id'] ?>">Register your team</a>
                <?php else: ?>
                    <p>No teams were approved for this tournament.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Team</th><th>Captain</th><th class="num">Players</th><th>Registered</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($teams as $team): ?>
                            <tr>
                                <td><?= e($team['team_name']) ?></td>
                                <td><?= e($team['captain']) ?></td>
                                <td class="num"><?= (int) $team['squad_size'] ?></td>
                                <td><?= e(format_date($team['reg_date'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
