<?php
/* One match as a card. Used by index.php and open_matches.php, with $extra_css = 'matches.css'. */

function print_match_card(array $m, int $my_id): void
{
    $day   = strtotime($m['date']);
    $badge = match_badge($m);
    $left  = max(0, (int) $m['spots_left']);
    ?>
    <article class="card match-card">
        <div class="cover">
            <img class="card-img" src="<?= BASE_URL ?>/assets/img/<?= match_image($m) ?>" alt="">
            <span class="badge <?= $badge[0] ?>"><?= e($badge[1]) ?></span>
            <div class="date-tile"><span><?= date('D', $day) ?></span><strong><?= date('j', $day) ?></strong><span><?= date('M', $day) ?></span></div>
        </div>
        <div class="card-body">
            <h3 class="card-title"><a href="match.php?id=<?= (int) $m['match_id'] ?>"><?= e($m['turf_name']) ?></a></h3>
            <div class="card-meta">
                <?= e(format_match_time($m['start_time'], $m['end_time'])) ?><br>
                <?= e($m['sport']) ?> in <?= e($m['area']) ?>, Court <?= (int) $m['court_no'] ?>
            </div>
            <div class="person">
                <span class="avatar"><?= e(initials($m['host_name'])) ?></span>
                <div>
                    <div class="person-name"><?= $my_id === (int) $m['host_id'] ? 'You are hosting' : 'Hosted by ' . e($m['team_name'] ?? $m['host_name']) ?></div>
                    <div class="person-note"><?= e(match_requirements($m)) ?></div>
                </div>
            </div>
            <div class="places">
                <div class="places-bar"><span style="width: <?= places_filled_pct($m) ?>%"></span></div>
                <div class="places-text"><?= $left === 0 ? 'All places filled' : $left . ' of ' . (int) $m['players_needed'] . ' places left' ?></div>
            </div>
        </div>
        <div class="card-footer">
            <span class="price"><?= number_format((float) $m['cost_per_player']) ?> <small>BDT per player</small></span>
            <a class="btn btn-outline btn-sm" href="match.php?id=<?= (int) $m['match_id'] ?>">View match</a>
        </div>
    </article>
    <?php
}
