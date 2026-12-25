<?php
/* Feature 12 (Person D): the organiser schedules fixtures (each one books a real
   court) and enters scores. Open as manage_fixtures.php?id=1 (from My tournaments). */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/fixture_functions.php';

$id = (int) ($_GET['id'] ?? 0);

if (empty($_SESSION['user_id'])) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in as an organiser to manage fixtures.'];
    header('Location: login.php');
    exit;
}

$t = $id > 0 ? get_tournament($id) : null;
if ($t === null || !is_organiser() || (int) $t['organiser_id'] !== (int) $_SESSION['user_id']) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'You can only manage fixtures for your own tournaments.'];
    header('Location: my_tournaments.php');
    exit;
}

$today      = date('Y-m-d');
$is_league  = $t['format'] === 'LEAGUE';
$approved   = get_approved_team_ids($id);
$counts     = count_fixtures($id);
$courts     = get_courts_for_sport($t['sport']);
$reg_closed = $today > $t['reg_deadline'] || $t['places_left'] <= 0;

// knockout: is the current round finished, and who goes into the next one?
$survivors  = (!$is_league && $counts['total'] > 0) ? get_knockout_survivors($id) : [];
$round_done = $counts['total'] > 0 && $counts['played'] === $counts['total'];
$need_next  = !$is_league && $round_done && count($survivors) > 1;

/* ---------- which games would be scheduled now ---------- */
function planned_rounds(array $t, array $approved, array $survivors, bool $is_league, int $existing): array
{
    if ($existing === 0) {
        return $is_league
            ? league_rounds($approved)
            : [knockout_round_name(count($approved)) => knockout_pairs($approved)];
    }
    return [knockout_round_name(count($survivors)) => knockout_pairs($survivors)];
}

$errors = [];
$form = [
    'court'      => $courts ? $courts[0]['turf_id'] . '-' . $courts[0]['court_no'] : '',
    'first_date' => max($today, $t['start_date']),
    'first_time' => '16:00',
    'minutes'    => '60',
    'per_day'    => '2',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* ----- enter or correct a score ----- */
    if ($action === 'save_score') {
        $match_no = (int) ($_POST['match_no'] ?? 0);
        $a = trim($_POST['goals_a'] ?? '');
        $b = trim($_POST['goals_b'] ?? '');

        if (!ctype_digit($a) || !ctype_digit($b) || (int) $a > 999 || (int) $b > 999) {
            $flash = ['type' => 'error', 'text' => 'Enter both scores as whole numbers, 0 or more.'];
        } elseif (!$is_league && (int) $a === (int) $b) {
            $flash = ['type' => 'error', 'text' => 'A knockout game needs a winner. If it ended level, enter the score after extra time or penalties.'];
        } else {
            save_score($id, $match_no, (int) $a, (int) $b);
            $flash = ['type' => 'success', 'text' => 'Score saved. ' . ($is_league ? 'The standings are updated.' : '')];
        }
        $_SESSION['flash'] = $flash;
        header('Location: manage_fixtures.php?id=' . $id . '#match-' . $match_no);
        exit;
    }

    /* ----- remove all fixtures (only before any score) ----- */
    if ($action === 'clear') {
        if ($counts['played'] > 0) {
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'Scores are already in, so the fixtures can no longer be removed.'];
        } else {
            clear_fixtures($id);
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'All fixtures removed and their court bookings cancelled.'];
        }
        header('Location: manage_fixtures.php?id=' . $id);
        exit;
    }

    /* ----- schedule the fixtures (first time) or the next knockout round ----- */
    if ($action === 'schedule') {
        foreach ($form as $key => $default) {
            $form[$key] = trim((string) ($_POST[$key] ?? ''));
        }

        $court = null;
        foreach ($courts as $c) {
            if ($c['turf_id'] . '-' . $c['court_no'] === $form['court']) $court = $c;
        }

        if ($counts['total'] > 0 && !$need_next) {
            $errors[] = 'Fixtures are already scheduled.';
        }
        if ($counts['total'] === 0 && !$reg_closed) {
            $errors[] = 'Wait until registration closes on ' . format_date($t['reg_deadline']) . ', or until every place is filled.';
        }
        if ($counts['total'] === 0 && count($approved) < 2) {
            $errors[] = 'At least 2 approved teams are needed.';
        }
        if ($court === null) {
            $errors[] = 'Choose a court for the games.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['first_date'])) {
            $errors[] = 'Enter the date of the first game.';
        } elseif ($form['first_date'] < $today) {
            $errors[] = 'The first game cannot be in the past.';
        } elseif ($form['first_date'] < $t['start_date'] || $form['first_date'] > $t['end_date']) {
            $errors[] = 'The first game must be between ' . format_date($t['start_date']) . ' and ' . format_date($t['end_date']) . '.';
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $form['first_time'])) {
            $errors[] = 'Enter the time of the first game each day.';
        }
        if (!ctype_digit($form['minutes']) || (int) $form['minutes'] < 30 || (int) $form['minutes'] > 480) {
            $errors[] = 'A game must last between 30 and 480 minutes.';
        }
        if (!ctype_digit($form['per_day']) || (int) $form['per_day'] < 1 || (int) $form['per_day'] > 10) {
            $errors[] = 'Games per day must be between 1 and 10.';
        }

        if (empty($errors)) {
            $rounds = planned_rounds($t, $approved, $survivors, $is_league, $counts['total']);
            try {
                $made = schedule_fixtures($t, $rounds, [
                    'turf_id'    => (int) $court['turf_id'],
                    'court_no'   => (int) $court['court_no'],
                    'first_date' => $form['first_date'],
                    'first_time' => $form['first_time'],
                    'minutes'    => (int) $form['minutes'],
                    'per_day'    => (int) $form['per_day'],
                ]);
                $_SESSION['flash'] = ['type' => 'success', 'text' => $made . ' ' . ($made === 1 ? 'game' : 'games') . ' scheduled at ' . $court['turf_name'] . ', court ' . $court['court_no'] . '. Each one is a confirmed court booking.'];
                header('Location: manage_fixtures.php?id=' . $id);
                exit;
            } catch (RuntimeException $ex) {
                $errors[] = $ex->getMessage();
            }
        }
    }
}

