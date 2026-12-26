<?php
/* Feature 7 (Person C): look for a match: suggestions, search, similar and upcoming matches. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/match_functions.php';
require __DIR__ . '/includes/match_card.php';

// ---- read the filters from the URL (?sport=Football&area=Mirpur ...) ----
// Anything that is not a valid choice is ignored.
$get = fn(string $key): string => is_string($_GET[$key] ?? null) ? $_GET[$key] : '';

$sports = get_match_sports();
$areas  = get_match_areas();

$filters = [
    'sport'     => in_array($get('sport'), $sports, true) ? $get('sport') : '',
    'area'      => in_array($get('area'), $areas, true) ? $get('area') : '',
    'date'      => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $get('date'), $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1])
                   ? $get('date') : '',
    'from_time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $get('from_time')) ? $get('from_time') : '',
    'skill'     => array_key_exists($get('skill'), SKILL_LEVELS) ? $get('skill') : '',
    'open_only' => $get('open_only') === '1',
];
$filtering = (bool) array_filter($filters);
$my_id     = (int) ($_SESSION['user_id'] ?? 0);

$ids = fn(array $list): array => array_map('intval', array_column($list, 'match_id'));

if ($filtering) {
    // Searching: exact results, then similar matches, then everything else.
    $suggested = [];
    $results   = get_open_matches($filters);
    $others    = get_other_matches($filters, $ids($results));
    $similar   = array_filter($others, fn($m) => $m['similarity'] > 0);
    $upcoming  = array_filter($others, fn($m) => $m['similarity'] == 0);
} else {
    // Just looking: suggestions, then the search box, then the other matches.
    $suggested = get_suggested_matches(is_player() ? $my_id : 0);
    $results   = [];
    $similar   = [];
    $upcoming  = get_other_matches([], $ids($suggested));
}

/** One section: a heading and its match cards. Shows nothing if the list is empty. */
$show_matches = function (string $title, string $note, array $matches) use ($my_id): void {
    if (empty($matches)) return;
    ?>
    <section class="section">
        <div class="list-heading">
            <div>
                <h2><?= e($title) ?></h2>
                <?php if ($note !== ''): ?><p><?= e($note) ?></p><?php endif; ?>
            </div>
            <span class="text-muted"><?= count($matches) ?> <?= count($matches) === 1 ? 'match' : 'matches' ?></span>
        </div>
        <div class="grid grid-3">
            <?php foreach ($matches as $m) print_match_card($m, $my_id); ?>
        </div>
    </section>
    <?php
};

$page_title  = 'Look for match';
$active_page = 'matches';
$extra_css   = 'matches.css';
include __DIR__ . '/includes/header.php';
?>

<section class="page-hero matches-hero">
    <div class="container">
        <h1>Look for a match</h1>
        <p>Every match here already has a court, a time and a price per player.</p>
        <div class="hero-links">
            <a class="btn btn-accent" href="#search">Search matches</a>
            <?php if (is_player()): ?>
                <a class="btn btn-light" href="profile.php#matches">My matches</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="container">

    <?php $show_matches(
        is_player() ? 'Suggested for you' : 'Coming up soon',
        is_player() ? 'Based on your skill level and where you have played before.' : 'These matches still have places left.',
        $suggested
    ); ?>

    <div class="list-heading" id="search">
        <div>
            <h2>Search for a specific match</h2>
            <p>Choose the sport, area, skill level, date or time you want.</p>
        </div>
    </div>
    <form class="hero-search match-search" method="get" action="open_matches.php#search">
        <div class="form-group">
            <label for="sport">Sport</label>
            <select id="sport" name="sport">
                <option value="">Any sport</option>
                <?php foreach ($sports as $s): ?>
                    <option value="<?= e($s) ?>" <?= $s === $filters['sport'] ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="area">Area</label>
            <select id="area" name="area">
                <option value="">Any area</option>
                <?php foreach ($areas as $a): ?>
                    <option value="<?= e($a) ?>" <?= $a === $filters['area'] ? 'selected' : '' ?>><?= e($a) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="skill">Your skill level</label>
            <select id="skill" name="skill">
                <option value="">Any level</option>
                <?php foreach (SKILL_LEVELS as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $value === $filters['skill'] ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="date">Date</label>
            <input type="date" id="date" name="date" value="<?= e($filters['date']) ?>">
        </div>
        <div class="form-group">
            <label for="from_time">Starts at or after</label>
            <input type="time" id="from_time" name="from_time" value="<?= e($filters['from_time']) ?>">
        </div>
        <div class="search-end">
            <label class="checkbox"><input type="checkbox" name="open_only" value="1" <?= $filters['open_only'] ? 'checked' : '' ?>> Hide full matches</label>
            <div class="flex">
                <?php if ($filtering): ?>
                    <a class="btn btn-secondary" href="open_matches.php">Clear</a>
                <?php endif; ?>
                <button class="btn btn-primary" type="submit">Search matches</button>
            </div>
        </div>
    </form>

    <?php if ($filtering && empty($results)): ?>
        <div class="empty-state section">
            <h3>No matches fit your search exactly</h3>
            <p><?= $similar ? 'The matches below are similar.' : 'Try another date, area or skill level.' ?></p>
            <a class="btn btn-primary" href="open_matches.php">Clear search</a>
        </div>
    <?php elseif (!$filtering && empty($suggested) && empty($upcoming)): ?>
        <div class="empty-state">
            <h3>No matches yet</h3>
            <p>When a player opens a booking to others, it will appear here.</p>
        </div>
    <?php endif; ?>

    <?php
    $show_matches('Search results', '', $results);
    $show_matches('Similar matches', 'Not an exact fit, but close to what you searched for.', $similar);
    $show_matches($suggested || $filtering ? 'More upcoming matches' : 'Upcoming matches', '', $upcoming);
    ?>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
