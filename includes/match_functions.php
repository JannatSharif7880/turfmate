<?php
/*
 * Matchmaking functions for features 7, 8 and 9 (Person C).
 * All SQL for these features lives here; the pages only call these functions.
 * Values that change are sent as ? placeholders (prepared statements),
 * so nothing a user types can change the SQL.
 */

require_once __DIR__ . '/db.php';

/** Added after MATCH_SELECT to keep only upcoming matches on confirmed bookings (see database/views.sql). */
const ONLY_AVAILABLE = ' JOIN v_available_matches av ON av.match_id = mp.match_id';

const SKILL_LEVELS = ['BEGINNER' => 'Beginner', 'INTERMEDIATE' => 'Intermediate', 'ADVANCED' => 'Advanced'];
const POSITIONS = [
    'Football' => ['Goalkeeper', 'Defender', 'Midfielder', 'Winger', 'Striker'],
    'Cricket'  => ['Batter', 'Bowler', 'All-rounder', 'Wicketkeeper'],
];

/* ---------------------------------------------------------------------------
 * Feature 7: open matches
 * ------------------------------------------------------------------------- */

/**
 * The start of every match query. The court, time, place and cost all come from
 * the booking. spots_left is calculated (places needed - accepted players), never stored.
 * The host is the player who made the booking.
 */
const MATCH_SELECT = "
    SELECT mp.match_id, mp.total_players, mp.players_needed, mp.skill_required,
           mp.min_reliability, mp.status,
           b.booking_id, b.date, b.start_time, b.end_time, b.status AS booking_status,
           b.player_id AS host_id,
           CONCAT(u.first_name, ' ', u.last_name) AS host_name,
           tm.team_name,
           t.turf_name, t.road, t.area, t.city,
           c.court_no, c.sport,
           mc.cost_per_player,
           TIMESTAMP(b.date, b.start_time) <= NOW() AS has_started,
           TIMESTAMP(b.date, b.end_time)   <= NOW() AS has_ended,
           mp.players_needed - (SELECT COUNT(*)
                                FROM match_join mj
                                WHERE mj.match_id = mp.match_id
                                  AND mj.req_status = 'ACCEPTED') AS spots_left
    FROM match_post mp
    JOIN booking b       ON b.booking_id = mp.booking_id
    JOIN user u          ON u.user_id    = b.player_id
    JOIN court c         ON c.turf_id    = b.turf_id AND c.court_no = b.court_no
    JOIN turf t          ON t.turf_id    = b.turf_id
    JOIN v_match_cost mc ON mc.match_id  = mp.match_id
    LEFT JOIN team tm    ON tm.team_id   = mp.team_id";

/**
 * Browse page. Upcoming matches on confirmed bookings, soonest first.
 * Full matches are included because players can still join their waitlist.
 *
 * $filters keys (all optional):
 *   sport 'Football', area 'Mirpur', date '2026-12-29', from_time '17:00',
 *   skill 'BEGINNER' (matches for that level, plus matches open to any level),
 *   open_only true   (hide full matches)
 */
