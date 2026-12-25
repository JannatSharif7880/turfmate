<?php
/*
 * Fixture, result and standings functions for feature 12 (Person D).
 *
 * Pages that use this file: standings.php and manage_fixtures.php.
 * Every fixture books a real court: a row in booking (player_id NULL) is made
 * first, then the fixture points at it. The booking triggers in schema.sql
 * refuse any slot that clashes with another booking or with maintenance, so a
 * fixture can never take a court someone else has booked.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/tournament_functions.php';

/* ===========================================================================
 * Reading
 * ========================================================================= */

/** The standings table for a league, from the v_standings view, best first. */
function get_standings(int $tournament_id): array
{
    global $conn;

    $sql = "SELECT team_id, team_name, played, won, drawn, lost, goal_diff, points, team_rank
            FROM v_standings
            WHERE tournament_id = ?
            ORDER BY team_rank, team_name";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $tournament_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Every fixture of a tournament with both team names and where and when it is played. */
function get_fixtures(int $tournament_id): array
{
    global $conn;

    $sql = "SELECT f.match_no, f.round, f.team_a_id, f.team_b_id,
                   f.team_a_goals, f.team_b_goals, f.booking_id,
                   ta.team_name AS team_a, tb.team_name AS team_b,
                   b.date, b.start_time, b.end_time, b.court_no,
                   tf.turf_name, tf.area
            FROM fixture f
            JOIN team ta    ON ta.team_id    = f.team_a_id
            JOIN team tb    ON tb.team_id    = f.team_b_id
            JOIN booking b  ON b.booking_id  = f.booking_id
            JOIN turf tf    ON tf.turf_id    = b.turf_id
            WHERE f.tournament_id = ?
            ORDER BY b.date, b.start_time, f.match_no";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $tournament_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** How many fixtures a tournament has, and how many have a score. */
function count_fixtures(int $tournament_id): array
{
    global $conn;

    $sql = "SELECT COUNT(*) AS total,
                   COALESCE(SUM(team_a_goals IS NOT NULL), 0) AS played
            FROM fixture
            WHERE tournament_id = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $tournament_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return ['total' => (int) $row['total'], 'played' => (int) $row['played']];
}

/** Approved teams in a tournament, in the order they registered. */
function get_approved_team_ids(int $tournament_id): array
{
    global $conn;

    $sql = "SELECT team_id
            FROM registration
            WHERE tournament_id = ? AND reg_status = 'APPROVED'
            ORDER BY reg_date, team_id";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $tournament_id);
    $stmt->execute();
    return array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'team_id'));
}

/** Courts for a sport, with the turf they belong to (for choosing a venue). */
function get_courts_for_sport(string $sport): array
{
    global $conn;

    $sql = "SELECT c.turf_id, c.court_no, tf.turf_name, tf.area
            FROM court c
            JOIN turf tf ON tf.turf_id = c.turf_id
            WHERE c.sport = ?
            ORDER BY tf.turf_name, c.court_no";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $sport);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * The court's hourly rate for a slot, or null if the court is not open for the
 * whole slot. Uses the same price bands as Person A's booking feature.
 */
function get_slot_rate(int $turf_id, int $court_no, string $day_type, string $start, string $end): ?float
{
    global $conn;

    $sql = "SELECT rate
            FROM court_pricing
            WHERE turf_id = ? AND court_no = ? AND day_type = ?
              AND band_start <= ? AND band_end >= ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iisss', $turf_id, $court_no, $day_type, $start, $end);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (float) $row['rate'] : null;
}

/** Teams still in a knockout: approved teams that have not lost a game. */
function get_knockout_survivors(int $tournament_id): array
{
    global $conn;

    $sql = "SELECT r.team_id
            FROM registration r
            WHERE r.tournament_id = ? AND r.reg_status = 'APPROVED'
              AND r.team_id NOT IN (
                  SELECT CASE WHEN f.team_a_goals < f.team_b_goals THEN f.team_a_id
                              ELSE f.team_b_id END
                  FROM fixture f
                  WHERE f.tournament_id = ? AND f.team_a_goals IS NOT NULL)
            ORDER BY r.reg_date, r.team_id";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $tournament_id, $tournament_id);
    $stmt->execute();
    return array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'team_id'));
}

