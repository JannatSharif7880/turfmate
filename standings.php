<?php
/* Feature 12 (Person D): fixtures, results and standings for one tournament.
   Open as standings.php?id=1. Anyone can see it. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/fixture_functions.php';

$id = (int) ($_GET['id'] ?? 0);
$t  = $id > 0 ? get_tournament($id) : null;

if ($t === null) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'That tournament does not exist. Pick one from the list.'];
    header('Location: tournaments.php');
    exit;
}

$fixtures  = get_fixtures($id);
$rounds    = fixtures_by_round($fixtures);
$is_league = $t['format'] === 'LEAGUE';
$standings = $is_league ? get_standings($id) : [];
$is_owner  = is_organiser() && (int) $t['organiser_id'] === (int) ($_SESSION['user_id'] ?? 0);

// knockout: who is still in, and is there a champion?
$survivors = [];
$champion  = null;
if (!$is_league && $fixtures) {
    $left  = get_knockout_survivors($id);
    $names = get_team_names($left);
    foreach ($left as $team_id) $survivors[] = $names[$team_id];
    $all_played = count_fixtures($id)['played'] === count($fixtures);
    if (count($left) === 1 && $all_played) $champion = $survivors[0];
}

$page_title  = 'Fixtures and standings: ' . $t['t_name'];
$active_page = 'tournaments';
$extra_css   = 'tournament.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <p class="text-small"><a href="tournament.php?id=<?= $id ?>">Back to <?= e($t['t_name']) ?></a></p>

    <div class="page-header">
        <div>
            <h1>Fixtures and standings</h1>
            <p><?= e($t['t_name']) ?>, <?= e($t['sport']) ?> <?= e(strtolower(TOURNAMENT_FORMATS[$t['format']])) ?>, <?= e(format_date_range($t['start_date'], $t['end_date'])) ?>.</p>
        </div>
        <?php if ($is_owner): ?>
            <a class="btn btn-accent" href="manage_fixtures.php?id=<?= $id ?>">Manage fixtures and scores</a>
        <?php endif; ?>
    </div>

    <?php if ($champion): ?>
        <div class="champion">
            <span class="champion-label">Champion</span>
            <strong><?= e($champion) ?></strong>
        </div>
    <?php endif; ?>

    <?php if ($is_league): ?>
        <section class="section">
            <div class="section-title"><h2>Standings</h2></div>
            <?php if (empty($standings)): ?>
                <p class="text-muted">The table appears once teams are approved.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table standings">
                        <thead>
                            <tr>
                                <th class="num">#</th><th>Team</th>
                                <th class="num" title="Played">P</th><th class="num" title="Won">W</th>
                                <th class="num" title="Drawn">D</th><th class="num" title="Lost">L</th>
                                <th class="num" title="Goal difference">GD</th><th class="num" title="Points">Pts</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($standings as $row): ?>
                                <tr class="<?= (int) $row['team_rank'] === 1 && $row['played'] > 0 ? 'top-rank' : '' ?>">
                                    <td class="num"><?= (int) $row['team_rank'] ?></td>
                                    <td><strong><?= e($row['team_name']) ?></strong></td>
                                    <td class="num"><?= (int) $row['played'] ?></td>
                                    <td class="num"><?= (int) $row['won'] ?></td>
                                    <td class="num"><?= (int) $row['drawn'] ?></td>
                                    <td class="num"><?= (int) $row['lost'] ?></td>
                                    <td class="num"><?= $row['goal_diff'] > 0 ? '+' : '' ?><?= (int) $row['goal_diff'] ?></td>
                                    <td class="num"><strong><?= (int) $row['points'] ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="text-small text-muted">3 points for a win, 1 for a draw. Teams level on points are split by goal difference.</p>
            <?php endif; ?>
        </section>
    <?php elseif ($survivors && !$champion): ?>
        <section class="section">
            <div class="section-title"><h2>Still in</h2></div>
            <div class="flex chips"><?php foreach ($survivors as $s): ?><span class="chip"><?= e($s) ?></span><?php endforeach; ?></div>
        </section>
    <?php endif; ?>

    <section class="section">
        <div class="section-title"><h2>Fixtures</h2></div>

        <?php if (empty($fixtures)): ?>
            <div class="empty-state">
                <h3>No fixtures yet</h3>
                <p>The organiser schedules the games after registration closes. They will appear here with the court and time.</p>
            </div>
        <?php else: ?>
            <?php foreach ($rounds as $round => $games): ?>
                <h3 class="round-title"><?= e($round) ?></h3>
                <div class="table-wrap">
                    <table class="table fixtures">
                        <tbody>
                            <?php foreach ($games as $f):
                                $played = $f['team_a_goals'] !== null;
                                $a_won  = $played && $f['team_a_goals'] > $f['team_b_goals'];
                                $b_won  = $played && $f['team_b_goals'] > $f['team_a_goals'];
                            ?>
                                <tr>
                                    <td class="when">
                                        <strong><?= e(date('D j M', strtotime($f['date']))) ?></strong><br>
                                        <span class="text-small text-muted"><?= e(format_time($f['start_time'])) ?></span>
                                    </td>
                                    <td class="team team-a<?= $a_won ? ' winner' : '' ?>"><?= e($f['team_a']) ?></td>
                                    <td class="score">
                                        <?php if ($played): ?>
                                            <?= (int) $f['team_a_goals'] ?> <span>to</span> <?= (int) $f['team_b_goals'] ?>
                                        <?php else: ?>
                                            <span class="text-muted">vs</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="team team-b<?= $b_won ? ' winner' : '' ?>"><?= e($f['team_b']) ?></td>
                                    <td class="venue text-small text-muted"><?= e($f['turf_name']) ?>, court <?= (int) $f['court_no'] ?><br><?= e($f['area']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