$fixtures = get_fixtures($id);
$rounds   = fixtures_by_round($fixtures);
$show_scheduler = ($counts['total'] === 0) || $need_next;
$preview = $show_scheduler && ($counts['total'] > 0 || count($approved) >= 2)
    ? planned_rounds($t, $approved, $survivors, $is_league, $counts['total']) : [];
$preview_games = array_sum(array_map('count', $preview));
$names = get_team_names($counts['total'] > 0 ? $survivors : $approved);

if (!$is_league && $counts['total'] > 0 && $round_done && count($survivors) === 1) {
    $champion = get_team_names($survivors)[$survivors[0]];
}

$page_title  = 'Fixtures: ' . $t['t_name'];
$active_page = 'my_tournaments';
$extra_css   = 'tournament.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <p class="text-small"><a href="my_tournaments.php">Back to my tournaments</a></p>

    <div class="page-header">
        <div>
            <h1>Fixtures and scores</h1>
            <p><?= e($t['t_name']) ?>, <?= e($t['sport']) ?> <?= e(strtolower(TOURNAMENT_FORMATS[$t['format']])) ?>, <?= e(format_date_range($t['start_date'], $t['end_date'])) ?>. <?= count($approved) ?> approved <?= count($approved) === 1 ? 'team' : 'teams' ?>.</p>
        </div>
        <a class="btn btn-secondary" href="standings.php?id=<?= $id ?>">View public page</a>
    </div>

    <?php foreach ($errors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>

    <?php if (!empty($champion)): ?>
        <div class="champion"><span class="champion-label">Champion</span><strong><?= e($champion) ?></strong></div>
    <?php endif; ?>

    <?php if ($show_scheduler): ?>
        <section class="section">
            <div class="section-title"><h2><?= $counts['total'] === 0 ? 'Schedule the fixtures' : 'Schedule the next round' ?></h2></div>

            <?php if ($counts['total'] === 0 && !$reg_closed): ?>
                <div class="alert alert-info">Registration is open until <?= e(format_date($t['reg_deadline'])) ?>. You can schedule the fixtures after that, or as soon as every place is filled, so no team is left out.</div>
            <?php elseif ($counts['total'] === 0 && count($approved) < 2): ?>
                <div class="alert alert-info">At least 2 approved teams are needed. <a href="tournament_registrations.php?id=<?= $id ?>">Review registrations</a>.</div>
            <?php elseif (empty($courts)): ?>
                <div class="alert alert-warning">No turf on TurfMate has a <?= e($t['sport']) ?> court yet, so the games cannot be booked.</div>
            <?php else: ?>
                <div class="grid grid-2 schedule-grid">
                    <form class="form" method="post" action="manage_fixtures.php?id=<?= $id ?>">
                        <input type="hidden" name="action" value="schedule">

                        <div class="form-group">
                            <label for="court" class="required">Court</label>
                            <select id="court" name="court">
                                <?php foreach ($courts as $c): $key = $c['turf_id'] . '-' . $c['court_no']; ?>
                                    <option value="<?= e($key) ?>" <?= $key === $form['court'] ? 'selected' : '' ?>><?= e($c['turf_name']) ?>, court <?= (int) $c['court_no'] ?> (<?= e($c['area']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-hint">Only <?= e(strtolower($t['sport'])) ?> courts are listed.</div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="first_date" class="required">First game on</label>
                                <input type="date" id="first_date" name="first_date" value="<?= e($form['first_date']) ?>"
                                       min="<?= e(max($today, $t['start_date'])) ?>" max="<?= e($t['end_date']) ?>">
                            </div>
                            <div class="form-group">
                                <label for="first_time" class="required">First game each day at</label>
                                <input type="time" id="first_time" name="first_time" value="<?= e($form['first_time']) ?>">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label for="minutes" class="required">Each game lasts (minutes)</label>
                                <input type="number" id="minutes" name="minutes" min="30" max="480" step="15" value="<?= e($form['minutes']) ?>">
                            </div>
                            <div class="form-group">
                                <label for="per_day" class="required">Games per day</label>
                                <input type="number" id="per_day" name="per_day" min="1" max="10" value="<?= e($form['per_day']) ?>">
                            </div>
                        </div>

                        <p class="text-small text-muted">Games go into back-to-back slots. A slot is skipped if the court is closed then, already booked, or under maintenance. Nothing is saved unless every game fits before <?= e(format_date($t['end_date'])) ?>.</p>

                        <div class="form-actions">
                            <button class="btn btn-primary" type="submit">Book courts and schedule <?= $preview_games ?> <?= $preview_games === 1 ? 'game' : 'games' ?></button>
                        </div>
                    </form>

                    <div class="panel">
                        <h3>Games to be scheduled</h3>
                        <?php foreach ($preview as $round => $pairs): ?>
                            <p class="preview-round"><strong><?= e($round) ?></strong></p>
                            <ul class="preview-list">
                                <?php foreach ($pairs as [$a, $b]): ?>
                                    <li><?= e($names[$a] ?? '') ?> <span class="text-muted">vs</span> <?= e($names[$b] ?? '') ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endforeach; ?>
                        <?php
                            $playing = [];
                            foreach ($preview as $pairs) foreach ($pairs as $p) { $playing[] = $p[0]; $playing[] = $p[1]; }
                            $pool = $counts['total'] > 0 ? $survivors : $approved;
                            $bye  = !$is_league ? array_diff($pool, $playing) : [];
                        ?>
                        <?php foreach ($bye as $b): ?>
                            <p class="text-small text-muted"><?= e($names[$b]) ?> goes through to the next round without playing (odd number of teams).</p>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($fixtures): ?>
        <section class="section">
            <div class="section-title">
                <h2>Scores</h2>
            </div>
            <p class="text-muted text-small">
                <?= $counts['played'] ?> of <?= $counts['total'] ?> games have a score.
                <?= $is_league ? 'The standings update as soon as you save a score.' : 'A knockout game needs a winner.' ?>
                You can correct a score by saving it again.
            </p>

            <?php foreach ($rounds as $round => $games): ?>
                <h3 class="round-title"><?= e($round) ?></h3>
                <div class="table-wrap">
                    <table class="table fixtures">
                        <tbody>
                            <?php foreach ($games as $f): ?>
                                <tr id="match-<?= (int) $f['match_no'] ?>">
                                    <td class="when">
                                        <strong><?= e(date('D j M', strtotime($f['date']))) ?></strong><br>
                                        <span class="text-small text-muted"><?= e(format_time($f['start_time'])) ?>, <?= e($f['turf_name']) ?> court <?= (int) $f['court_no'] ?></span>
                                    </td>
                                    <td colspan="3">
                                        <form class="score-form" method="post" action="manage_fixtures.php?id=<?= $id ?>">
                                            <input type="hidden" name="action" value="save_score">
                                            <input type="hidden" name="match_no" value="<?= (int) $f['match_no'] ?>">
                                            <label class="team team-a" for="a-<?= (int) $f['match_no'] ?>"><?= e($f['team_a']) ?></label>
                                            <input type="number" id="a-<?= (int) $f['match_no'] ?>" name="goals_a" min="0" max="999" value="<?= e((string) $f['team_a_goals']) ?>" aria-label="<?= e($f['team_a']) ?> score">
                                            <span class="text-muted">to</span>
                                            <input type="number" name="goals_b" min="0" max="999" value="<?= e((string) $f['team_b_goals']) ?>" aria-label="<?= e($f['team_b']) ?> score">
                                            <span class="team team-b"><?= e($f['team_b']) ?></span>
                                            <button class="btn btn-<?= $f['team_a_goals'] === null ? 'primary' : 'secondary' ?> btn-sm" type="submit"><?= $f['team_a_goals'] === null ? 'Save score' : 'Update' ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>

            <?php if ($counts['played'] === 0): ?>
                <form method="post" action="manage_fixtures.php?id=<?= $id ?>" class="clear-form">
                    <input type="hidden" name="action" value="clear">
                    <button class="btn btn-outline btn-sm" type="submit">Remove all fixtures and free the courts</button>
                    <span class="text-small text-muted">Only possible before any score is entered.</span>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
