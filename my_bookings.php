<?php
/* Feature 3 (Person A): my bookings, cancellation and refunds. */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/auth_functions.php';

$player_id = require_player();

// Refund policy: change the hours here if your team decides differently.
const FULL_REFUND_HOURS = 24;   // this long or more before the start: 100%
const HALF_REFUND_HOURS = 6;    // this long or more: 50%, otherwise 0%

function q(string $sql, array $p = []): array {
    global $conn;
    $s = $conn->prepare($sql);
    $s->execute($p);
    $r = $s->get_result();
    return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
}
function refund_percent(int $minutes_left): int {
    if ($minutes_left >= FULL_REFUND_HOURS * 60) return 100;
    return $minutes_left >= HALF_REFUND_HOURS * 60 ? 50 : 0;
}
// Money paid so far for booking b (payments minus refunds)
const PAID = "(SELECT COALESCE(SUM(IF(p.type = 'REFUND', -p.amount, p.amount)), 0) FROM payment p WHERE p.booking_id = b.booking_id)";

function cancel_booking(mysqli $conn, int $player, int $id, string $shown): float {
    $conn->begin_transaction();
    try {
        $b = q("SELECT b.status, TIMESTAMPDIFF(MINUTE, NOW(), TIMESTAMP(b.date, b.start_time)) AS mins, " . PAID . " AS paid
                FROM booking b WHERE b.booking_id = ? AND b.player_id = ? FOR UPDATE", [$id, $player])[0] ?? null;
        if (!$b || !in_array($b['status'], ['HELD', 'CONFIRMED'], true) || $b['mins'] <= 0)
            throw new RuntimeException('This booking can no longer be cancelled.');
        $refund = round($b['paid'] * refund_percent((int) $b['mins']) / 100, 2);
        if (number_format($refund, 2, '.', '') !== $shown)
            throw new RuntimeException('The refund amount has changed. Check it and cancel again.');
        q("UPDATE booking SET status = 'CANCELLED' WHERE booking_id = ?", [$id]);
        if ($refund > 0) {
            q("INSERT INTO payment (amount, type, method, booking_id)
               SELECT ?, 'REFUND', method, booking_id FROM payment
               WHERE booking_id = ? AND type = 'ADVANCE' ORDER BY payment_id LIMIT 1", [$refund, $id]);
        }
        $conn->commit();
        return $refund;
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }
}

$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
q("UPDATE booking SET status = 'EXPIRED' WHERE status = 'HELD' AND hold_expires_at <= NOW()");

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

$rows = q("SELECT b.booking_id, b.date, b.start_time, b.end_time, b.status, b.total_price, b.court_no,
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