function get_open_matches(array $filters = []): array
{
    global $conn;

    $where  = [];
    $values = [];

    if (!empty($filters['sport'])) {
        $where[]  = 'c.sport = ?';
        $values[] = $filters['sport'];
    }
    if (!empty($filters['area'])) {
        $where[]  = 't.area = ?';
        $values[] = $filters['area'];
    }
    if (!empty($filters['date'])) {
        $where[]  = 'b.date = ?';
        $values[] = $filters['date'];
    }
    if (!empty($filters['from_time'])) {
        $where[]  = 'b.start_time >= ?';
        $values[] = $filters['from_time'];
    }
    if (!empty($filters['skill'])) {
        $where[]  = '(mp.skill_required = ? OR mp.skill_required IS NULL)';
        $values[] = $filters['skill'];
    }
    if (!empty($filters['open_only'])) {
        $where[] = "mp.status = 'OPEN'";
    }

    $sql = MATCH_SELECT . ONLY_AVAILABLE . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY b.date, b.start_time';

    $stmt = $conn->prepare($sql);
    if ($values) {
        $stmt->bind_param(str_repeat('s', count($values)), ...$values);   // every filter is text
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Look for match page, top section. Upcoming matches this player could join right now:
 * places left, not their own, not already asked, and their reliability score is high enough.
 * Best fit first: one point each for the right skill level, a sport they have played
 * and an area they have played in. Visitors ($player_id = 0) just get the soonest matches.
 */
function get_suggested_matches(int $player_id, int $limit = 3): array
{
    global $conn;

    $where  = "mp.status = 'OPEN'";
    $order  = 'b.date, b.start_time';
    $values = [];

    if ($player_id !== 0) {
        $where .= " AND b.player_id <> ?
                    AND NOT EXISTS (SELECT 1 FROM match_join mj
                                    WHERE mj.match_id = mp.match_id AND mj.player_id = ?
                                      AND mj.req_status <> 'WITHDRAWN')
                    AND (mp.min_reliability IS NULL OR mp.min_reliability <= ?)";
        $values = [$player_id, $player_id, get_reliability($player_id)];

        // "this player hosted or joined a match with the same sport / area"
        $played = "EXISTS (SELECT 1
                           FROM match_post mp2
                           JOIN booking b2 ON b2.booking_id = mp2.booking_id
                           JOIN court c2   ON c2.turf_id = b2.turf_id AND c2.court_no = b2.court_no
                           JOIN turf t2    ON t2.turf_id = b2.turf_id
                           LEFT JOIN match_join j2 ON j2.match_id = mp2.match_id
                                                  AND j2.player_id = ? AND j2.req_status = 'ACCEPTED'
                           WHERE (b2.player_id = ? OR j2.player_id IS NOT NULL) AND ";
        $order = "(mp.skill_required IS NULL
                   OR mp.skill_required = (SELECT skill_level FROM player WHERE user_id = ?))
                  + $played c2.sport = c.sport)
                  + $played t2.area = t.area) DESC, " . $order;
        array_push($values, $player_id, $player_id, $player_id, $player_id, $player_id);
    }
    $values[] = $limit;

    $stmt = $conn->prepare(MATCH_SELECT . ONLY_AVAILABLE . " WHERE $where ORDER BY $order LIMIT ?");
    $stmt->bind_param(str_repeat('s', count($values) - 1) . 'i', ...$values);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Look for match page, below the results. Upcoming matches that are not in $shown_ids.
 * "similarity" counts how many of the search filters each one fits, and the most
 * similar come first. A date within 3 days, or a start up to 1 hour earlier, counts as similar.
 */