function get_team_names(array $team_ids): array
{
    global $conn;
    if (!$team_ids) return [];

    $marks = implode(',', array_fill(0, count($team_ids), '?'));
    $stmt  = $conn->prepare("SELECT team_id, team_name FROM team WHERE team_id IN ($marks)");
    $stmt->bind_param(str_repeat('i', count($team_ids)), ...$team_ids);
    $stmt->execute();
    return array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'team_name', 'team_id');
}

/* ===========================================================================
 * Making fixtures
 * ========================================================================= */

/** League pairings: every team plays every other team once (the "circle" method). */
function league_rounds(array $teams): array
{
    if (count($teams) % 2 === 1) {
        $teams[] = null;                       // odd number: one team rests each round
    }
    $n = count($teams);
    $rounds = [];
    for ($r = 0; $r < $n - 1; $r++) {
        $pairs = [];
        for ($i = 0; $i < $n / 2; $i++) {
            $a = $teams[$i];
            $b = $teams[$n - 1 - $i];
            if ($a !== null && $b !== null) {
                $pairs[] = ($r % 2 === 0) ? [$a, $b] : [$b, $a];
            }
        }
        $rounds['Round ' . ($r + 1)] = $pairs;
        // keep the first team fixed and rotate the rest one place
        $fixed = array_shift($teams);
        array_unshift($teams, array_pop($teams));
        array_unshift($teams, $fixed);
    }
    return $rounds;
}

/** Name of a knockout round from how many teams are in it. */
function knockout_round_name(int $teams_left): string
{
    if ($teams_left <= 2) return 'Final';
    if ($teams_left <= 4) return 'Semi-finals';
    if ($teams_left <= 8) return 'Quarter-finals';
    return 'Round of ' . $teams_left;
}

/** Knockout pairings for one round. With an odd number, the last team goes through without playing. */
function knockout_pairs(array $teams): array
{
    $pairs = [];
    for ($i = 0; $i + 1 < count($teams); $i += 2) {
        $pairs[] = [$teams[$i], $teams[$i + 1]];
    }
    return $pairs;
}

/**
 * Book a court and create the fixtures for the given rounds.
 *
 * $rounds:   ['Round 1' => [[team_a, team_b], ...], ...]
 * $schedule: turf_id, court_no, first_date, first_time ('HH:MM'), minutes, per_day
 *
 * Slots are tried one after another: per_day games a day starting at
 * first_time. A slot is skipped if the court is closed then (no price band)
 * or the booking triggers say it clashes. Everything runs in one transaction:
 * if the games do not fit before the tournament's last day, nothing is saved.
 *
 * Returns the number of fixtures made. Throws RuntimeException if they do not fit.
 */
