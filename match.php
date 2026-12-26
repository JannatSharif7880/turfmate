<?php
/* Features 7, 8 and 9 (Person C): one match. Open as match.php?id=101
   Players join or leave here. The host answers requests and marks attendance.
   After the match, everyone who played rates each other. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/match_functions.php';

$id = (int) ($_GET['id'] ?? 0);
$m  = $id > 0 ? get_match($id) : null;

if ($m === null) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'That match does not exist. Pick one from the list.'];
    header('Location: open_matches.php');
    exit;
}

$my_id = is_player() ? (int) $_SESSION['user_id'] : 0;

// ---- buttons: each one sends an "action" ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action'] ?? '';
    $player_id = (int) ($_POST['player_id'] ?? 0);

    try {
        if ($my_id === 0) {
            throw new DomainException('Log in as a player first.');
        }

        switch ($action) {
            case 'join':
                $text = request_to_join($id, $my_id) === 'WAITLISTED'
                    ? 'You are on the waitlist.'
                    : 'Request sent. The host will accept or reject it.';
                break;

            case 'leave':
                leave_match($id, $my_id);
                $text = 'You are no longer in this match.';
                break;

            case 'accept':
            case 'reject':
                answer_request($id, $my_id, $player_id, $action === 'accept');
                $text = $action === 'accept' ? 'Player accepted.' : 'Request rejected.';
                break;

            case 'attendance':
                $attendance = [];
                foreach ((array) ($_POST['came'] ?? []) as $pid => $came) {
                    if ($came === '1' || $came === '0') {
                        $attendance[(int) $pid] = $came === '1';
                    }
                }
                if (!$attendance) {
                    throw new DomainException('Choose who came before saving.');
                }
                mark_attendance($id, $my_id, $attendance);
                $text = 'Attendance saved.';
                break;

            case 'rate':
                $scores = [];
                foreach (['punctuality', 'teamwork', 'behaviour'] as $part) {
                    $score = (int) ($_POST[$part] ?? 0);
                    if ($score < 1 || $score > 5) {
                        throw new DomainException('Give a score from 1 to 5 for punctuality, teamwork and behaviour.');
                    }
                    $scores[] = $score;
                }
                rate_player($id, $my_id, $player_id, ...$scores);
                $text = 'Rating saved.';
                break;

            default:
                throw new DomainException('That action is not available.');
        }
        $_SESSION['flash'] = ['type' => 'success', 'text' => $text];
    } catch (DomainException $ex) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => $ex->getMessage()];
    }
    header('Location: match.php?id=' . $id);
    exit;
}

// ---- what this visitor can see and do ----
$is_host   = $my_id !== 0 && $my_id === (int) $m['host_id'];
$my_status = $my_id !== 0 && !$is_host ? get_request_status($id, $my_id) : null;
$cancelled = match_is_cancelled($m);
$upcoming  = !$cancelled && !$m['has_started'];
$ended     = !$cancelled && $m['has_ended'];
$is_full   = $m['status'] === 'FULL';
$left      = max(0, (int) $m['spots_left']);

$players  = get_accepted_players($id);
$requests = $is_host && $upcoming ? get_waiting_requests($id) : [];

// Only people who really played can rate: the host, or a player marked as present.
$co_players = $ended && $my_id !== 0 ? get_co_players($id, $my_id) : [];
$i_played   = in_array($my_id, array_map('intval', array_column($co_players, 'user_id')), true);
$co_players = $i_played ? array_filter($co_players, fn($p) => (int) $p['user_id'] !== $my_id) : [];

$my_reliability = $my_id !== 0 ? get_reliability($my_id) : null;
$too_low        = $my_reliability !== null && $m['min_reliability'] !== null
                  && $my_reliability < (float) $m['min_reliability'];

$badge = match_badge($m);
$skill = fn($p) => SKILL_LEVELS[$p['skill_level']] ?? $p['skill_level'];

$page_title  = $m['turf_name'] . ' match';
$active_page = 'matches';
$extra_css   = 'matches.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <p class="back-link"><a href="open_matches.php">Back to matches</a></p>

    <div class="split split-match">
        <div>
            <img class="match-cover" src="<?= BASE_URL ?>/assets/img/<?= match_image($m) ?>" alt="">

            <div class="match-title">
                <span class="badge <?= $badge[0] ?>"><?= e($badge[1]) ?></span>
                <h1><?= e($m['sport']) ?> at <?= e($m['turf_name']) ?></h1>
                <p><?= e(date('l j F Y', strtotime($m['date']))) ?>, <?= e(format_match_time($m['start_time'], $m['end_time'])) ?></p>
            </div>

            <?php if ($is_host && $upcoming): ?>
                <section class="block">
                    <div class="block-head">
                        <h2>Requests to join</h2>
                        <p>
                            <?php if (empty($requests)): ?>
                                Nobody is waiting for an answer.
                            <?php elseif ($is_full): ?>
                                The match is full. If a player leaves, the first person here gets the place.
                            <?php else: ?>
                                <?= $left ?> <?= $left === 1 ? 'place' : 'places' ?> left. The match closes when the last one is filled.
                            <?php endif; ?>
                        </p>
                    </div>
                    <ul class="rows">
                        <?php foreach ($requests as $p): ?>
                            <li>
                                <div class="person">
                                    <span class="avatar"><?= e(initials($p['player_name'])) ?></span>
                                    <div>
                                        <div class="person-name"><a href="profile.php?id=<?= (int) $p['user_id'] ?>"><?= e($p['player_name']) ?></a></div>
                                        <div class="person-note"><?= e($skill($p)) ?>, reliability <?= round((float) $p['reliability']) ?></div>
                                    </div>
                                </div>
                                <form class="row-actions" method="post" action="match.php?id=<?= $id ?>">
                                    <input type="hidden" name="player_id" value="<?= (int) $p['user_id'] ?>">
                                    <?php if ($p['req_status'] === 'WAITLISTED'): ?>
                                        <span class="badge badge-waitlisted">Waitlisted</span>
                                    <?php endif; ?>
                                    <button class="btn btn-secondary btn-sm" name="action" value="reject">Reject</button>
                                    <?php if (!$is_full): ?>
                                        <button class="btn btn-primary btn-sm" name="action" value="accept">Accept</button>
                                    <?php endif; ?>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <?php if ($is_host && $ended && $players): ?>
                <section class="block">
                    <form method="post" action="match.php?id=<?= $id ?>">
                        <div class="block-head">
                            <h2>Who came?</h2>
                            <p>A no-show lowers that player's reliability score. Players can rate each other once you save this.</p>
                        </div>
                        <ul class="rows">
                            <?php foreach ($players as $p): $pid = (int) $p['user_id']; ?>
                                <li>
                                    <div class="person">
                                        <span class="avatar"><?= e(initials($p['player_name'])) ?></span>
                                        <div class="person-name"><a href="profile.php?id=<?= $pid ?>"><?= e($p['player_name']) ?></a></div>
                                    </div>
                                    <div class="choice" role="radiogroup" aria-label="Attendance for <?= e($p['player_name']) ?>">
                                        <label><input type="radio" name="came[<?= $pid ?>]" value="1" <?= $p['attended'] !== null && $p['attended'] ? 'checked' : '' ?>><span>Came</span></label>
                                        <label><input type="radio" name="came[<?= $pid ?>]" value="0" <?= $p['attended'] !== null && !$p['attended'] ? 'checked' : '' ?>><span>No-show</span></label>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <div class="block-foot">
                            <button class="btn btn-primary" name="action" value="attendance">Save attendance</button>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

            <?php if ($co_players): ?>
                <section class="block" id="ratings">
                    <div class="block-head">
                        <h2>Rate the players</h2>
                        <p>Score each person from 1 (poor) to 5 (excellent). You can rate each person once.</p>
                    </div>
                    <ul class="rows">
                        <?php foreach ($co_players as $p): ?>
                            <li>
                                <div class="person">
                                    <span class="avatar"><?= e(initials($p['player_name'])) ?></span>
                                    <div class="person-name"><a href="profile.php?id=<?= (int) $p['user_id'] ?>"><?= e($p['player_name']) ?></a></div>
                                </div>
                                <?php if ($p['punctuality'] !== null): ?>
                                    <span class="text-muted text-small">
                                        You gave: punctuality <?= (int) $p['punctuality'] ?>, teamwork <?= (int) $p['teamwork'] ?>, behaviour <?= (int) $p['behaviour'] ?>
                                    </span>
                                <?php else: ?>
                                    <form class="rate-form" method="post" action="match.php?id=<?= $id ?>">
                                        <input type="hidden" name="player_id" value="<?= (int) $p['user_id'] ?>">
                                        <?php foreach (['punctuality' => 'Punctuality', 'teamwork' => 'Teamwork', 'behaviour' => 'Behaviour'] as $part => $label): ?>
                                            <fieldset>
                                                <legend><?= $label ?></legend>
                                                <div class="choice">
                                                    <?php for ($n = 1; $n <= 5; $n++): ?>
                                                        <label><input type="radio" name="<?= $part ?>" value="<?= $n ?>" required><span><?= $n ?></span></label>
                                                    <?php endfor; ?>
                                                </div>
                                            </fieldset>
                                        <?php endforeach; ?>
                                        <button class="btn btn-primary btn-sm" name="action" value="rate">Save rating</button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <section class="block">
                <div class="block-head">
                    <h2>Players</h2>
                    <p>
                        <?php $own = (int) $m['total_players'] - (int) $m['players_needed']; ?>
                        <?= $own === 1 ? 'The host is looking' : 'The host brings a group of ' . $own . ' and is looking' ?>
                        for <?= (int) $m['players_needed'] ?> more.
                    </p>
                </div>
                <ul class="rows">
                    <li>
                        <div class="person">
                            <span class="avatar"><?= e(initials($m['host_name'])) ?></span>
                            <div>
                                <div class="person-name"><a href="profile.php?id=<?= (int) $m['host_id'] ?>"><?= e($m['host_name']) ?></a></div>
                                <div class="person-note">Host<?= $m['team_name'] !== null ? ', ' . e($m['team_name']) : '' ?></div>
                            </div>
                        </div>
                    </li>
                    <?php foreach ($players as $p): ?>
                        <li>
                            <div class="person">
                                <span class="avatar"><?= e(initials($p['player_name'])) ?></span>
                                <div>
                                    <div class="person-name"><a href="profile.php?id=<?= (int) $p['user_id'] ?>"><?= e($p['player_name']) ?></a></div>
                                    <div class="person-note"><?= e($skill($p)) ?>, reliability <?= round((float) $p['reliability']) ?></div>
                                </div>
                            </div>
                            <?php if ($p['attended'] !== null): ?>
                                <span class="badge <?= $p['attended'] ? 'badge-accepted' : 'badge-rejected' ?>"><?= $p['attended'] ? 'Came' : 'No-show' ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        </div>

        <aside class="split-side summary">
            <div class="summary-price"><?= number_format((float) $m['cost_per_player']) ?> <small>BDT per player</small></div>

            <div class="places">
                <div class="places-bar"><span style="width: <?= places_filled_pct($m) ?>%"></span></div>
                <div class="places-text"><?= $left === 0 ? 'All ' . (int) $m['players_needed'] . ' places filled' : $left . ' of ' . (int) $m['players_needed'] . ' places left' ?></div>
            </div>

            <?php if ($is_host): ?>
                <div class="alert alert-info">You are hosting this match.</div>

            <?php elseif ($ended && $my_status === 'ACCEPTED' && get_attendance($players, $my_id) === false): ?>
                <div class="alert alert-warning">The host marked you as a no-show for this match.</div>

            <?php elseif ($my_status === 'ACCEPTED' && !$cancelled): ?>
                <div class="alert alert-success"><?= $upcoming ? 'You are in this match.' : 'You were in this match.' ?></div>
                <?php if ($ended && !$i_played): ?>
                    <p class="summary-note">You can rate the other players once the host marks attendance.</p>
                <?php endif; ?>

            <?php elseif ($my_status === 'PENDING' && $upcoming): ?>
                <div class="alert alert-info">Request sent. Waiting for the host to answer.</div>

            <?php elseif ($my_status === 'WAITLISTED' && $upcoming): ?>
                <div class="alert alert-info">You are on the waitlist. If a player leaves, the first person in line gets the place.</div>

            <?php elseif ($my_status === 'REJECTED' && $upcoming): ?>
                <div class="alert alert-warning">The host did not accept your request for this match.</div>

            <?php elseif ($upcoming && $my_id === 0): ?>
                <div class="summary-action"><a class="btn btn-accent" href="login.php">Log in as a player to join</a></div>

            <?php elseif ($upcoming && $too_low): ?>
                <div class="alert alert-warning">
                    This match needs a reliability score of <?= (float) $m['min_reliability'] ?> or above. Yours is <?= round($my_reliability) ?>.
                </div>

            <?php elseif ($upcoming): ?>
                <form class="summary-action" method="post" action="match.php?id=<?= $id ?>">
                    <button class="btn btn-accent" name="action" value="join"><?= $is_full ? 'Join the waitlist' : 'Ask to join' ?></button>
                </form>
            <?php endif; ?>

            <?php if ($upcoming && in_array($my_status, ['PENDING', 'WAITLISTED', 'ACCEPTED'], true)): ?>
                <form class="summary-action" method="post" action="match.php?id=<?= $id ?>"
                      onsubmit="return confirm('<?= $my_status === 'ACCEPTED' ? 'Leave this match? Your place may go to someone else.' : 'Take back your request?' ?>');">
                    <button class="btn btn-secondary" name="action" value="leave"><?= $my_status === 'ACCEPTED' ? 'Leave match' : 'Take back request' ?></button>
                </form>
            <?php endif; ?>

            <dl class="facts">
                <div><dt>Court number</dt><dd><?= (int) $m['court_no'] ?></dd></div>
                <div><dt>Address</dt><dd><?= e(implode(', ', array_filter([$m['road'], $m['area'], $m['city']]))) ?></dd></div>
                <div><dt>Total players</dt><dd><?= (int) $m['total_players'] ?></dd></div>
                <div><dt>Skill level</dt><dd><?= $m['skill_required'] === null ? 'Any' : e(SKILL_LEVELS[$m['skill_required']] ?? $m['skill_required']) ?></dd></div>
                <div><dt>Minimum reliability</dt><dd><?= $m['min_reliability'] === null ? 'None' : (float) $m['min_reliability'] ?></dd></div>
            </dl>
        </aside>
    </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
