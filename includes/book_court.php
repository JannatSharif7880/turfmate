<?php
/* Features 2 and 3 (Person A): book a court, 5-minute hold, pay the advance. */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/auth_functions.php';

$player_id = require_player();

function q(string $sql, array $p = []): array {
    global $conn;
    $s = $conn->prepare($sql);
    $s->execute($p);
    $r = $s->get_result();
    return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
}
function in(array $a, string $k): string { return isset($a[$k]) && is_string($a[$k]) ? trim($a[$k]) : ''; }

/** Checks the slot and returns its price. Each price band is charged for the minutes used in it. */
function slot_price(int $turf, int $court, string $date, string $start, string $end): float {
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
    if (!$d || $d->format('Y-m-d') !== $date || !preg_match($time, $start) || !preg_match($time, $end))
        throw new RuntimeException('Give a valid date, start time and end time.');
    if ($end <= $start) throw new RuntimeException('The end time must be after the start time.');
    if (q('SELECT TIMESTAMP(?, ?) <= NOW() AS past', [$date, $start])[0]['past'])
        throw new RuntimeException('That time has already started.');

    $bands = q("SELECT TIME_TO_SEC(band_start) AS s, TIME_TO_SEC(band_end) AS e, rate FROM court_pricing
                WHERE turf_id = ? AND court_no = ? AND day_type = IF(DAYOFWEEK(?) IN (6,7), 'WEEKEND', 'WEEKDAY')
                ORDER BY band_start", [$turf, $court, $date]);
    $secs = fn($t) => (int) substr($t, 0, 2) * 3600 + (int) substr($t, 3, 2) * 60;
    $at = $secs($start); $stop = $secs($end); $total = 0;
    foreach ($bands as $b) {
        if ($b['s'] <= $at && $at < $b['e'] && $at < $stop) {
            $upto = min($stop, (int) $b['e']);
            $total += ($upto - $at) / 3600 * $b['rate'];
            $at = $upto;
        }
    }
    if ($at < $stop) throw new RuntimeException('The court is not open for the whole of that time.');
    return round($total, 2);
}

/** Make a 5-minute hold. Locks the court, so two people can never both get the same time. */
function create_booking(mysqli $conn, int $turf, int $court, string $date, string $start, string $end, ?int $player): int {
    $price = slot_price($turf, $court, $date, $start, $end);
    $conn->begin_transaction();
    try {
        q('SELECT court_no FROM court WHERE turf_id = ? AND court_no = ? FOR UPDATE', [$turf, $court]);
        $clash = q("SELECT booking_id FROM booking WHERE turf_id = ? AND court_no = ? AND date = ?
                      AND start_time < ? AND end_time > ?
                      AND (status IN ('CONFIRMED','COMPLETED') OR (status = 'HELD' AND hold_expires_at > NOW()))
                    FOR UPDATE", [$turf, $court, $date, $end, $start]);
        if ($clash) throw new RuntimeException('Someone has already booked part of that time.');
        q("INSERT INTO booking (date, start_time, end_time, status, hold_expires_at, total_price, turf_id, court_no, player_id)
           VALUES (?, ?, ?, 'HELD', NOW() + INTERVAL 5 MINUTE, ?, ?, ?, ?)",
          [$date, $start, $end, $price, $turf, $court, $player]);   // triggers also check maintenance
        $id = (int) $conn->insert_id;
        $conn->commit();
        return $id;
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }
}

/** Pay the advance and confirm, in one transaction. */
function confirm_booking(mysqli $conn, int $id, int $player, string $method): void {
    if (!in_array($method, ['bKash', 'Nagad', 'Card'], true)) throw new RuntimeException('Choose a payment method.');
    $b = q('SELECT turf_id, court_no FROM booking WHERE booking_id = ? AND player_id = ?', [$id, $player])[0] ?? null;
    if (!$b) throw new RuntimeException('Booking not found.');
    $conn->begin_transaction();
    try {
        q('SELECT court_no FROM court WHERE turf_id = ? AND court_no = ? FOR UPDATE', [$b['turf_id'], $b['court_no']]);
        $r = q("SELECT b.status, b.hold_expires_at > NOW() AS live, b.total_price, t.advance_pct,
                  EXISTS (SELECT 1 FROM maintenance m WHERE m.turf_id = b.turf_id AND m.court_no = b.court_no
                          AND m.block_start < TIMESTAMP(b.date, b.end_time)
                          AND m.block_end > TIMESTAMP(b.date, b.start_time)) AS closed
                FROM booking b JOIN turf t ON t.turf_id = b.turf_id WHERE b.booking_id = ? FOR UPDATE", [$id])[0];
        if ($r['status'] !== 'HELD' || !$r['live']) throw new RuntimeException('This hold has expired. Book the slot again.');
        if ($r['closed']) throw new RuntimeException('The court is now closed for maintenance at that time.');
        $advance = round($r['total_price'] * $r['advance_pct'] / 100, 2);
        if ($advance > 0) q("INSERT INTO payment (amount, type, method, booking_id) VALUES (?, 'ADVANCE', ?, ?)", [$advance, $method, $id]);
        q("UPDATE booking SET status = 'CONFIRMED' WHERE booking_id = ?", [$id]);
        $conn->commit();
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }
}

$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
q("UPDATE booking SET status = 'EXPIRED' WHERE status = 'HELD' AND hold_expires_at <= NOW()");

$turf_id = (int) in($_GET, 'turf_id'); $court_no = (int) in($_GET, 'court_no'); $hold_id = (int) in($_GET, 'hold');
$date = in($_GET, 'date'); $start = in($_GET, 'start'); $end = in($_GET, 'end');
$error = ''; $price = null;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'], in($_POST, 'csrf'))) throw new RuntimeException('Please reload and try again.');
        if (!q('SELECT 1 FROM player WHERE user_id = ?', [$player_id])) throw new RuntimeException('Only players can book.');
        if (in($_POST, 'action') === 'pay') {
            confirm_booking($conn, (int) in($_POST, 'booking_id'), $player_id, in($_POST, 'method'));
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Booking confirmed.'];
            header('Location: my_bookings.php');
        } else {
            $new = create_booking($conn, $turf_id, $court_no, $date, $start, $end, $player_id);
            header('Location: book_court.php?hold=' . $new);
        }
        exit;
    }
    if ($turf_id && $court_no && $date && $start && $end) $price = slot_price($turf_id, $court_no, $date, $start, $end);
} catch (mysqli_sql_exception $ex) {
    // 1644 = a message raised by one of our triggers
    $error = $ex->getCode() === 1644 ? $ex->getMessage() : 'The database could not save that. Please try again.';
} catch (RuntimeException $ex) {
    $error = $ex->getMessage();
}

$hold = $hold_id ? (q("SELECT b.*, t.turf_name, t.advance_pct, TIMESTAMPDIFF(SECOND, NOW(), b.hold_expires_at) AS secs
                       FROM booking b JOIN turf t ON t.turf_id = b.turf_id
                       WHERE b.booking_id = ? AND b.player_id = ?", [$hold_id, $player_id])[0] ?? null) : null;
$turf = q('SELECT turf_name, advance_pct FROM turf WHERE turf_id = ?', [$turf_id])[0] ?? null;
$courts = q('SELECT court_no, sport FROM court WHERE turf_id = ? ORDER BY court_no', [$turf_id]);

$page_title = 'Book a court'; $active_page = 'find';
include __DIR__ . '/header.php';
?>
<div class="container">
    <div class="page-header"><div><h1>Book a court</h1><p><?= e($hold['turf_name'] ?? $turf['turf_name'] ?? '') ?></p></div></div>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

<?php if ($hold && $hold['status'] === 'HELD' && $hold['secs'] > 0):
    $advance = round($hold['total_price'] * $hold['advance_pct'] / 100, 2); ?>
    <div class="panel">
        <p>Court <?= (int) $hold['court_no'] ?>, <?= e($hold['date']) ?>, <?= e(substr($hold['start_time'], 0, 5)) ?> to <?= e(substr($hold['end_time'], 0, 5)) ?></p>
        <p>Total Tk <?= number_format($hold['total_price'], 2) ?>. Advance now: <strong>Tk <?= number_format($advance, 2) ?></strong></p>
        <p>Held for you for <span class="countdown" id="left" data-secs="<?= (int) $hold['secs'] ?>"></span></p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="pay">
            <input type="hidden" name="booking_id" value="<?= (int) $hold['booking_id'] ?>">
            <div class="form-group"><label for="method">Pay with</label>
                <select id="method" name="method"><option>bKash</option><option>Nagad</option><option>Card</option></select></div>
            <button class="btn btn-primary">Pay advance</button>
        </form>
    </div>
    <script>
    const el = document.getElementById('left');
    const stopAt = Date.now() + el.dataset.secs * 1000;
    function tick() {
        const s = Math.max(0, Math.round((stopAt - Date.now()) / 1000));
        el.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
        if (s === 0) { clearInterval(timer); location.reload(); }
    }
    const timer = setInterval(tick, 1000);
    tick();
    </script>

<?php elseif ($hold_id): ?>
    <div class="empty-state"><h3>This hold is no longer active</h3>
        <p>It expired, was cancelled or is already paid.</p>
        <a class="btn btn-primary" href="my_bookings.php">My bookings</a> <a class="btn btn-secondary" href="find_turf.php">Find a slot</a></div>

<?php elseif (!$turf): ?>
    <div class="empty-state"><h3>Choose a turf first</h3><a class="btn btn-primary" href="find_turf.php">Find a turf</a></div>

<?php else: ?>
    <form method="get" class="filter-bar">
        <input type="hidden" name="turf_id" value="<?= $turf_id ?>">
        <div class="form-group"><label>Court</label><select name="court_no" required>
            <?php foreach ($courts as $c): ?><option value="<?= (int) $c['court_no'] ?>" <?= $court_no === (int) $c['court_no'] ? 'selected' : '' ?>>Court <?= (int) $c['court_no'] ?>: <?= e($c['sport']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Date</label><input type="date" name="date" min="<?= date('Y-m-d') ?>" value="<?= e($date) ?>" required></div>
        <div class="form-group"><label>Start</label><input type="time" name="start" value="<?= e($start) ?>" required></div>
        <div class="form-group"><label>End</label><input type="time" name="end" value="<?= e($end) ?>" required></div>
        <button class="btn btn-secondary">Show price</button>
    </form>
    <?php if ($price !== null): ?>
        <div class="panel mt-4">
            <p><?= e("$date, $start to $end") ?></p>
            <p>Price: <strong>Tk <?= number_format($price, 2) ?></strong> (advance <?= (float) $turf['advance_pct'] ?>%)</p>
            <form method="post"><input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <button class="btn btn-primary">Confirm and hold for 5 minutes</button></form>
        </div>
    <?php endif; ?>
<?php endif; ?>
</div>
<?php include __DIR__ . '/footer.php'; ?>