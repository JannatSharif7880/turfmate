<?php
/*
 * Tournament functions for feature 10 (Person D).
 *
 * The pages tournaments.php, tournament.php, create_tournament.php and
 * my_tournaments.php only call the functions in this file. All database
 * work for feature 10 happens here; the pages never contain SQL.
 *
 * Every query was written and tested in phpMyAdmin first (feature10_queries.sql).
 * Values that change are sent as ? placeholders through prepared statements,
 * so nothing a user types can change the SQL (no SQL injection).
 */

require_once __DIR__ . '/db.php';

const TOURNAMENT_SPORTS  = ['Football', 'Cricket'];
const TOURNAMENT_FORMATS = ['LEAGUE' => 'League', 'KNOCKOUT' => 'Knockout'];

/* ---------------------------------------------------------------------------
 * Database functions
 * ------------------------------------------------------------------------- */

/** The start of every tournament query (Step 1): tournament + places left + organiser name. */
const TOURNAMENT_SELECT = "
    SELECT t.*, p.places_left, o.org_name AS organiser_name
    FROM tournament t
    JOIN v_tournament_places p ON t.tournament_id = p.tournament_id
    JOIN organiser o           ON t.organiser_id  = o.user_id";

/**
 * Browse page (Steps 1 and 2). Tournaments matching the filters, soonest first.
 *
 * $filters keys (all optional; only the ones filled in are added to WHERE):
 *   sport      'Football'     -> t.sport = ?
 *   from_date  '2026-12-15'   -> t.start_date >= ?
 *   max_fee    2500           -> t.entry_fee <= ?
 *   open_only  true           -> t.reg_deadline >= CURDATE() AND p.places_left > 0
 */
