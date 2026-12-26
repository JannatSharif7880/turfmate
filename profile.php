<?php
/* Feature 9 (Person C): a player's profile. profile.php is your own, profile.php?id=5 is someone else's. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/match_functions.php';

$my_id = (int) ($_SESSION['user_id'] ?? 0);
$id    = isset($_GET['id']) ? (int) $_GET['id'] : $my_id;

if ($id === 0) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in to see your profile.'];
    header('Location: open_matches.php');
    exit;
}

$p = get_player_profile($id);
if ($p === null) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => $id === $my_id
        ? 'Only player accounts have a profile.'
        : 'That player does not exist.'];
    header('Location: open_matches.php');
    exit;
}

$is_me     = $id === $my_id;
$name      = $p['first_name'] . ' ' . $p['last_name'];
$positions = get_positions($id);
$matches   = get_player_matches($id);

$upcoming = [];
$past     = [];
$sports   = [];   // sports they have really played
foreach ($matches as $m) {
    if (!$m['has_ended']) {
        $upcoming[] = $m;
    } elseif (!match_is_cancelled($m) && ($m['my_status'] === null || $m['my_status'] === 'ACCEPTED')) {
        $past[] = $m;
        if ($m['my_status'] === null || $m['attended']) {
            $sports[$m['sport']] = $m['sport'];
        }
    }
}
$upcoming = array_reverse($upcoming);   // soonest first

/** One match as a row. Other people's requests stay private: only $is_me sees upcoming matches. */
$match_row = function (array $m) use ($is_me): void {
    $day = strtotime($m['date']);
    if (match_is_cancelled($m))          $badge = ['badge-cancelled', 'Cancelled'];
    elseif ($m['my_status'] === null)    $badge = ['badge-open', 'Host'];
    elseif (!$m['has_ended'])            $badge = ['badge-' . strtolower($m['my_status']), ucfirst(strtolower($m['my_status']))];
    elseif ($m['attended'] === null)     $badge = ['badge-expired', 'Attendance not marked'];
    else                                 $badge = $m['attended'] ? ['badge-accepted', 'Played'] : ['badge-rejected', 'No-show'];
    ?>
    <li>
        <div class="person">
            <div class="date-tile"><span><?= date('D', $day) ?></span><strong><?= date('j', $day) ?></strong><span><?= date('M', $day) ?></span></div>
            <div>
                <div class="person-name"><a href="match.php?id=<?= (int) $m['match_id'] ?>"><?= e($m['turf_name']) ?></a></div>
                <div class="person-note"><?= e($m['sport']) ?>, <?= e(format_match_time($m['start_time'], $m['end_time'])) ?></div>
            </div>
        </div>
        <span class="badge <?= $badge[0] ?>"><?= e($badge[1]) ?></span>
    </li>
    <?php
};

$page_title  = $is_me ? 'My profile' : $name;
$active_page = 'profile';
$extra_css   = 'matches.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <div class="profile-head">
        <span class="avatar"><?= e(initials($name)) ?></span>
        <div>
            <h1><?= e($name) ?></h1>
            <p><?= e(implode(', ', array_filter([
                (SKILL_LEVELS[$p['skill_level']] ?? $p['skill_level']) . ' player',
                implode(', ', $sports),
            ]))) ?></p>
        </div>
        <?php if ($is_me): ?>
            <a class="btn btn-secondary" href="edit_profile.php">Edit profile</a>
        <?php endif; ?>
    </div>

    <div class="split split-match">
        <div>
            <?php if ($is_me): ?>
                <section class="block" id="matches">
                    <div class="block-head">
                        <h2>Upcoming matches</h2>
                        <?php if (empty($upcoming)): ?>
                            <p>You have no upcoming matches. <a href="open_matches.php">Find one to join</a>.</p>
                        <?php endif; ?>
                    </div>
                    <ul class="rows"><?php foreach ($upcoming as $m) $match_row($m); ?></ul>
                </section>
            <?php endif; ?>

            <section class="block">
                <div class="block-head">
                    <h2>Match history</h2>
                    <?php if (empty($past)): ?>
                        <p>No finished matches yet.</p>
                    <?php elseif ($is_me): ?>
                        <p>Open a match to mark attendance or rate the people you played with.</p>
                    <?php endif; ?>
                </div>
                <ul class="rows"><?php foreach ($past as $m) $match_row($m); ?></ul>
            </section>
        </div>

        <aside class="split-side summary">
            <div class="summary-price"><?= round((float) $p['reliability']) ?> <small>of 100 reliability</small></div>
            <div class="places">
                <div class="places-bar"><span style="width: <?= round((float) $p['reliability']) ?>%"></span></div>
            </div>
            <p class="summary-note">60% attendance and 40% ratings. New players start at 100.</p>

            <dl class="facts">
                <div><dt>Joined and came</dt><dd><?= (int) $p['attended_count'] ?></dd></div>
                <div><dt>No-shows</dt><dd><?= (int) $p['no_show_count'] ?></dd></div>
                <div><dt>Positions</dt><dd><?= $positions ? e(implode(', ', $positions)) : 'Not set' ?></dd></div>
            </dl>

            <div class="facts">
                <h3 class="mt-4">Ratings from other players</h3>
                <?php if ($p['review_count'] === null): ?>
                    <p class="summary-note">No ratings yet.</p>
                <?php else: ?>
                    <?php foreach (['punctuality' => 'Punctuality', 'teamwork' => 'Teamwork', 'behaviour' => 'Behaviour'] as $part => $label): ?>
                        <section class="score">
                            <span><?= $label ?></span>
                            <span class="places-bar"><span style="width: <?= round(20 * (float) $p[$part]) ?>%"></span></span>
                            <strong><?= number_format((float) $p[$part], 1) ?></strong>
                        </section>
                    <?php endforeach; ?>
                    <p class="summary-note">Average of <?= (int) $p['review_count'] ?> <?= (int) $p['review_count'] === 1 ? 'rating' : 'ratings' ?>, out of 5.</p>
                <?php endif; ?>
            </div>
        </aside>
    </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
