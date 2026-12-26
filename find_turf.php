<?php
/* Feature 1 (Person A): turf search, turf detail and free slots. */
require_once __DIR__ . '/includes/db.php';
date_default_timezone_set('Asia/Dhaka');

function q(string $sql, array $p = []): array {
    global $conn;
    $s = $conn->prepare($sql);
    $s->execute($p);
    return $s->get_result()->fetch_all(MYSQLI_ASSOC);
}
function g(string $k): string { return isset($_GET[$k]) && is_string($_GET[$k]) ? trim($_GET[$k]) : ''; }
function hm(int $m): string { return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); }
function photo(?string $p): string { return $p && is_file(__DIR__ . '/' . $p) ? $p : 'assets/img/turf-day.svg'; }

$facilities = ['has_parking' => 'Parking', 'has_floodlights' => 'Floodlights',
    'has_changing_rooms' => 'Changing rooms', 'has_cafe' => 'Cafe', 'has_prayer_room' => 'Prayer room'];
$turf_id = (int) g('turf_id');
$turf = null;
$errors = [];

if ($turf_id) {
    /* ---------- one turf ---------- */
    $turf = q("SELECT t.*, v.avg_rating, v.rating_count FROM turf t
               JOIN v_turf_avg_rating v ON v.turf_id = t.turf_id WHERE t.turf_id = ?", [$turf_id])[0] ?? null;
    $date = g('date');
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date || $date < date('Y-m-d')) $date = date('Y-m-d');
    $courts = $turf ? q("SELECT court_no, sport, capacity FROM court WHERE turf_id = ? ORDER BY court_no", [$turf_id]) : [];

    foreach ($courts as &$c) {
        $bands = q("SELECT TIME_TO_SEC(band_start) DIV 60 AS s, TIME_TO_SEC(band_end) DIV 60 AS e, rate
                    FROM court_pricing WHERE turf_id = ? AND court_no = ?
                      AND day_type = IF(DAYOFWEEK(?) IN (6,7), 'WEEKEND', 'WEEKDAY')
                    ORDER BY band_start", [$turf_id, $c['court_no'], $date]);
        $busy = q("SELECT TIME_TO_SEC(start_time) DIV 60 AS s, TIME_TO_SEC(end_time) DIV 60 AS e FROM booking
                   WHERE turf_id = ? AND court_no = ? AND date = ?
                     AND (status IN ('CONFIRMED','COMPLETED') OR (status = 'HELD' AND hold_expires_at > NOW()))
                   UNION ALL
                   SELECT GREATEST(0, TIMESTAMPDIFF(MINUTE, ?, block_start)), LEAST(1440, TIMESTAMPDIFF(MINUTE, ?, block_end))
                   FROM maintenance WHERE turf_id = ? AND court_no = ?
                     AND block_start < ? + INTERVAL 1 DAY AND block_end > ?
                   ORDER BY s",
                  [$turf_id, $c['court_no'], $date, $date, $date, $turf_id, $c['court_no'], $date, $date]);

        $open = [];                                   // join back-to-back price bands
        foreach ($bands as $b) {
            $last = count($open) - 1;
            if ($last >= 0 && $b['s'] <= $open[$last][1]) $open[$last][1] = max($open[$last][1], (int) $b['e']);
            else $open[] = [(int) $b['s'], (int) $b['e']];
        }
        $now = $date === date('Y-m-d') ? (int) date('G') * 60 + (int) date('i') + 1 : 0;
        $free = [];                                   // open time minus busy time
        foreach ($open as [$from, $to]) {
            $from = max($from, $now);
            foreach ($busy as $x) {
                if ($x['e'] <= $from || $x['s'] >= $to) continue;
                if ($x['s'] > $from) $free[] = [$from, (int) $x['s']];
                $from = (int) $x['e'];
            }
            if ($from < $to) $free[] = [$from, $to];
        }
        $c['free'] = $free;
        $c['bands'] = $bands;
    }
    unset($c);
} else {
    /* ---------- search ---------- */
    $area = g('area'); $sport = g('sport'); $max = g('max_price'); $rating = g('rating');
    $date = g('date'); $from = g('from'); $to = g('to');
    $picked = array_values(array_intersect(array_keys($facilities), (array) ($_GET['fac'] ?? [])));
    $where = []; $p = [];
    if ($area !== '') { $where[] = 't.area = ?'; $p[] = $area; }
    foreach ($picked as $col) $where[] = "t.$col = 1";          // column names come from our own list
    if ($rating !== '') { $where[] = 'v.avg_rating >= ?'; $p[] = (float) $rating; }

    // Sport, price and time window must all be true for the SAME court
    $court = ['c.turf_id = t.turf_id']; $cp = [];
    if ($sport !== '') { $court[] = 'c.sport = ?'; $cp[] = $sport; }
    if (is_numeric($max)) {
        $court[] = 'EXISTS (SELECT 1 FROM court_pricing x WHERE x.turf_id = c.turf_id AND x.court_no = c.court_no AND x.rate <= ?)';
        $cp[] = (float) $max;
    }
    if ($date . $from . $to !== '') {
        if (!preg_match('/^\d{4}-\d\d-\d\d$/', $date) || !preg_match('/^\d\d:\d\d$/', $from)
            || !preg_match('/^\d\d:\d\d$/', $to) || $to <= $from) {
            $errors[] = 'To search by time, give a date, a start time and a later end time.';
        } elseif (strtotime("$date $from") <= time()) {
            $errors[] = 'Choose a time that has not started yet.';
        } else {
            // open (priced) for the whole window
            $court[] = "(SELECT COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(LEAST(o.band_end, CAST(? AS TIME)), GREATEST(o.band_start, CAST(? AS TIME))))), 0)
                         FROM court_pricing o WHERE o.turf_id = c.turf_id AND o.court_no = c.court_no
                           AND o.day_type = IF(DAYOFWEEK(?) IN (6,7), 'WEEKEND', 'WEEKDAY')
                           AND o.band_start < ? AND o.band_end > ?) >= TIME_TO_SEC(TIMEDIFF(?, ?))";
            array_push($cp, $to, $from, $date, $to, $from, $to, $from);
            $court[] = "NOT EXISTS (SELECT 1 FROM booking b WHERE b.turf_id = c.turf_id AND b.court_no = c.court_no
                          AND b.date = ? AND b.start_time < ? AND b.end_time > ?
                          AND (b.status IN ('CONFIRMED','COMPLETED') OR (b.status = 'HELD' AND b.hold_expires_at > NOW())))";
            array_push($cp, $date, $to, $from);
            $court[] = "NOT EXISTS (SELECT 1 FROM maintenance m WHERE m.turf_id = c.turf_id AND m.court_no = c.court_no
                          AND m.block_start < TIMESTAMP(?, ?) AND m.block_end > TIMESTAMP(?, ?))";
            array_push($cp, $date, $to, $date, $from);
        }
    }
    if (count($court) > 1) {
        $where[] = 'EXISTS (SELECT 1 FROM court c WHERE ' . implode(' AND ', $court) . ')';
        $p = array_merge($p, $cp);
    }
    $turfs = $errors ? [] : q("SELECT t.turf_id, t.turf_name, t.area, t.city, t.photo, v.avg_rating, v.rating_count,
        (SELECT GROUP_CONCAT(DISTINCT sport ORDER BY sport SEPARATOR ', ') FROM court WHERE turf_id = t.turf_id) AS sports,
        (SELECT MIN(rate) FROM court_pricing WHERE turf_id = t.turf_id) AS min_rate,
        (SELECT MAX(rate) FROM court_pricing WHERE turf_id = t.turf_id) AS max_rate
        FROM turf t JOIN v_turf_avg_rating v ON v.turf_id = t.turf_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY t.turf_name', $p);
    $areas  = q('SELECT DISTINCT area FROM turf ORDER BY area');
    $sports = q('SELECT DISTINCT sport FROM court ORDER BY sport');
}