function get_tournaments(array $filters = []): array
{
    global $conn;

    $where  = [];   // the conditions, for example "t.sport = ?"
    $types  = '';   // one letter per ?: s = text, d = decimal number, i = integer
    $values = [];   // the values for the ?s, in the same order

    if (!empty($filters['sport'])) {
        $where[]  = 't.sport = ?';
        $types   .= 's';
        $values[] = $filters['sport'];
    }
    if (!empty($filters['from_date'])) {
        $where[]  = 't.start_date >= ?';
        $types   .= 's';
        $values[] = $filters['from_date'];
    }
    if (isset($filters['max_fee'])) {
        $where[]  = 't.entry_fee <= ?';
        $types   .= 'd';
        $values[] = $filters['max_fee'];
    }
    if (!empty($filters['open_only'])) {
        // no ? here: "open" always means the same thing
        $where[] = 't.reg_deadline >= CURDATE() AND p.places_left > 0';
    }

    $sql = TOURNAMENT_SELECT;
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY t.start_date';

    $stmt = $conn->prepare($sql);
    if ($values) {
        $stmt->bind_param($types, ...$values);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Details page (Step 3). One tournament by id, or null if it does not exist. */
function get_tournament(int $id): ?array
{
    global $conn;

    $sql = TOURNAMENT_SELECT . ' WHERE t.tournament_id = ?';

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    return $row ?: null;
}

/**
 * My tournaments page (Step 4). One organiser's tournaments, with the number
 * of registrations waiting for approval (a correlated subquery).
 */
function get_organiser_tournaments(int $organiser_id): array
{
    global $conn;

    $sql = "SELECT t.*, p.places_left, o.org_name AS organiser_name,
                   (SELECT COUNT(*)
                    FROM registration r
                    WHERE r.reg_status = 'PENDING'
                      AND r.tournament_id = t.tournament_id) AS pending_count
            FROM tournament t
            JOIN v_tournament_places p ON t.tournament_id = p.tournament_id
            JOIN organiser o           ON t.organiser_id  = o.user_id
            WHERE t.organiser_id = ?
            ORDER BY t.start_date";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $organiser_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Details page (Step 5). Approved teams in a tournament, with the captain's
 * name and the number of players (a correlated subquery on team_member).
 */
function get_approved_teams(int $tournament_id): array
{
    global $conn;

    $sql = "SELECT tm.team_name,
                   CONCAT(u.first_name, ' ', u.last_name) AS captain,
                   r.reg_date,
                   (SELECT COUNT(*)
                    FROM team_member m
                    WHERE m.team_id = tm.team_id) AS squad_size
            FROM registration r
            JOIN team tm ON r.team_id     = tm.team_id
            JOIN user u  ON tm.captain_id = u.user_id
            WHERE r.tournament_id = ? AND r.reg_status = 'APPROVED'
            ORDER BY r.reg_date";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $tournament_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Create page (Step 6). Saves a new tournament and returns its new id.
 * tournament_id is left out: AUTO_INCREMENT gives the next number.
 */
function create_tournament(array $data, int $organiser_id): int
{
    global $conn;

    $sql = "INSERT INTO tournament
                (t_name, format, sport, entry_fee, reg_deadline, max_teams,
                 min_team_size, max_team_size, start_date, end_date, organiser_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        'sssdsiiissi',             // one letter per ?, in order
        $data['t_name'],           // s
        $data['format'],           // s
        $data['sport'],            // s
        $data['entry_fee'],        // d
        $data['reg_deadline'],     // s
        $data['max_teams'],        // i
        $data['min_team_size'],    // i
        $data['max_team_size'],    // i
        $data['start_date'],       // s
        $data['end_date'],         // s
        $organiser_id              // i
    );
    $stmt->execute();

    return $conn->insert_id;   // the id MySQL gave the new tournament
}

/* ---------------------------------------------------------------------------
 * Display helpers
 * ------------------------------------------------------------------------- */


/**
 * Where a tournament stands today.
 * Returns ['key' => ..., 'label' => ..., 'badge' => css class, 'can_register' => bool].
 */
function tournament_status(array $t, ?string $today = null): array
{
    $today = $today ?? date('Y-m-d');

    if ($today > $t['end_date']) {
        return ['key' => 'finished',    'label' => 'Finished',            'badge' => 'badge-completed', 'can_register' => false];
    }
    if ($today >= $t['start_date']) {
        return ['key' => 'in_progress', 'label' => 'In progress',         'badge' => 'badge-held',      'can_register' => false];
    }
    if ($today > $t['reg_deadline']) {
        return ['key' => 'closed',      'label' => 'Registration closed', 'badge' => 'badge-expired',   'can_register' => false];
    }
    if ($t['places_left'] <= 0) {
        return ['key' => 'full',        'label' => 'Full',                'badge' => 'badge-full',      'can_register' => false];
    }
    return     ['key' => 'open',        'label' => 'Open',                'badge' => 'badge-open',      'can_register' => true];
}

/** "1 to 20 Dec 2026", "2 to 3 Jan 2027", or "28 Dec 2026 to 3 Jan 2027". */
function format_date_range(string $start, string $end): string
{
    $s = strtotime($start);
    $e = strtotime($end);
    if ($start === $end) {
        return date('j M Y', $s);
    }
    if (date('Y-m', $s) === date('Y-m', $e)) {
        return date('j', $s) . ' to ' . date('j M Y', $e);
    }
    if (date('Y', $s) === date('Y', $e)) {
        return date('j M', $s) . ' to ' . date('j M Y', $e);
    }
    return date('j M Y', $s) . ' to ' . date('j M Y', $e);
}

function format_date(string $date): string
{
    return date('j M Y', strtotime($date));
}

/** "Free" or "3,000 BDT". */
function format_fee($fee): string
{
    return ((float) $fee) == 0 ? 'Free' : number_format((float) $fee) . ' BDT';
}

/** "today", "tomorrow", "in 17 days", or null if the date has passed. */
function days_until(string $date, ?string $today = null): ?string
{
    $today = $today ?? date('Y-m-d');
    $days = (int) round((strtotime($date) - strtotime($today)) / 86400);
    if ($days < 0)  return null;
    if ($days === 0) return 'today';
    if ($days === 1) return 'tomorrow';
    return "in $days days";
}

/** Percentage of places already taken, for the places bar. */
function places_taken_pct(array $t): int
{
    if ($t['max_teams'] <= 0) return 0;
    $taken = $t['max_teams'] - $t['places_left'];
    return (int) round(100 * $taken / $t['max_teams']);
}

function is_organiser(): bool
{
    return !empty($_SESSION['user_id'])
        && in_array('organiser', $_SESSION['roles'] ?? [], true);
}
