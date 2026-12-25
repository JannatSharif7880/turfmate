<?php
/* Feature 11 (Person D): a captain enters one of their teams into a tournament.
   Open as register_team.php?id=2 (the "Register your team" button on tournament.php). */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/team_functions.php';

$id = (int) ($_GET['id'] ?? $_POST['tournament_id'] ?? 0);

if (empty($_SESSION['user_id'])) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in as a player to register your team.'];
    header('Location: login.php');
    exit;
}
if (!in_array('player', $_SESSION['roles'] ?? [], true)) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Only players can register teams.'];
    header('Location: tournament.php?id=' . $id);
    exit;
}

$t = $id > 0 ? get_tournament($id) : null;
if ($t === null) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'That tournament does not exist. Pick one from the list.'];
    header('Location: tournaments.php');
    exit;
}

$status = tournament_status($t);
if (!$status['can_register']) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Registration for ' . $t['t_name'] . ' is not open: ' . strtolower($status['label']) . '.'];
    header('Location: tournament.php?id=' . $id);
    exit;
}

$me    = (int) $_SESSION['user_id'];
$teams = get_captain_teams($me);

// work out, for every team this player captains, whether it can enter
foreach ($teams as &$team) {
    $team['problem'] = registration_problem($t, $team);
}
unset($team);

$errors = [];
$chosen = (int) ($_POST['team_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $team = null;
    foreach ($teams as $candidate) {
        if ((int) $candidate['team_id'] === $chosen) $team = $candidate;
    }

    if ($team === null) {
        $errors[] = 'Choose one of the teams you captain.';
    } elseif ($team['problem'] !== null) {
        $errors[] = $team['team_name'] . ' cannot register: ' . $team['problem'];
    }
    if ((float) $t['entry_fee'] > 0 && empty($_POST['agree_fee'])) {
        $errors[] = 'Tick the box to confirm you are paying the ' . format_fee($t['entry_fee']) . ' entry fee.';
    }

    if (empty($errors)) {
        register_team((int) $team['team_id'], $id);
        $_SESSION['flash'] = ['type' => 'success', 'text' => $team['team_name'] . ' is registered for ' . $t['t_name'] . '. The organiser will approve or reject the request.'];
        header('Location: my_teams.php#team-' . (int) $team['team_id']);
        exit;
    }
}

$eligible = array_filter($teams, fn($tm) => $tm['problem'] === null);

$page_title  = 'Register for ' . $t['t_name'];
$active_page = 'tournaments';
$extra_css   = 'tournament.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <p class="text-small"><a href="tournament.php?id=<?= $id ?>">Back to <?= e($t['t_name']) ?></a></p>

    <div class="page-header">
        <div>
            <h1>Register your team</h1>
            <p><?= e($t['t_name']) ?>, <?= e($t['sport']) ?> <?= e(strtolower(TOURNAMENT_FORMATS[$t['format']])) ?>, <?= e(format_date_range($t['start_date'], $t['end_date'])) ?>.</p>
        </div>
    </div>

    <div class="grid grid-4 tournament-stats">
        <div class="stat stat-dark">
            <div class="stat-label">Places left</div>
            <div class="stat-value"><?= (int) $t['places_left'] ?><small>of <?= (int) $t['max_teams'] ?></small></div>
        </div>
        <div class="stat">
            <div class="stat-label">Entry fee per team</div>
            <div class="stat-value"><?php if ((float) $t['entry_fee'] == 0): ?>Free<?php else: ?><?= number_format((float) $t['entry_fee']) ?><small>BDT</small><?php endif; ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">Players per team</div>
            <div class="stat-value"><?= (int) $t['min_team_size'] ?> to <?= (int) $t['max_team_size'] ?></div>
        </div>
        <div class="stat">
            <div class="stat-label">Register by</div>
            <div class="stat-value"><?= e(date('j M', strtotime($t['reg_deadline']))) ?></div>
        </div>
    </div>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php if (empty($teams)): ?>

        <div class="empty-state">
            <h3>You are not the captain of any team</h3>
            <p>Only a team's captain can register it. Create a team and add at least <?= (int) $t['min_team_size'] ?> players, then come back.</p>
            <a class="btn btn-primary" href="my_teams.php">Go to My teams</a>
        </div>

    <?php else: ?>

        <form class="form" method="post" action="register_team.php?id=<?= $id ?>">
            <input type="hidden" name="tournament_id" value="<?= $id ?>">

            <h2 class="form-section">Choose a team</h2>
            <p class="text-muted text-small">Only teams you captain are listed. A team needs <?= (int) $t['min_team_size'] ?> to <?= (int) $t['max_team_size'] ?> players, and nobody in it can already play for another team in this tournament.</p>

            <div class="team-choice">
                <?php foreach ($teams as $team):
                    $ok = $team['problem'] === null;
                    $checked = $ok && ($chosen === (int) $team['team_id'] || count($eligible) === 1);
                ?>
                    <label class="format-option<?= $ok ? '' : ' is-disabled' ?>">
                        <input type="radio" name="team_id" value="<?= (int) $team['team_id'] ?>" <?= $ok ? '' : 'disabled' ?> <?= $checked ? 'checked' : '' ?>>
                        <span>
                            <strong><?= e($team['team_name']) ?></strong>
                            <small><?= (int) $team['squad_size'] ?> <?= (int) $team['squad_size'] === 1 ? 'player' : 'players' ?></small>
                            <?php if (!$ok): ?><small class="choice-problem"><?= e($team['problem']) ?></small><?php endif; ?>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>

            <?php if (empty($eligible)): ?>
                <div class="alert alert-info">None of your teams can register right now. Fix the reason shown under a team, for example by adding players on <a href="my_teams.php">My teams</a>.</div>
            <?php else: ?>
                <?php if ((float) $t['entry_fee'] > 0): ?>
                    <h2 class="form-section">Entry fee</h2>
                    <label class="checkbox">
                        <input type="checkbox" name="agree_fee" value="1" <?= !empty($_POST['agree_fee']) ? 'checked' : '' ?>>
                        I am paying the <?= e(format_fee($t['entry_fee'])) ?> entry fee for my team.
                    </label>
                <?php endif; ?>

                <div class="form-actions">
                    <a class="btn btn-secondary" href="tournament.php?id=<?= $id ?>">Cancel</a>
                    <button class="btn btn-primary" type="submit">Register team</button>
                </div>
            <?php endif; ?>
        </form>

    <?php endif; ?>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
