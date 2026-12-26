<?php

require_once __DIR__ . '/db.php';


const FULL_REFUND_HOURS = 24;   // this long or more before the start: 100%
const HALF_REFUND_HOURS = 6;    // this long or more: 50%, otherwise 0%

function booking_query(string $sql, array $p = []): array {
    global $conn;
    $s = $conn->prepare($sql);
    $s->execute($p);
    $r = $s->get_result();
    return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
}
function expire_holds(): void {
    booking_query("UPDATE booking SET status = 'EXPIRED' WHERE status = 'HELD' AND hold_expires_at <= NOW()");
}

/** Checks the slot and returns its price. Each price band is charged for the minutes used in it. */
function slot_price(int $turf, int $court, string $date, string $start, string $end): float {
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
    if (!$d || $d->format('Y-m-d') !== $date || !preg_match($time, $start) || !preg_match($time, $end))
        throw new RuntimeException('Give a valid date, start time and end time.');
    if ($end <= $start) throw new RuntimeException('The end time must be after the start time.');
    if (booking_query('SELECT TIMESTAMP(?, ?) <= NOW() AS past', [$date, $start])[0]['past'])
        throw new RuntimeException('That time has already started.');

    $bands = booking_query("SELECT TIME_TO_SEC(band_start) AS s, TIME_TO_SEC(band_end) AS e, rate FROM court_pricing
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

/** Make a booking. Locks the court, so two people can never both get the same time. */
function create_booking(mysqli $conn, int $turf, int $court, string $date, string $start, string $end, ?int $player): int {
    $price = slot_price($turf, $court, $date, $start, $end);
    $conn->begin_transaction();
    try {
        booking_query('SELECT court_no FROM court WHERE turf_id = ? AND court_no = ? FOR UPDATE', [$turf, $court]);
        $clash = booking_query("SELECT booking_id FROM booking WHERE turf_id = ? AND court_no = ? AND date = ?
                      AND start_time < ? AND end_time > ?
                      AND (status IN ('CONFIRMED','COMPLETED') OR (status = 'HELD' AND hold_expires_at > NOW()))
                    FOR UPDATE", [$turf, $court, $date, $end, $start]);
        if ($clash) throw new RuntimeException('Someone has already booked part of that time.');
        booking_query("INSERT INTO booking (date, start_time, end_time, status, hold_expires_at, total_price, turf_id, court_no, player_id)
           VALUES (?, ?, ?, ?, IF(? IS NULL, NULL, NOW() + INTERVAL 5 MINUTE), ?, ?, ?, ?)",
          [$date, $start, $end, $player === null ? 'CONFIRMED' : 'HELD', $player, $price, $turf, $court, $player]);   // triggers also check maintenance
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
    $b = booking_query('SELECT turf_id, court_no FROM booking WHERE booking_id = ? AND player_id = ?', [$id, $player])[0] ?? null;
    if (!$b) throw new RuntimeException('Booking not found.');
    $conn->begin_transaction();
    try {
        booking_query('SELECT court_no FROM court WHERE turf_id = ? AND court_no = ? FOR UPDATE', [$b['turf_id'], $b['court_no']]);
        $r = booking_query("SELECT b.status, b.hold_expires_at > NOW() AS live, b.total_price, t.advance_pct,
                  EXISTS (SELECT 1 FROM maintenance m WHERE m.turf_id = b.turf_id AND m.court_no = b.court_no
                          AND m.block_start < TIMESTAMP(b.date, b.end_time)
                          AND m.block_end > TIMESTAMP(b.date, b.start_time)) AS closed
                FROM booking b JOIN turf t ON t.turf_id = b.turf_id WHERE b.booking_id = ? FOR UPDATE", [$id])[0];
        if ($r['status'] !== 'HELD' || !$r['live']) throw new RuntimeException('This hold has expired. Book the slot again.');
        if ($r['closed']) throw new RuntimeException('The court is now closed for maintenance at that time.');
        $advance = round($r['total_price'] * $r['advance_pct'] / 100, 2);
        if ($advance > 0) booking_query("INSERT INTO payment (amount, type, method, booking_id) VALUES (?, 'ADVANCE', ?, ?)", [$advance, $method, $id]);
        booking_query("UPDATE booking SET status = 'CONFIRMED' WHERE booking_id = ?", [$id]);
        $conn->commit();
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }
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
        $b = booking_query("SELECT b.status, TIMESTAMPDIFF(MINUTE, NOW(), TIMESTAMP(b.date, b.start_time)) AS mins, " . PAID . " AS paid
                FROM booking b WHERE b.booking_id = ? AND b.player_id = ? FOR UPDATE", [$id, $player])[0] ?? null;
        if (!$b || !in_array($b['status'], ['HELD', 'CONFIRMED'], true) || $b['mins'] <= 0)
            throw new RuntimeException('This booking can no longer be cancelled.');
        $refund = round($b['paid'] * refund_percent((int) $b['mins']) / 100, 2);
        if (number_format($refund, 2, '.', '') !== $shown)
            throw new RuntimeException('The refund amount has changed. Check it and cancel again.');
        booking_query("UPDATE booking SET status = 'CANCELLED' WHERE booking_id = ?", [$id]);
        if ($refund > 0) {
            booking_query("INSERT INTO payment (amount, type, method, booking_id)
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