function schedule_fixtures(array $t, array $rounds, array $schedule): int
{
    global $conn;

    $tid      = (int) $t['tournament_id'];
    $turf_id  = (int) $schedule['turf_id'];
    $court_no = (int) $schedule['court_no'];
    $minutes  = (int) $schedule['minutes'];
    $per_day  = (int) $schedule['per_day'];

    $stmt = $conn->prepare("SELECT COALESCE(MAX(match_no), 0) AS last_no FROM fixture WHERE tournament_id = ?");
    $stmt->bind_param('i', $tid);
    $stmt->execute();
    $match_no = (int) $stmt->get_result()->fetch_assoc()['last_no'];

    $insert_booking = $conn->prepare(
        "INSERT INTO booking (date, start_time, end_time, status, total_price, turf_id, court_no, player_id)
         VALUES (?, ?, ?, 'CONFIRMED', ?, ?, ?, NULL)");
    $insert_fixture = $conn->prepare(
        "INSERT INTO fixture (tournament_id, match_no, round, team_a_id, team_b_id, booking_id)
         VALUES (?, ?, ?, ?, ?, ?)");

    $date   = $schedule['first_date'];
    $slot   = 0;                                      // slot number within the day
    $made   = 0;

    $conn->begin_transaction();
    try {
        foreach ($rounds as $round_name => $pairs) {
            foreach ($pairs as [$team_a, $team_b]) {
                while (true) {
                    if ($slot >= $per_day) {          // day is full: next day
                        $date = date('Y-m-d', strtotime($date . ' +1 day'));
                        $slot = 0;
                    }
                    if ($date > $t['end_date']) {
                        throw new RuntimeException('Not all games fit before the last day, '
                            . format_date($t['end_date']) . '. Start earlier, play more games a day or pick another court.');
                    }

                    $start_ts = strtotime($date . ' ' . $schedule['first_time']) + $slot * $minutes * 60;
                    $start    = date('H:i:s', $start_ts);
                    $end      = date('H:i:s', $start_ts + $minutes * 60);
                    $slot++;

                    if (date('Y-m-d', $start_ts + $minutes * 60) !== $date) {
                        $slot = $per_day;             // would run past midnight: try the next day
                        continue;
                    }

                    // Friday and Saturday are the weekend in Bangladesh
                    $day_type = in_array(date('N', strtotime($date)), ['5', '6'], true) ? 'WEEKEND' : 'WEEKDAY';
                    $rate = get_slot_rate($turf_id, $court_no, $day_type, $start, $end);
                    if ($rate === null) {
                        continue;                     // court closed at that time
                    }
                    $price = $rate * $minutes / 60;

                    try {
                        $insert_booking->bind_param('sssdii', $date, $start, $end, $price, $turf_id, $court_no);
                        $insert_booking->execute();
                    } catch (mysqli_sql_exception $clash) {
                        if ($clash->getCode() === 1644) {
                            continue;                 // trigger: court already booked or under maintenance
                        }
                        throw $clash;
                    }
                    $booking_id = $conn->insert_id;

                    $match_no++;
                    $insert_fixture->bind_param('iisiii', $tid, $match_no, $round_name, $team_a, $team_b, $booking_id);
                    $insert_fixture->execute();
                    $made++;
                    break;
                }
            }
        }
        $conn->commit();
        return $made;
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }
}

/**
 * Remove all fixtures of a tournament (only allowed before any score is in).
 * The fixtures are deleted and their court bookings cancelled, which frees the court.
 */
function clear_fixtures(int $tournament_id): void
{
    global $conn;

    $conn->begin_transaction();
    try {
        $sql = "UPDATE booking
                SET status = 'CANCELLED'
                WHERE booking_id IN (SELECT booking_id FROM fixture WHERE tournament_id = ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('i', $tournament_id);
        $stmt->execute();

        $stmt = $conn->prepare("DELETE FROM fixture WHERE tournament_id = ?");
        $stmt->bind_param('i', $tournament_id);
        $stmt->execute();

        $conn->commit();
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }
}

/* ===========================================================================
 * Results
 * ========================================================================= */

/**
 * Save (or correct) a fixture's score and mark its court booking COMPLETED.
 * The standings view reads the scores, so the table updates at once.
 */
function save_score(int $tournament_id, int $match_no, int $goals_a, int $goals_b): void
{
    global $conn;

    $conn->begin_transaction();
    try {
        $sql = "UPDATE fixture
                SET team_a_goals = ?, team_b_goals = ?
                WHERE tournament_id = ? AND match_no = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('iiii', $goals_a, $goals_b, $tournament_id, $match_no);
        $stmt->execute();

        $sql = "UPDATE booking b
                JOIN fixture f ON f.booking_id = b.booking_id
                SET b.status = 'COMPLETED'
                WHERE f.tournament_id = ? AND f.match_no = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ii', $tournament_id, $match_no);
        $stmt->execute();

        $conn->commit();
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }
}

/* ===========================================================================
 * Display helpers
 * ========================================================================= */

function format_time(string $time): string
{
    return date('g:i a', strtotime($time));
}

/** Group fixtures by round, keeping the order they are played in. */
function fixtures_by_round(array $fixtures): array
{
    $rounds = [];
    foreach ($fixtures as $f) {
        $rounds[$f['round']][] = $f;
    }
    return $rounds;
}
