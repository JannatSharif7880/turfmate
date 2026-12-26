<?php
/* Features 2 and 3 (Person A): book a court, 5-minute hold, pay the advance. */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/auth_functions.php';
require_once __DIR__ . '/includes/booking_functions.php';

$player_id = require_player();

function in(array $a, string $k): string { return isset($a[$k]) && is_string($a[$k]) ? trim($a[$k]) : ''; }

$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
expire_holds();

$turf_id = (int) in($_GET, 'turf_id'); $court_no = (int) in($_GET, 'court_no'); $hold_id = (int) in($_GET, 'hold');
$date = in($_GET, 'date'); $start = in($_GET, 'start'); $end = in($_GET, 'end');
$error = ''; $price = null;

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!hash_equals($_SESSION['csrf'], in($_POST, 'csrf'))) throw new RuntimeException('Please reload and try again.');
        if (!booking_query('SELECT 1 FROM player WHERE user_id = ?', [$player_id])) throw new RuntimeException('Only players can book.');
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

$hold = $hold_id ? (booking_query("SELECT b.*, t.turf_name, t.advance_pct, TIMESTAMPDIFF(SECOND, NOW(), b.hold_expires_at) AS secs
                       FROM booking b JOIN turf t ON t.turf_id = b.turf_id
                       WHERE b.booking_id = ? AND b.player_id = ?", [$hold_id, $player_id])[0] ?? null) : null;
$turf = booking_query('SELECT turf_name, advance_pct FROM turf WHERE turf_id = ?', [$turf_id])[0] ?? null;
$courts = booking_query('SELECT court_no, sport FROM court WHERE turf_id = ? ORDER BY court_no', [$turf_id]);

$page_title = 'Book a court'; $active_page = 'find';
include __DIR__ . '/includes/header.php';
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
<?php include __DIR__ . '/includes/footer.php'; ?>