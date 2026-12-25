<?php
/*
 * Team and registration functions for feature 11 (Person D).
 *
 * Pages that use this file: my_teams.php, register_team.php and
 * tournament_registrations.php. As in tournament_functions.php, all SQL for
 * the feature lives here and every changing value is sent as a ? placeholder.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/tournament_functions.php';

/* ===========================================================================
 * Teams (my_teams.php)
 * ========================================================================= */

/**
 * The teams a player belongs to (as captain or member), with the captain's
 * name and the number of players.
 */
function get_player_teams(int $player_id): array
{
    global $conn;

    $sql = "SELECT tm.team_id, tm.team_name, tm.captain_id,
                   CONCAT(u.first_name, ' ', u.last_name) AS captain,
                   (SELECT COUNT(*)
                    FROM team_member m
                    WHERE m.team_id = tm.team_id) AS squad_size
            FROM team tm
            JOIN team_member me ON me.team_id = tm.team_id
            JOIN user u         ON u.user_id  = tm.captain_id
            WHERE me.player_id = ?
            ORDER BY tm.team_name";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $player_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** One team by id, or null. */
function get_team(int $team_id): ?array
{
    global $conn;

    $stmt = $conn->prepare("SELECT team_id, team_name, captain_id FROM team WHERE team_id = ?");
    $stmt->bind_param('i', $team_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/** The players in a team, in the order they joined. */
function get_team_members(int $team_id): array
{
    global $conn;

    $sql = "SELECT u.user_id, u.first_name, u.last_name, u.email,
                   p.skill_level, m.joined_on
            FROM team_member m
            JOIN user u   ON u.user_id = m.player_id
            JOIN player p ON p.user_id = m.player_id
            WHERE m.team_id = ?
            ORDER BY m.joined_on, u.first_name";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $team_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** Every tournament a team has asked to join, with the status of each request. */
function get_team_registrations(int $team_id): array
{
    global $conn;

    $sql = "SELECT t.tournament_id, t.t_name, t.sport, t.start_date,
                   r.reg_status, r.reg_date, r.fee_paid
            FROM registration r
            JOIN tournament t ON t.tournament_id = r.tournament_id
            WHERE r.team_id = ?
            ORDER BY t.start_date";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $team_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** True if a team with this name already exists (team_name is UNIQUE). */
function team_name_taken(string $name): bool
{
    global $conn;

    $stmt = $conn->prepare("SELECT 1 FROM team WHERE team_name = ?");
    $stmt->bind_param('s', $name);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

/**
 * Create a team with this player as captain, and add the captain as its first
 * member. Both INSERTs run in one transaction: either both happen or neither.
 */
function create_team(string $name, int $captain_id): int
{
    global $conn;

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("INSERT INTO team (team_name, captain_id) VALUES (?, ?)");
        $stmt->bind_param('si', $name, $captain_id);
        $stmt->execute();
        $team_id = $conn->insert_id;

        $stmt = $conn->prepare("INSERT INTO team_member (team_id, player_id, joined_on) VALUES (?, ?, CURDATE())");
        $stmt->bind_param('ii', $team_id, $captain_id);
        $stmt->execute();

        $conn->commit();
        return $team_id;
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        throw $ex;
    }
}

/** The player account with this email, or null if there is none. */
function find_player_by_email(string $email): ?array
{
    global $conn;

    $sql = "SELECT u.user_id, u.first_name, u.last_name
            FROM user u
            JOIN player p ON p.user_id = u.user_id
            WHERE u.email = ?";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $email);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function is_team_member(int $team_id, int $player_id): bool
{
    global $conn;

    $stmt = $conn->prepare("SELECT 1 FROM team_member WHERE team_id = ? AND player_id = ?");
    $stmt->bind_param('ii', $team_id, $player_id);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

function add_team_member(int $team_id, int $player_id): void
{
    global $conn;

    $stmt = $conn->prepare("INSERT INTO team_member (team_id, player_id, joined_on) VALUES (?, ?, CURDATE())");
    $stmt->bind_param('ii', $team_id, $player_id);
    $stmt->execute();
}

function remove_team_member(int $team_id, int $player_id): void
{
    global $conn;

    $stmt = $conn->prepare("DELETE FROM team_member WHERE team_id = ? AND player_id = ?");
    $stmt->bind_param('ii', $team_id, $player_id);
    $stmt->execute();
}

/** True once the organiser has scheduled fixtures; after that the list of teams is final. */
function tournament_has_fixtures(int $tournament_id): bool
{
    global $conn;

    $stmt = $conn->prepare("SELECT 1 FROM fixture WHERE tournament_id = ? LIMIT 1");
    $stmt->bind_param('i', $tournament_id);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

/* ===========================================================================
 * Registering a team (register_team.php)
 * ========================================================================= */

/** The teams a player captains, with the number of players in each. */
function get_captain_teams(int $captain_id): array
{
    global $conn;

    $sql = "SELECT tm.team_id, tm.team_name,
                   (SELECT COUNT(*)
                    FROM team_member m
                    WHERE m.team_id = tm.team_id) AS squad_size
            FROM team tm
            WHERE tm.captain_id = ?
            ORDER BY tm.team_name";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $captain_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/** This team's request for this tournament (PENDING / APPROVED / REJECTED), or null if none. */
function get_registration_status(int $team_id, int $tournament_id): ?string
{
    global $conn;

    $stmt = $conn->prepare("SELECT reg_status FROM registration WHERE team_id = ? AND tournament_id = ?");
    $stmt->bind_param('ii', $team_id, $tournament_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? $row['reg_status'] : null;
}

/**
 * A player in this team who already plays for ANOTHER team that is waiting or
 * approved in the same tournament (nobody can play for two teams in one
 * tournament). Returns the first clash found, or null.
 */
function find_player_clash(int $team_id, int $tournament_id): ?array
{
    global $conn;

    $sql = "SELECT u.first_name, u.last_name, other_team.team_name
            FROM team_member me
            JOIN team_member other ON other.player_id = me.player_id
                                  AND other.team_id  <> me.team_id
            JOIN registration r    ON r.team_id = other.team_id
                                  AND r.tournament_id = ?
                                  AND r.reg_status IN ('PENDING', 'APPROVED')
            JOIN team other_team   ON other_team.team_id = other.team_id
            JOIN user u            ON u.user_id = me.player_id
            WHERE me.team_id = ?
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $tournament_id, $team_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/**
 * Why this team cannot register for this tournament, or null if it can.
 * $t is a row from get_tournament(); $team needs team_id and squad_size.
 */
function registration_problem(array $t, array $team): ?string
{
    $status = tournament_status($t);
    if ($status['key'] === 'full') {
        return 'All places are taken.';
    }
    if (!$status['can_register']) {
        return 'Registration for this tournament is closed.';
    }
    if (tournament_has_fixtures((int) $t['tournament_id'])) {
        return 'The fixtures are already made, so registration is closed.';
    }

    $existing = get_registration_status((int) $team['team_id'], (int) $t['tournament_id']);
    if ($existing === 'PENDING')  return 'Already registered. Waiting for the organiser.';
    if ($existing === 'APPROVED') return 'Already in this tournament.';
    if ($existing === 'REJECTED') return 'The organiser rejected this team for this tournament.';

    $size = (int) $team['squad_size'];
    if ($size < $t['min_team_size']) {
        return 'Has ' . $size . ($size === 1 ? ' player' : ' players') . ". This tournament needs at least {$t['min_team_size']}.";
    }
    if ($size > $t['max_team_size']) {
        return "Has $size players. This tournament allows at most {$t['max_team_size']}.";
    }

    $clash = find_player_clash((int) $team['team_id'], (int) $t['tournament_id']);
    if ($clash) {
        return "{$clash['first_name']} {$clash['last_name']} already plays for {$clash['team_name']} in this tournament.";
    }
    return null;
}

/** Send the team's request. The entry fee is paid when registering, so fee_paid is TRUE. */
function register_team(int $team_id, int $tournament_id): void
{
    global $conn;

    $sql = "INSERT INTO registration (team_id, tournament_id, reg_status, reg_date, fee_paid)
            VALUES (?, ?, 'PENDING', CURDATE(), TRUE)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $team_id, $tournament_id);
    $stmt->execute();
}

/* ===========================================================================
 * Approving and rejecting (tournament_registrations.php)
 * ========================================================================= */

/** Every request for a tournament: waiting first, then approved, then rejected. */
function get_tournament_registrations(int $tournament_id): array
{
    global $conn;

    $sql = "SELECT tm.team_id, tm.team_name,
                   CONCAT(u.first_name, ' ', u.last_name) AS captain,
                   u.phone AS captain_phone,
                   r.reg_status, r.reg_date, r.fee_paid,
                   (SELECT COUNT(*)
                    FROM team_member m
                    WHERE m.team_id = tm.team_id) AS squad_size
            FROM registration r
            JOIN team tm ON tm.team_id   = r.team_id
            JOIN user u  ON u.user_id    = tm.captain_id
            WHERE r.tournament_id = ?
            ORDER BY FIELD(r.reg_status, 'PENDING', 'APPROVED', 'REJECTED'), r.reg_date";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $tournament_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

/**
 * Approve or reject a waiting request. Only changes a row that is still
 * PENDING, so clicking twice cannot change a decision.
 * Returns true if a row was changed.
 */
function decide_registration(int $team_id, int $tournament_id, string $new_status): bool
{
    global $conn;

    $sql = "UPDATE registration
            SET reg_status = ?
            WHERE team_id = ? AND tournament_id = ? AND reg_status = 'PENDING'";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('sii', $new_status, $team_id, $tournament_id);
    $stmt->execute();
    return $stmt->affected_rows === 1;
}
