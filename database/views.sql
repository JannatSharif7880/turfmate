-- =====================================================================
-- TurfMate derived attributes (MySQL 8.0+)
-- These values are never stored. Each view calculates them from the tables.
-- Run after schema.sql.
-- =====================================================================

USE turfmate;

-- Turf.avg_rating: average of all ratings players gave the turf
CREATE OR REPLACE VIEW v_turf_avg_rating AS
SELECT t.turf_id,
       t.turf_name,
       ROUND(AVG(r.rating), 2) AS avg_rating,
       COUNT(r.rating)         AS rating_count
FROM turf t
LEFT JOIN turf_rating r ON r.turf_id = t.turf_id
GROUP BY t.turf_id, t.turf_name;

-- Booking.duration in minutes
CREATE OR REPLACE VIEW v_booking_duration AS
SELECT booking_id,
       TIMESTAMPDIFF(MINUTE, TIMESTAMP(date, start_time), TIMESTAMP(date, end_time)) AS duration_minutes
FROM booking;

-- MatchPost.cost_per_player = booking total_price / total_players
CREATE OR REPLACE VIEW v_match_cost AS
SELECT mp.match_id,
       b.total_price,
       mp.total_players,
       ROUND(b.total_price / mp.total_players, 2) AS cost_per_player
FROM match_post mp
JOIN booking b ON b.booking_id = mp.booking_id;

-- Matches players can still join or be waitlisted for (feature 7):
-- on a confirmed booking that has not started yet. spots_left = players_needed - accepted players
CREATE OR REPLACE VIEW v_available_matches AS
SELECT mp.match_id,
       mp.status,
       c.sport,
       t.turf_name,
       t.area,
       b.date,
       b.start_time,
       b.end_time,
       mp.skill_required,
       mp.min_reliability,
       mc.cost_per_player,
       mp.players_needed,
       mp.players_needed - (SELECT COUNT(*)
                            FROM match_join mj
                            WHERE mj.match_id = mp.match_id AND mj.req_status = 'ACCEPTED') AS spots_left
FROM match_post mp
JOIN booking b       ON b.booking_id = mp.booking_id
JOIN court c         ON c.turf_id = b.turf_id AND c.court_no = b.court_no
JOIN turf t          ON t.turf_id = b.turf_id
JOIN v_match_cost mc ON mc.match_id = mp.match_id
WHERE mp.status IN ('OPEN', 'FULL')
  AND b.status = 'CONFIRMED'
  AND TIMESTAMP(b.date, b.start_time) > NOW();

-- Tournament.places_left = max_teams - approved registrations
CREATE OR REPLACE VIEW v_tournament_places AS
SELECT t.tournament_id,
       t.t_name,
       t.max_teams,
       t.max_teams - COUNT(r.team_id) AS places_left
FROM tournament t
LEFT JOIN registration r
       ON r.tournament_id = t.tournament_id AND r.reg_status = 'APPROVED'
GROUP BY t.tournament_id, t.t_name, t.max_teams;

-- Player.reliability (0-100)
-- 60% attendance rate (from Joins.attended) + 40% average review score (from Reviews).
-- A player with no history yet starts at 100.
CREATE OR REPLACE VIEW v_player_reliability AS
SELECT p.user_id AS player_id,
       ROUND(
           0.6 * COALESCE(att.attendance_pct, 100) +
           0.4 * COALESCE(rev.review_pct, 100)
       , 2) AS reliability
FROM player p
LEFT JOIN (
    SELECT player_id,
           100 * AVG(CASE WHEN attended THEN 1 ELSE 0 END) AS attendance_pct
    FROM match_join
    WHERE req_status = 'ACCEPTED' AND attended IS NOT NULL
    GROUP BY player_id
) att ON att.player_id = p.user_id
LEFT JOIN (
    SELECT ratee_id,
           100 * AVG((punctuality + teamwork + behaviour) / 3) / 5 AS review_pct
    FROM player_review
    GROUP BY ratee_id
) rev ON rev.ratee_id = p.user_id;

-- Registers: points, goal_diff and rank for each approved team in each tournament.
-- 3 points for a win, 1 for a draw. Only fixtures with a score count.
CREATE OR REPLACE VIEW v_standings AS
WITH results AS (
    SELECT tournament_id, team_a_id AS team_id,
           team_a_goals AS scored, team_b_goals AS conceded
    FROM fixture WHERE team_a_goals IS NOT NULL AND team_b_goals IS NOT NULL
    UNION ALL
    SELECT tournament_id, team_b_id,
           team_b_goals, team_a_goals
    FROM fixture WHERE team_a_goals IS NOT NULL AND team_b_goals IS NOT NULL
),
totals AS (
    SELECT r.tournament_id,
           r.team_id,
           COUNT(res.team_id)                                          AS played,
           COALESCE(SUM(res.scored > res.conceded), 0)                 AS won,
           COALESCE(SUM(res.scored = res.conceded), 0)                 AS drawn,
           COALESCE(SUM(res.scored < res.conceded), 0)                 AS lost,
           COALESCE(SUM(res.scored), 0) - COALESCE(SUM(res.conceded), 0) AS goal_diff
    FROM registration r
    LEFT JOIN results res
           ON res.tournament_id = r.tournament_id AND res.team_id = r.team_id
    WHERE r.reg_status = 'APPROVED'
    GROUP BY r.tournament_id, r.team_id
)
SELECT tt.tournament_id,
       tt.team_id,
       tm.team_name,
       tt.played, tt.won, tt.drawn, tt.lost,
       tt.goal_diff,
       3 * tt.won + tt.drawn AS points,
       RANK() OVER (PARTITION BY tt.tournament_id
                    ORDER BY 3 * tt.won + tt.drawn DESC, tt.goal_diff DESC) AS team_rank
FROM totals tt
JOIN team tm ON tm.team_id = tt.team_id;