function get_other_matches(array $filters, array $shown_ids): array
{
    global $conn;

    $points = ['0'];
    $values = [];
    $tests  = [
        'sport'     => 'c.sport = ?',
        'area'      => 't.area = ?',
        'skill'     => '(mp.skill_required <=> ? OR mp.skill_required IS NULL)',
        'date'      => 'ABS(DATEDIFF(b.date, ?)) <= 3',
        'from_time' => "b.start_time >= SUBTIME(?, '01:00:00')",
    ];
    foreach ($tests as $key => $test) {
        if (!empty($filters[$key])) {
            $points[] = "($test)";
            $values[] = $filters[$key];
        }
    }

    $where = '1 = 1';
    if (!empty($filters['open_only'])) {
        $where .= " AND mp.status = 'OPEN'";
    }
    if ($shown_ids) {
        $where .= ' AND mp.match_id NOT IN (' . implode(', ', array_fill(0, count($shown_ids), '?')) . ')';
        array_push($values, ...$shown_ids);
    }

    $select = str_replace('FROM match_post mp', ', ' . implode(' + ', $points) . ' AS similarity FROM match_post mp', MATCH_SELECT);
    $stmt = $conn->prepare($select . ONLY_AVAILABLE . " WHERE $where ORDER BY similarity DESC, b.date, b.start_time");
    if ($values) {
        $stmt->bind_param(str_repeat('s', count($values)), ...$values);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Create page. The player's bookings that can become a match:
 * confirmed, not started yet, and not already used for a match (NOT EXISTS).
 */
function get_bookings_for_match(int $player_id): array
{
    global $conn;

    $sql = "SELECT b.booking_id, b.date, b.start_time, b.end_time, b.total_price,
                   t.turf_name, c.court_no, c.sport, c.capacity
            FROM booking b
            JOIN turf t  ON t.turf_id = b.turf_id
            JOIN court c ON c.turf_id = b.turf_id AND c.court_no = b.court_no
            WHERE b.player_id = ?
              AND b.status = 'CONFIRMED'
              AND TIMESTAMP(b.date, b.start_time) > NOW()
              AND NOT EXISTS (SELECT 1 FROM match_post mp WHERE mp.booking_id = b.booking_id)
            ORDER BY b.date, b.start_time";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $player_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Create page. Opens a booking as a match. Returns the new match_id, or null if
 * the booking is not allowed (not theirs, not confirmed, started, or already a match).
 * INSERT ... SELECT checks the booking and saves the match in one statement.
 */
function create_match(int $player_id, int $booking_id, int $total_players, int $players_needed,
                      ?string $skill_required, ?float $min_reliability): ?int
{
    global $conn;

    $sql = "INSERT INTO match_post (total_players, players_needed, skill_required, min_reliability, booking_id)
            SELECT ?, ?, ?, ?, b.booking_id
            FROM booking b
            WHERE b.booking_id = ?
              AND b.player_id = ?
              AND b.status = 'CONFIRMED'
              AND TIMESTAMP(b.date, b.start_time) > NOW()";

    try {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('iisdii', $total_players, $players_needed, $skill_required,
                          $min_reliability, $booking_id, $player_id);
        $stmt->execute();
    } catch (mysqli_sql_exception $ex) {
        if ($ex->getCode() === 1062) {   // UNIQUE(booking_id): this booking already has a match
            return null;
        }
        throw $ex;
    }
    return $stmt->affected_rows === 1 ? $conn->insert_id : null;
}
/** Choices for the sport filter: every sport that has a court. */
function get_match_sports(): array
{
    global $conn;
    return array_column($conn->query('SELECT DISTINCT sport FROM court ORDER BY sport')->fetch_all(MYSQLI_ASSOC), 'sport');
}

/** Choices for the area filter: every area that has a turf. */
function get_match_areas(): array
{
    global $conn;
    return array_column($conn->query('SELECT DISTINCT area FROM turf ORDER BY area')->fetch_all(MYSQLI_ASSOC), 'area');
}

/* ---------------------------------------------------------------------------
 * Feature 8: joining a match
 * ------------------------------------------------------------------------- */

/** Match page. One match by id, or null if it does not exist. */
function get_match(int $match_id): ?array
{
    global $conn;

    $stmt = $conn->prepare(MATCH_SELECT . ' WHERE mp.match_id = ?');
    $stmt->bind_param('i', $match_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/** Match page. The accepted players, in the order they asked. */
function get_accepted_players(int $match_id): array
{
    global $conn;

    $sql = "SELECT p.user_id, CONCAT(u.first_name, ' ', u.last_name) AS player_name,
                   p.skill_level, r.reliability, mj.attended
            FROM match_join mj
            JOIN player p               ON p.user_id   = mj.player_id
            JOIN user u                 ON u.user_id   = p.user_id
            JOIN v_player_reliability r ON r.player_id = p.user_id
            WHERE mj.match_id = ? AND mj.req_status = 'ACCEPTED'
            ORDER BY mj.requested_at";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $match_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** This player's request status for a match (PENDING, ACCEPTED ...), or null if they never asked. */
function get_request_status(int $match_id, int $player_id): ?string
{
    global $conn;

    $stmt = $conn->prepare('SELECT req_status FROM match_join WHERE match_id = ? AND player_id = ?');
    $stmt->bind_param('ii', $match_id, $player_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc()['req_status'] ?? null;
}

/** A player's reliability score, 0 to 100. */
function get_reliability(int $player_id): float
{
    global $conn;

    $stmt = $conn->prepare('SELECT reliability FROM v_player_reliability WHERE player_id = ?');
    $stmt->bind_param('i', $player_id);
    $stmt->execute();
    return (float) ($stmt->get_result()->fetch_assoc()['reliability'] ?? 0);
}

/** Runs $work inside a transaction. Any error undoes everything it did. */
function in_transaction(callable $work)
{
    global $conn;

    $conn->begin_transaction();
    try {
        $result = $work();
        $conn->commit();
        return $result;
    } catch (Throwable $ex) {
        $conn->rollback();
        throw $ex;
    }
}

/**
 * Locks one match until the transaction ends (FOR UPDATE) and returns its current state.
 * Every action below starts with this, so two actions on the same match run one after
 * the other. That is why two acceptances at the same moment can never overfill it.
 */
function lock_match(int $match_id): array
{
    global $conn;

    $stmt = $conn->prepare(
        "SELECT mp.status, mp.players_needed, mp.min_reliability,
                b.player_id AS host_id, b.status AS booking_status,
                TIMESTAMP(b.date, b.start_time) <= NOW() AS has_started,
                TIMESTAMP(b.date, b.end_time)   <= NOW() AS has_ended
         FROM match_post mp
         JOIN booking b ON b.booking_id = mp.booking_id
         WHERE mp.match_id = ?
         FOR UPDATE");
    $stmt->bind_param('i', $match_id);
    $stmt->execute();
    $match = $stmt->get_result()->fetch_assoc();

    if (!$match || $match['status'] === 'CANCELLED'
            || !in_array($match['booking_status'], ['CONFIRMED', 'COMPLETED'], true)) {
        throw new DomainException('This match is no longer active.');
    }
    return $match;
}

function count_accepted(int $match_id): int
{
    global $conn;

    $stmt = $conn->prepare("SELECT COUNT(*) AS n FROM match_join WHERE match_id = ? AND req_status = 'ACCEPTED'");
    $stmt->bind_param('i', $match_id);
    $stmt->execute();
    return (int) $stmt->get_result()->fetch_assoc()['n'];
}

function set_request_status(int $match_id, int $player_id, string $status): void
{
    global $conn;

    $stmt = $conn->prepare('UPDATE match_join SET req_status = ? WHERE match_id = ? AND player_id = ?');
    $stmt->bind_param('sii', $status, $match_id, $player_id);
    $stmt->execute();
}

function set_match_status(int $match_id, string $status): void
{
    global $conn;

    $stmt = $conn->prepare('UPDATE match_post SET status = ? WHERE match_id = ?');
    $stmt->bind_param('si', $status, $match_id);
    $stmt->execute();
}

/**
 * A player asks to join. Returns the new status: PENDING, or WAITLISTED if the match is full.
 * Like every action here, it throws a DomainException with a message for the user if refused.
 */
function request_to_join(int $match_id, int $player_id): string
{
    return in_transaction(function () use ($match_id, $player_id) {
        global $conn;
        $match = lock_match($match_id);

        if ($match['has_started']) {
            throw new DomainException('This match has already started.');
        }
        if ((int) $match['host_id'] === $player_id) {
            throw new DomainException('You are hosting this match, so you are already in it.');
        }
        if ($match['min_reliability'] !== null && get_reliability($player_id) < (float) $match['min_reliability']) {
            throw new DomainException('Your reliability score is too low for this match.');
        }

        $current = get_request_status($match_id, $player_id);
        if ($current === 'REJECTED') {
            throw new DomainException('The host did not accept your request for this match.');
        }
        if ($current !== null && $current !== 'WITHDRAWN') {
            throw new DomainException('You have already asked to join this match.');
        }

        $new_status = $match['status'] === 'FULL' ? 'WAITLISTED' : 'PENDING';

        // A player who withdrew earlier already has a row, so it is reused.
        // requested_at restarts, which puts them at the back of the waitlist.
        $stmt = $conn->prepare(
            "INSERT INTO match_join (player_id, match_id, req_status) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE req_status = VALUES(req_status), requested_at = NOW()");
        $stmt->bind_param('iis', $player_id, $match_id, $new_status);
        $stmt->execute();
        return $new_status;
    });
}

/** Host only. Requests waiting for an answer and the waitlist, earliest first. */
function get_waiting_requests(int $match_id): array
{
    global $conn;

    $sql = "SELECT p.user_id, CONCAT(u.first_name, ' ', u.last_name) AS player_name,
                   p.skill_level, r.reliability, mj.req_status, mj.requested_at
            FROM match_join mj
            JOIN player p               ON p.user_id   = mj.player_id
            JOIN user u                 ON u.user_id   = p.user_id
            JOIN v_player_reliability r ON r.player_id = p.user_id
            WHERE mj.match_id = ? AND mj.req_status IN ('PENDING', 'WAITLISTED')
            ORDER BY mj.requested_at, mj.player_id";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $match_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * The host accepts or rejects a request.
 * When the last place is taken a trigger sets the match to FULL, and everyone still
 * waiting moves to the waitlist, keeping their place in line.
 */
function answer_request(int $match_id, int $host_id, int $player_id, bool $accept): void
{
    in_transaction(function () use ($match_id, $host_id, $player_id, $accept) {
        global $conn;
        $match = lock_match($match_id);

        if ((int) $match['host_id'] !== $host_id) {
            throw new DomainException('Only the host can answer requests.');
        }
        if ($match['has_started']) {
            throw new DomainException('This match has already started.');
        }

        $current = get_request_status($match_id, $player_id);
        if (!in_array($current, ['PENDING', 'WAITLISTED'], true)) {
            throw new DomainException('This request has already been answered or withdrawn.');
        }
        if (!$accept) {
            set_request_status($match_id, $player_id, 'REJECTED');
            return;
        }

        $accepted = count_accepted($match_id);
        if ($accepted >= (int) $match['players_needed']) {
            throw new DomainException('The match is already full.');
        }
        set_request_status($match_id, $player_id, 'ACCEPTED');

        if ($accepted + 1 >= (int) $match['players_needed']) {
            // The match_auto_close trigger has just set the match to FULL.
            $stmt = $conn->prepare(
                "UPDATE match_join SET req_status = 'WAITLISTED' WHERE match_id = ? AND req_status = 'PENDING'");
            $stmt->bind_param('i', $match_id);
            $stmt->execute();
        }
    });
}

/**
 * A player leaves the match, or takes back a request.
 * If an accepted player leaves, the earliest waitlisted player gets the place.
 * If nobody is waiting, the match opens again.
 */
function leave_match(int $match_id, int $player_id): void
{
    in_transaction(function () use ($match_id, $player_id) {
        global $conn;
        $match = lock_match($match_id);

        if ($match['has_started']) {
            throw new DomainException('This match has already started, so you can no longer leave it.');
        }
        $current = get_request_status($match_id, $player_id);
        if (!in_array($current, ['PENDING', 'WAITLISTED', 'ACCEPTED'], true)) {
            throw new DomainException('You are not in this match.');
        }

        set_request_status($match_id, $player_id, 'WITHDRAWN');
        if ($current !== 'ACCEPTED') {
            return;   // they had no place, so nothing to pass on
        }

        $stmt = $conn->prepare(
            "SELECT player_id FROM match_join
             WHERE match_id = ? AND req_status = 'WAITLISTED'
             ORDER BY requested_at, player_id
             LIMIT 1");
        $stmt->bind_param('i', $match_id);
        $stmt->execute();
        $next = $stmt->get_result()->fetch_assoc();

        if ($next) {
            set_request_status($match_id, (int) $next['player_id'], 'ACCEPTED');
        } else {
            set_match_status($match_id, 'OPEN');
        }
    });
}

/* ---------------------------------------------------------------------------
 * Feature 9: attendance, ratings and profiles
 * ------------------------------------------------------------------------- */

/**
 * The host marks who came. $attendance is [player_id => true or false].
 * Only accepted players are updated. A no-show lowers the reliability score.
 */
function mark_attendance(int $match_id, int $host_id, array $attendance): void
{
    in_transaction(function () use ($match_id, $host_id, $attendance) {
        global $conn;
        $match = lock_match($match_id);

        if ((int) $match['host_id'] !== $host_id) {
            throw new DomainException('Only the host can mark attendance.');
        }
        if (!$match['has_ended']) {
            throw new DomainException('You can mark attendance after the match ends.');
        }

        $stmt = $conn->prepare(
            "UPDATE match_join SET attended = ?
             WHERE match_id = ? AND player_id = ? AND req_status = 'ACCEPTED'");
        foreach ($attendance as $player_id => $came) {
            $came = (int) $came;
            $stmt->bind_param('iii', $came, $match_id, $player_id);
            $stmt->execute();
        }
    });
}

/**
 * Everyone who really played: the host, plus accepted players marked as present.
 * Each row also has the scores $rater_id already gave them (NULL if not rated yet).
 */
function get_co_players(int $match_id, int $rater_id): array
{
    global $conn;

    $sql = "SELECT u.user_id, CONCAT(u.first_name, ' ', u.last_name) AS player_name,
                   pr.punctuality, pr.teamwork, pr.behaviour
            FROM (SELECT b.player_id
                  FROM match_post mp JOIN booking b ON b.booking_id = mp.booking_id
                  WHERE mp.match_id = ?
                  UNION
                  SELECT player_id FROM match_join
                  WHERE match_id = ? AND req_status = 'ACCEPTED' AND attended = TRUE) played
            JOIN user u ON u.user_id = played.player_id
            LEFT JOIN player_review pr
                   ON pr.match_id = ? AND pr.rater_id = ? AND pr.ratee_id = u.user_id
            ORDER BY u.first_name, u.last_name";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iiii', $match_id, $match_id, $match_id, $rater_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Saves one rating. The INSERT ... SELECT only adds a row if the match has ended and
 * BOTH people really played, so outsiders and no-shows cannot rate or be rated.
 * The primary key (rater, ratee, match) allows one rating per person per match.
 */
function rate_player(int $match_id, int $rater_id, int $ratee_id,
                     int $punctuality, int $teamwork, int $behaviour): void
{
    global $conn;

    if ($rater_id === $ratee_id) {
        throw new DomainException('You cannot rate yourself.');
    }

    $played = "(b.player_id = ? OR EXISTS (SELECT 1 FROM match_join mj
                                           WHERE mj.match_id = mp.match_id AND mj.player_id = ?
                                             AND mj.req_status = 'ACCEPTED' AND mj.attended = TRUE))";
    $sql = "INSERT INTO player_review (rater_id, ratee_id, match_id, punctuality, teamwork, behaviour)
            SELECT ?, ?, mp.match_id, ?, ?, ?
            FROM match_post mp
            JOIN booking b ON b.booking_id = mp.booking_id
            WHERE mp.match_id = ?
              AND mp.status <> 'CANCELLED'
              AND b.status IN ('CONFIRMED', 'COMPLETED')
              AND TIMESTAMP(b.date, b.end_time) <= NOW()
              AND $played
              AND $played";

    try {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('iiiiiiiiii', $rater_id, $ratee_id, $punctuality, $teamwork, $behaviour,
                          $match_id, $rater_id, $rater_id, $ratee_id, $ratee_id);
        $stmt->execute();
    } catch (mysqli_sql_exception $ex) {
        if ($ex->getCode() === 1062) {
            throw new DomainException('You have already rated this player for this match.');
        }
        throw $ex;
    }
    if ($stmt->affected_rows !== 1) {
        throw new DomainException('You can only rate people who played in the same match as you.');
    }
}

/** Profile page. One player with their scores, or null. Every number is calculated, not stored. */
function get_player_profile(int $player_id): ?array
{
    global $conn;

    $sql = "SELECT p.user_id, u.first_name, u.last_name, p.skill_level, r.reliability,
                   rev.review_count, rev.punctuality, rev.teamwork, rev.behaviour,
                   (SELECT COUNT(*) FROM match_join mj
                    WHERE mj.player_id = p.user_id AND mj.req_status = 'ACCEPTED' AND mj.attended = TRUE)  AS attended_count,
                   (SELECT COUNT(*) FROM match_join mj
                    WHERE mj.player_id = p.user_id AND mj.req_status = 'ACCEPTED' AND mj.attended = FALSE) AS no_show_count
            FROM player p
            JOIN user u                 ON u.user_id   = p.user_id
            JOIN v_player_reliability r ON r.player_id = p.user_id
            LEFT JOIN (SELECT ratee_id, COUNT(*) AS review_count,
                              AVG(punctuality) AS punctuality, AVG(teamwork) AS teamwork, AVG(behaviour) AS behaviour
                       FROM player_review
                       GROUP BY ratee_id) rev ON rev.ratee_id = p.user_id
            WHERE p.user_id = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $player_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/** A player's preferred positions (multivalued attribute, so it has its own table). */
function get_positions(int $player_id): array
{
    global $conn;

    $stmt = $conn->prepare('SELECT position FROM player_position WHERE player_id = ? ORDER BY position');
    $stmt->bind_param('i', $player_id);
    $stmt->execute();
    return array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'position');
}

/** Saves skill level and positions together: the old positions are replaced by the new ones. */
function update_player_profile(int $player_id, string $skill_level, array $positions): void
{
    in_transaction(function () use ($player_id, $skill_level, $positions) {
        global $conn;

        $stmt = $conn->prepare('UPDATE player SET skill_level = ? WHERE user_id = ?');
        $stmt->bind_param('si', $skill_level, $player_id);
        $stmt->execute();

        $stmt = $conn->prepare('DELETE FROM player_position WHERE player_id = ?');
        $stmt->bind_param('i', $player_id);
        $stmt->execute();

        $stmt = $conn->prepare('INSERT INTO player_position (player_id, position) VALUES (?, ?)');
        foreach ($positions as $position) {
            $stmt->bind_param('is', $player_id, $position);
            $stmt->execute();
        }
    });
}

/**
 * Every match a player hosts or has a request in, latest first.
 * my_status is NULL when they are the host.
 */
function get_player_matches(int $player_id): array
{
    global $conn;

    $sql = "SELECT m.*, me.req_status AS my_status, me.attended
            FROM (" . MATCH_SELECT . ") m
            LEFT JOIN match_join me ON me.match_id = m.match_id AND me.player_id = ?
            WHERE m.host_id = ? OR me.req_status IN ('PENDING', 'WAITLISTED', 'ACCEPTED')
            ORDER BY m.date DESC, m.start_time DESC";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $player_id, $player_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/* ---------------------------------------------------------------------------
 * Display helpers
 * ------------------------------------------------------------------------- */

/** "7:00 to 8:30 PM" */
function format_match_time(string $start, string $end): string
{
    $s = strtotime($start);
    $e = strtotime($end);
    $same_half = date('A', $s) === date('A', $e);
    return date($same_half ? 'g:i' : 'g:i A', $s) . ' to ' . date('g:i A', $e);
}

/** "Intermediate players, reliability 60 or above" or "Any skill level" */
function match_requirements(array $m): string
{
    $text = $m['skill_required'] === null
        ? 'Any skill level'
        : (SKILL_LEVELS[$m['skill_required']] ?? $m['skill_required']) . ' players';
    if ($m['min_reliability'] !== null) {
        $text .= ', reliability ' . (float) $m['min_reliability'] . ' or above';
    }
    return $text;
}

function is_player(): bool
{
    return !empty($_SESSION['user_id'])
        && in_array('player', $_SESSION['roles'] ?? [], true);
}

/** Cancelled matches include those whose booking was cancelled. */
function match_is_cancelled(array $m): bool
{
    return $m['status'] === 'CANCELLED' || !in_array($m['booking_status'], ['CONFIRMED', 'COMPLETED'], true);
}

/** Where a match stands now: [css class, label]. */
function match_badge(array $m): array
{
    if (match_is_cancelled($m))   return ['badge-cancelled', 'Cancelled'];
    if ($m['has_ended'])          return ['badge-completed', 'Finished'];
    if ($m['has_started'])        return ['badge-held', 'Being played'];
    if ($m['status'] === 'FULL')  return ['badge-full', 'Full, waitlist open'];
    return ['badge-open', 'Open'];
}

/** Percentage of the places already filled, for the places bar. */
function places_filled_pct(array $m): int
{
    $filled = $m['players_needed'] - max(0, $m['spots_left']);
    return (int) round(100 * $filled / $m['players_needed']);
}

/** Picture for a match: cricket nets, or a football pitch by day or night. */
function match_image(array $m): string
{
    if ($m['sport'] === 'Cricket') return 'turf-nets.svg';
    return $m['start_time'] >= '17:30:00' ? 'turf-night.svg' : 'turf-day.svg';
}

/** "Rahim Ahmed" -> "RA" */
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    return mb_strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
}

/** Did this player come? true, false, or null if the host has not marked it. */
function get_attendance(array $players, int $player_id): ?bool
{
    foreach ($players as $p) {
        if ((int) $p['user_id'] === $player_id) {
            return $p['attended'] === null ? null : (bool) $p['attended'];
        }
    }
    return null;
}