$page_title = $turf ? $turf['turf_name'] : 'Find a turf';
$active_page = 'find';
include __DIR__ . '/includes/header.php';
?>
<div class="container">
<?php if ($turf_id && !$turf): ?>
    <div class="empty-state"><h3>Turf not found</h3><a class="btn btn-primary" href="find_turf.php">Back to search</a></div>

<?php elseif ($turf): ?>
    <div class="page-header"><div><h1><?= e($turf['turf_name']) ?></h1>
        <p><?= e(implode(', ', array_filter([$turf['road'], $turf['area'], $turf['city']]))) ?></p></div>
        <a class="btn btn-secondary" href="find_turf.php">Back to search</a></div>
    <div class="card"><img class="card-img" src="<?= e(photo($turf['photo'])) ?>" alt="">
        <div class="card-body">
            <p><?= $turf['rating_count'] ? e($turf['avg_rating']) . ' / 5 from ' . (int) $turf['rating_count'] . ' ratings' : 'No ratings yet' ?></p>
            <p>Facilities: <?= e(implode(', ', array_filter($facilities, fn($k) => $turf[$k], ARRAY_FILTER_USE_KEY)) ?: 'none listed') ?></p>
        </div></div>
    <form method="get" class="filter-bar mt-4">
        <input type="hidden" name="turf_id" value="<?= $turf_id ?>">
        <div class="form-group"><label for="date">Date</label>
            <input type="date" id="date" name="date" min="<?= date('Y-m-d') ?>" value="<?= e($date) ?>"></div>
        <button class="btn btn-primary">Show free times</button>
    </form>
    <?php foreach ($courts as $c): ?>
        <div class="panel mt-4">
            <h3>Court <?= (int) $c['court_no'] ?>: <?= e($c['sport']) ?> (<?= (int) $c['capacity'] ?> players)</h3>
            <p class="text-muted"><?php foreach ($c['bands'] as $b) echo e(hm($b['s']) . ' to ' . hm($b['e']) . ': Tk ' . number_format($b['rate']) . '/hour') . '<br>'; ?></p>
            <div class="slots">
            <?php foreach ($c['free'] as [$s, $f]): ?>
                <a class="slot slot-free" href="book_court.php?<?= e(http_build_query(['turf_id' => $turf_id, 'court_no' => $c['court_no'], 'date' => $date, 'start' => hm($s), 'end' => hm(min($f, $s + 60))])) ?>"><?= hm($s) ?> to <?= hm($f) ?></a>
            <?php endforeach; ?>
            </div>
            <?php if (!$c['free']): ?><p>No free time on this date.</p><?php endif; ?>
        </div>
    <?php endforeach; ?>

