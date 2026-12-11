<?php
/* Feature 10 (Person D): browse tournaments. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/tournament_functions.php';

// ---- read the filters from the URL (?sport=Football&max_fee=2500 ...) ----
$sport     = in_array($_GET['sport'] ?? '', TOURNAMENT_SPORTS, true) ? $_GET['sport'] : '';
$from_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from_date'] ?? '') ? $_GET['from_date'] : '';
$max_fee   = (isset($_GET['max_fee']) && $_GET['max_fee'] !== '' && is_numeric($_GET['max_fee']))
             ? max(0, (float) $_GET['max_fee']) : null;
$open_only = !empty($_GET['open_only']);

$filters = ['sport' => $sport, 'from_date' => $from_date, 'open_only' => $open_only];
if ($max_fee !== null) $filters['max_fee'] = $max_fee;

$tournaments = get_tournaments($filters);
$filtering   = $sport !== '' || $from_date !== '' || $max_fee !== null || $open_only;

$page_title  = 'Tournaments';
$active_page = 'tournaments';
$extra_css   = 'tournament.css';
include __DIR__ . '/includes/header.php';
?>

<section class="page-hero">
    <div class="container">
        <h1>Tournaments</h1>
        <p>Find a league or knockout to enter with your team, and see how many places are left before registration closes.</p>
        <?php if (is_organiser()): ?>
            <a class="btn btn-accent" href="create_tournament.php">Create a tournament</a>
        <?php endif; ?>
    </div>
</section>

<div class="container">

    <form class="filter-bar" method="get" action="tournaments.php">
        <div class="form-group">
            <label for="sport">Sport</label>
            <select id="sport" name="sport">
                <option value="">Any sport</option>
                <?php foreach (TOURNAMENT_SPORTS as $s): ?>
                    <option value="<?= e($s) ?>" <?= $s === $sport ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="from_date">Starting from</label>
            <input type="date" id="from_date" name="from_date" value="<?= e($from_date) ?>">
        </div>
        <div class="form-group">
            <label for="max_fee">Entry fee up to (BDT)</label>
            <input type="number" id="max_fee" name="max_fee" min="0" step="100"
                   placeholder="Any fee" value="<?= $max_fee !== null ? e((string) $max_fee) : '' ?>">
        </div>
        <div class="form-group">
            <span class="label">&nbsp;</span>
            <label class="checkbox"><input type="checkbox" name="open_only" value="1" <?= $open_only ? 'checked' : '' ?>> Open for registration</label>
        </div>
        <button class="btn btn-primary" type="submit">Search</button>
        <?php if ($filtering): ?>
            <a class="btn btn-secondary" href="tournaments.php">Clear</a>
        <?php endif; ?>
    </form>

    <?php if (empty($tournaments)): ?>

        <div class="empty-state">
            <?php if ($filtering): ?>
                <h3>No tournaments match these filters</h3>
                <p>Try another sport, an earlier start date or a higher entry fee.</p>
                <a class="btn btn-primary" href="tournaments.php">Show all tournaments</a>
            <?php else: ?>
                <h3>No tournaments yet</h3>
                <p>When an organiser creates a tournament, it will appear here.</p>
            <?php endif; ?>
        </div>

    <?php else: ?>

        <p class="text-muted text-small">
            <?= count($tournaments) ?> <?= count($tournaments) === 1 ? 'tournament' : 'tournaments' ?>
        </p>

        <div class="grid grid-3">
            <?php foreach ($tournaments as $t):
                $status   = tournament_status($t);
                $closes   = days_until($t['reg_deadline']);
                $taken    = $t['max_teams'] - $t['places_left'];
            ?>
                <article class="card">
                    <img class="card-img" src="<?= BASE_URL ?>/assets/img/turf-tournament.svg" alt="">
                    <div class="card-body">
                        <h3 class="card-title"><?= e($t['t_name']) ?></h3>
                        <div class="card-meta">
                            <?= e(TOURNAMENT_FORMATS[$t['format']]) ?>, <?= e(format_date_range($t['start_date'], $t['end_date'])) ?>
                        </div>
                        <div class="flex">
                            <span class="badge <?= $status['badge'] ?>"><?= e($status['label']) ?></span>
                            <span class="chip"><?= e($t['sport']) ?></span>
                        </div>

                        <div class="places" aria-label="<?= $taken ?> of <?= (int) $t['max_teams'] ?> places taken">
                            <div class="places-bar"><span style="width: <?= places_taken_pct($t) ?>%"></span></div>
                            <div class="places-text">
                                <?php if ($t['places_left'] > 0): ?>
                                    <strong><?= (int) $t['places_left'] ?></strong> of <?= (int) $t['max_teams'] ?> places left
                                <?php else: ?>
                                    All <?= (int) $t['max_teams'] ?> places taken
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($status['can_register'] && $closes): ?>
                            <div class="text-small text-muted">Registration closes <?= e($closes) ?>, on <?= e(format_date($t['reg_deadline'])) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="card-footer">
                        <span class="price"><?php if ((float) $t['entry_fee'] == 0): ?>Free<?php else: ?><?= number_format((float) $t['entry_fee']) ?> <small>BDT entry</small><?php endif; ?></span>
                        <a class="btn btn-primary btn-sm" href="tournament.php?id=<?= (int) $t['tournament_id'] ?>">Details</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

    <?php endif; ?>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
