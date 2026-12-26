<?php
/* Feature 3 (Person A): my bookings, cancellation and refunds. */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/auth_functions.php';
require_once __DIR__ . '/includes/booking_functions.php';

$player_id = require_player();

$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
expire_holds();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) throw new RuntimeException('Please reload and try again.');
        $refund = cancel_booking($conn, $player_id, (int) ($_POST['booking_id'] ?? 0), (string) ($_POST['refund'] ?? ''));
        $_SESSION['flash'] = ['type' => 'success', 'text' => 'Booking cancelled. Refund: Tk ' . number_format($refund, 2) . '.'];
    } catch (mysqli_sql_exception $ex) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Could not cancel. Please try again.'];
    } catch (RuntimeException $ex) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => $ex->getMessage()];
    }
    header('Location: my_bookings.php');
    exit;
}

$rows = booking_query("SELECT b.booking_id, b.date, b.start_time, b.end_time, b.status, b.total_price, b.court_no,
                  t.turf_name, t.area, c.sport, d.duration_minutes,
                  TIMESTAMPDIFF(MINUTE, NOW(), TIMESTAMP(b.date, b.start_time)) AS mins,
                  TIMESTAMP(b.date, b.end_time) > NOW() AS not_over, " . PAID . " AS paid
           FROM booking b
           JOIN turf t ON t.turf_id = b.turf_id
           JOIN court c ON c.turf_id = b.turf_id AND c.court_no = b.court_no
           JOIN v_booking_duration d ON d.booking_id = b.booking_id
           WHERE b.player_id = ?
           ORDER BY b.date DESC, b.start_time DESC", [$player_id]);

$groups = ['Upcoming' => [], 'Past and cancelled' => []];
foreach ($rows as $r) {
    $live = $r['not_over'] && in_array($r['status'], ['HELD', 'CONFIRMED'], true);
    $groups[$live ? 'Upcoming' : 'Past and cancelled'][] = $r;
}
$groups['Upcoming'] = array_reverse($groups['Upcoming']);   // soonest first

$page_title = 'My bookings'; $active_page = 'bookings';
include __DIR__ . '/includes/header.php';
?>
<div class="container">
    <div class="page-header"><div><h1>My bookings</h1></div><a class="btn btn-primary" href="find_turf.php">Find a turf</a></div>
<?php foreach ($groups as $title => $list): ?>
    <h2 class="mt-6"><?= $title ?></h2>
    <?php if (!$list): ?><p class="text-muted">Nothing here yet.</p><?php continue; endif; ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Turf</th><th>When</th><th>Price</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($list as $b): $refund = number_format($b['paid'] * refund_percent((int) $b['mins']) / 100, 2, '.', ''); ?>
            <tr>
                <td><?= e($b['turf_name']) ?><br><span class="text-small text-muted"><?= e($b['area'] . ', ' . $b['sport']) ?>, court <?= (int) $b['court_no'] ?></span></td>
                <td><?= e(date('D j M Y', strtotime($b['date']))) ?><br><?= e(substr($b['start_time'], 0, 5) . ' to ' . substr($b['end_time'], 0, 5)) ?> (<?= (int) $b['duration_minutes'] ?> min)</td>
                <td>Tk <?= number_format($b['total_price'], 2) ?></td>
                <td><span class="badge badge-<?= e(strtolower($b['status'])) ?>"><?= e(ucfirst(strtolower($b['status']))) ?></span></td>
                <td>
                <?php if ($title === 'Upcoming' && $b['mins'] > 0): ?>
                    <?php if ($b['status'] === 'HELD'): ?><a class="btn btn-primary btn-sm" href="book_court.php?hold=<?= (int) $b['booking_id'] ?>">Pay advance</a><?php endif; ?>
                    <form method="post" onsubmit="return confirm('Cancel this booking? You will get back Tk <?= $refund ?>.');">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="booking_id" value="<?= (int) $b['booking_id'] ?>">
                        <input type="hidden" name="refund" value="<?= $refund ?>">
                        <button class="btn btn-danger btn-sm">Cancel (refund Tk <?= $refund ?>)</button>
                    </form>
                <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endforeach; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>