<?php else: ?>
    <div class="page-header"><div><h1>Find a turf</h1></div></div>
    <form method="get" class="filter-bar">
        <div class="form-group"><label>Area</label><select name="area"><option value="">Any</option>
            <?php foreach ($areas as $a): ?><option <?= $area === $a['area'] ? 'selected' : '' ?>><?= e($a['area']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Sport</label><select name="sport"><option value="">Any</option>
            <?php foreach ($sports as $s): ?><option <?= $sport === $s['sport'] ? 'selected' : '' ?>><?= e($s['sport']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Max Tk per hour</label><input type="number" name="max_price" min="0" value="<?= e($max) ?>"></div>
        <div class="form-group"><label>Minimum rating</label><select name="rating"><option value="">Any</option>
            <?php foreach ([3, 4, 4.5] as $r): ?><option value="<?= $r ?>" <?= $rating === (string) $r ? 'selected' : '' ?>><?= $r ?>+</option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Date</label><input type="date" name="date" min="<?= date('Y-m-d') ?>" value="<?= e($date) ?>"></div>
        <div class="form-group"><label>Free from</label><input type="time" name="from" value="<?= e($from) ?>"></div>
        <div class="form-group"><label>Free until</label><input type="time" name="to" value="<?= e($to) ?>"></div>
        <div class="checkbox-group">
            <?php foreach ($facilities as $col => $label): ?>
                <label class="checkbox"><input type="checkbox" name="fac[]" value="<?= $col ?>" <?= in_array($col, $picked, true) ? 'checked' : '' ?>> <?= $label ?></label>
            <?php endforeach; ?>
        </div>
        <button class="btn btn-primary">Search</button>
        <a class="btn btn-secondary" href="find_turf.php">Clear</a>
    </form>
    <?php foreach ($errors as $m): ?><div class="alert alert-error"><?= e($m) ?></div><?php endforeach; ?>
    <?php if (!$turfs && !$errors): ?><div class="empty-state"><h3>No turf matches</h3><p>Try removing a filter.</p></div><?php endif; ?>
    <div class="grid grid-3 mt-4">
    <?php foreach ($turfs as $t): ?>
        <div class="card"><img class="card-img" src="<?= e(photo($t['photo'])) ?>" alt="">
            <div class="card-body">
                <h3 class="card-title"><?= e($t['turf_name']) ?></h3>
                <p class="card-meta"><?= e($t['area'] . ', ' . $t['city']) ?><br><?= e($t['sports'] ?? 'No courts yet') ?></p>
                <p><?= $t['min_rate'] !== null ? 'Tk ' . number_format($t['min_rate']) . ' to ' . number_format($t['max_rate']) . ' per hour' : 'Price not set' ?><br>
                   <?= $t['rating_count'] ? e($t['avg_rating']) . ' / 5' : 'No ratings yet' ?></p>
            </div>
            <div class="card-footer"><a class="btn btn-primary btn-sm" href="find_turf.php?<?= e(http_build_query(['turf_id' => $t['turf_id'], 'date' => $date])) ?>">View courts</a></div>
        </div>
    <?php endforeach; ?>
    </div>
<?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
