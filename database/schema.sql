-- =====================================================================
-- TurfMate database schema (MySQL 8.0+)
-- Run this file first, then views.sql, then seed.sql.
-- Re-running it deletes and rebuilds the whole database.
-- =====================================================================

DROP DATABASE IF EXISTS turfmate;
CREATE DATABASE turfmate CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE turfmate;

-- ---------------------------------------------------------------------
-- 1. Users and roles (specialisation: overlapping, total -> option 8A)
-- ---------------------------------------------------------------------

CREATE TABLE user (
    user_id        INT AUTO_INCREMENT PRIMARY KEY,
    first_name     VARCHAR(50)  NOT NULL,
    last_name      VARCHAR(50)  NOT NULL,
    email          VARCHAR(100) NOT NULL UNIQUE,
    phone          VARCHAR(20),
    password_hash  VARCHAR(255) NOT NULL          -- needed for login / sign up
);

CREATE TABLE organiser (
    user_id   INT PRIMARY KEY,
    org_name  VARCHAR(100) NOT NULL,
    FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE
);

CREATE TABLE player (
    user_id      INT PRIMARY KEY,
    skill_level  VARCHAR(20) NOT NULL DEFAULT 'BEGINNER',
    CHECK (skill_level IN ('BEGINNER', 'INTERMEDIATE', 'ADVANCED')),
    FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE
);

CREATE TABLE turf_owner (
    user_id        INT PRIMARY KEY,
    business_name  VARCHAR(100) NOT NULL,
    FOREIGN KEY (user_id) REFERENCES user(user_id) ON DELETE CASCADE
);

-- multivalued attribute Player.positions
CREATE TABLE player_position (
    player_id  INT,
    position   VARCHAR(30),
    PRIMARY KEY (player_id, position),
    FOREIGN KEY (player_id) REFERENCES player(user_id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 2. Turfs and courts
-- ---------------------------------------------------------------------

CREATE TABLE turf (
    turf_id             INT AUTO_INCREMENT PRIMARY KEY,
    turf_name           VARCHAR(100) NOT NULL,
    road                VARCHAR(100),
    area                VARCHAR(50)  NOT NULL,
    city                VARCHAR(50)  NOT NULL,
    advance_pct         DECIMAL(5,2) NOT NULL DEFAULT 25.00,
    photo               VARCHAR(255),                  -- path or link to the turf's main photo
    has_parking         BOOLEAN NOT NULL DEFAULT FALSE,
    has_floodlights     BOOLEAN NOT NULL DEFAULT FALSE,
    has_changing_rooms  BOOLEAN NOT NULL DEFAULT FALSE,
    has_cafe            BOOLEAN NOT NULL DEFAULT FALSE,
    has_prayer_room     BOOLEAN NOT NULL DEFAULT FALSE,
    owner_id            INT NOT NULL,
    CHECK (advance_pct BETWEEN 0 AND 100),
    FOREIGN KEY (owner_id) REFERENCES turf_owner(user_id)
);

-- weak entity: identified by turf_id + court_no
CREATE TABLE court (
    turf_id   INT,
    court_no  INT,
    sport     VARCHAR(30) NOT NULL,
    capacity  INT NOT NULL,
    PRIMARY KEY (turf_id, court_no),
    CHECK (capacity > 0),
    FOREIGN KEY (turf_id) REFERENCES turf(turf_id) ON DELETE CASCADE
);

-- multivalued composite attribute Court.pricing
-- time_band is stored as band_start / band_end so prices can be looked up by time
CREATE TABLE court_pricing (
    turf_id     INT,
    court_no    INT,
    day_type    VARCHAR(10),
    band_start  TIME,
    band_end    TIME NOT NULL,
    rate        DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (turf_id, court_no, day_type, band_start),
    CHECK (day_type IN ('WEEKDAY', 'WEEKEND')),
    CHECK (band_end > band_start),
    CHECK (rate >= 0),
    FOREIGN KEY (turf_id, court_no) REFERENCES court(turf_id, court_no) ON DELETE CASCADE
);

-- multivalued composite attribute Court.maintenance
CREATE TABLE maintenance (
    turf_id      INT,
    court_no     INT,
    block_start  DATETIME,
    block_end    DATETIME NOT NULL,
    reason       VARCHAR(100),
    PRIMARY KEY (turf_id, court_no, block_start),
    CHECK (block_end > block_start),
    FOREIGN KEY (turf_id, court_no) REFERENCES court(turf_id, court_no) ON DELETE CASCADE
);

-- Rates_turf (Player M:N Turf)
CREATE TABLE turf_rating (
    player_id  INT,
    turf_id    INT,
    rating     TINYINT NOT NULL,
    comment    TEXT,
    PRIMARY KEY (player_id, turf_id),
    CHECK (rating BETWEEN 1 AND 5),
    FOREIGN KEY (player_id) REFERENCES player(user_id) ON DELETE CASCADE,
    FOREIGN KEY (turf_id)   REFERENCES turf(turf_id)   ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 3. Bookings and payments
-- ---------------------------------------------------------------------

CREATE TABLE booking (
    booking_id       INT AUTO_INCREMENT PRIMARY KEY,
    date             DATE NOT NULL,
    start_time       TIME NOT NULL,
    end_time         TIME NOT NULL,
    status           VARCHAR(15) NOT NULL DEFAULT 'HELD',
    hold_expires_at  DATETIME,
    total_price      DECIMAL(10,2) NOT NULL,
    turf_id          INT NOT NULL,
    court_no         INT NOT NULL,
    player_id        INT,              -- NULL for tournament fixture bookings
    CHECK (end_time > start_time),
    CHECK (status IN ('HELD', 'CONFIRMED', 'CANCELLED', 'COMPLETED', 'EXPIRED')),
    CHECK (total_price >= 0),
    FOREIGN KEY (turf_id, court_no) REFERENCES court(turf_id, court_no),
    FOREIGN KEY (player_id) REFERENCES player(user_id) ON DELETE SET NULL,
    INDEX idx_booking_court_date (turf_id, court_no, date)
);

CREATE TABLE payment (
    payment_id  INT AUTO_INCREMENT PRIMARY KEY,
    amount      DECIMAL(10,2) NOT NULL,
    type        VARCHAR(10) NOT NULL,
    method      VARCHAR(20) NOT NULL,
    paid_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    booking_id  INT NOT NULL,
    CHECK (amount > 0),
    CHECK (type IN ('ADVANCE', 'BALANCE', 'REFUND')),
    FOREIGN KEY (booking_id) REFERENCES booking(booking_id)
);

-- ---------------------------------------------------------------------
-- 4. Teams
-- ---------------------------------------------------------------------

CREATE TABLE team (
    team_id     INT AUTO_INCREMENT PRIMARY KEY,
    team_name   VARCHAR(100) NOT NULL UNIQUE,
    captain_id  INT NOT NULL,
    FOREIGN KEY (captain_id) REFERENCES player(user_id)
);

CREATE TABLE team_member (
    team_id    INT,
    player_id  INT,
    joined_on  DATE NOT NULL DEFAULT (CURRENT_DATE),
    PRIMARY KEY (team_id, player_id),
    FOREIGN KEY (team_id)   REFERENCES team(team_id)     ON DELETE CASCADE,
    FOREIGN KEY (player_id) REFERENCES player(user_id)   ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 5. Matchmaking and reviews
-- ---------------------------------------------------------------------

CREATE TABLE match_post (
    match_id         INT AUTO_INCREMENT PRIMARY KEY,
    total_players    INT NOT NULL,
    players_needed   INT NOT NULL,
    skill_required   VARCHAR(20),
    min_reliability  DECIMAL(5,2),
    status           VARCHAR(15) NOT NULL DEFAULT 'OPEN',
    team_id          INT,                       -- opens (optional)
    booking_id       INT NOT NULL UNIQUE,       -- Open_as is 1:1
    CHECK (total_players > 0),
    CHECK (players_needed > 0 AND players_needed < total_players),
    CHECK (min_reliability IS NULL OR min_reliability BETWEEN 0 AND 100),
    CHECK (status IN ('OPEN', 'FULL', 'CANCELLED')),
    FOREIGN KEY (team_id)    REFERENCES team(team_id)       ON DELETE SET NULL,
    FOREIGN KEY (booking_id) REFERENCES booking(booking_id) ON DELETE CASCADE
);

CREATE TABLE match_join (
    player_id     INT,
    match_id      INT,
    req_status    VARCHAR(15) NOT NULL DEFAULT 'PENDING',
    requested_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    attended      BOOLEAN,                       -- NULL until the host marks it
    PRIMARY KEY (player_id, match_id),
    CHECK (req_status IN ('PENDING', 'ACCEPTED', 'REJECTED', 'WAITLISTED', 'WITHDRAWN')),
    FOREIGN KEY (player_id) REFERENCES player(user_id)     ON DELETE CASCADE,
    FOREIGN KEY (match_id)  REFERENCES match_post(match_id) ON DELETE CASCADE
);

-- Reviews (Player rates Player in a match: roles rater / ratee)
-- one review per rater, per ratee, per match
CREATE TABLE player_review (
    rater_id     INT,
    ratee_id     INT,
    match_id     INT,
    punctuality  TINYINT NOT NULL,
    teamwork     TINYINT NOT NULL,
    behaviour    TINYINT NOT NULL,
    PRIMARY KEY (rater_id, ratee_id, match_id),
    CHECK (rater_id <> ratee_id),
    CHECK (punctuality BETWEEN 1 AND 5),
    CHECK (teamwork    BETWEEN 1 AND 5),
    CHECK (behaviour   BETWEEN 1 AND 5),
    FOREIGN KEY (rater_id) REFERENCES player(user_id),
    FOREIGN KEY (ratee_id) REFERENCES player(user_id),
    FOREIGN KEY (match_id) REFERENCES match_post(match_id) ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 6. Tournaments
-- ---------------------------------------------------------------------

CREATE TABLE tournament (
    tournament_id  INT AUTO_INCREMENT PRIMARY KEY,
    t_name         VARCHAR(100) NOT NULL,
    format         VARCHAR(10)  NOT NULL,
    sport          VARCHAR(30)  NOT NULL,
    entry_fee      DECIMAL(10,2) NOT NULL DEFAULT 0,
    reg_deadline   DATE NOT NULL,
    max_teams      INT  NOT NULL,
    min_team_size  INT  NOT NULL,
    max_team_size  INT  NOT NULL,
    start_date     DATE NOT NULL,
    end_date       DATE NOT NULL,
    organiser_id   INT  NOT NULL,
    CHECK (format IN ('LEAGUE', 'KNOCKOUT')),
    CHECK (entry_fee >= 0),
    CHECK (max_teams >= 2),
    CHECK (min_team_size >= 1),
    CHECK (max_team_size >= min_team_size),
    CHECK (end_date >= start_date),
    CHECK (reg_deadline <= start_date),
    FOREIGN KEY (organiser_id) REFERENCES organiser(user_id)
);

-- Registers (Team M:N Tournament)
CREATE TABLE registration (
    team_id        INT,
    tournament_id  INT,
    reg_status     VARCHAR(15) NOT NULL DEFAULT 'PENDING',
    reg_date       DATE NOT NULL DEFAULT (CURRENT_DATE),
    fee_paid       BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (team_id, tournament_id),
    CHECK (reg_status IN ('PENDING', 'APPROVED', 'REJECTED')),
    FOREIGN KEY (team_id)       REFERENCES team(team_id)             ON DELETE CASCADE,
    FOREIGN KEY (tournament_id) REFERENCES tournament(tournament_id) ON DELETE CASCADE
);

-- weak entity: identified by tournament_id + match_no
CREATE TABLE fixture (
    tournament_id  INT,
    match_no       INT,
    round          VARCHAR(30) NOT NULL,
    team_a_goals   INT,                         -- NULL until the match is played
    team_b_goals   INT,
    team_a_id      INT NOT NULL,
    team_b_id      INT NOT NULL,
    booking_id     INT NOT NULL UNIQUE,         -- Scheduled_as is 1:1
    PRIMARY KEY (tournament_id, match_no),
    CHECK (team_a_id <> team_b_id),
    CHECK (team_a_goals IS NULL OR team_a_goals >= 0),
    CHECK (team_b_goals IS NULL OR team_b_goals >= 0),
    FOREIGN KEY (tournament_id) REFERENCES tournament(tournament_id) ON DELETE CASCADE,
    FOREIGN KEY (team_a_id)     REFERENCES team(team_id),
    FOREIGN KEY (team_b_id)     REFERENCES team(team_id),
    FOREIGN KEY (booking_id)    REFERENCES booking(booking_id)
);

-- ---------------------------------------------------------------------
-- 7. Triggers: no overlapping bookings on a court
-- An active booking is CONFIRMED, COMPLETED, or HELD with an unexpired hold.
-- Maintenance blocks count as taken time.
-- (The app should still book inside a transaction with SELECT ... FOR UPDATE
--  so two people clicking at the same moment cannot both get through.)
-- ---------------------------------------------------------------------

DELIMITER $$

CREATE TRIGGER booking_no_overlap_insert
BEFORE INSERT ON booking
FOR EACH ROW
BEGIN
    IF NEW.status IN ('HELD', 'CONFIRMED', 'COMPLETED') THEN
        IF EXISTS (
            SELECT 1 FROM booking b
            WHERE b.turf_id = NEW.turf_id
              AND b.court_no = NEW.court_no
              AND b.date = NEW.date
              AND b.start_time < NEW.end_time
              AND b.end_time > NEW.start_time
              AND (b.status IN ('CONFIRMED', 'COMPLETED')
                   OR (b.status = 'HELD' AND b.hold_expires_at > NOW()))
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This court is already booked for part of that time.';
        END IF;

        IF EXISTS (
            SELECT 1 FROM maintenance m
            WHERE m.turf_id = NEW.turf_id
              AND m.court_no = NEW.court_no
              AND m.block_start < TIMESTAMP(NEW.date, NEW.end_time)
              AND m.block_end   > TIMESTAMP(NEW.date, NEW.start_time)
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This court is closed for maintenance at that time.';
        END IF;
    END IF;
END$$

CREATE TRIGGER booking_no_overlap_update
BEFORE UPDATE ON booking
FOR EACH ROW
BEGIN
    IF NEW.status IN ('HELD', 'CONFIRMED', 'COMPLETED')
       AND (NEW.date <> OLD.date OR NEW.start_time <> OLD.start_time OR NEW.end_time <> OLD.end_time
            OR NEW.turf_id <> OLD.turf_id OR NEW.court_no <> OLD.court_no
            OR OLD.status NOT IN ('HELD', 'CONFIRMED', 'COMPLETED')) THEN
        IF EXISTS (
            SELECT 1 FROM booking b
            WHERE b.booking_id <> NEW.booking_id
              AND b.turf_id = NEW.turf_id
              AND b.court_no = NEW.court_no
              AND b.date = NEW.date
              AND b.start_time < NEW.end_time
              AND b.end_time > NEW.start_time
              AND (b.status IN ('CONFIRMED', 'COMPLETED')
                   OR (b.status = 'HELD' AND b.hold_expires_at > NOW()))
        ) THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This court is already booked for part of that time.';
        END IF;
    END IF;
END$$

-- A maintenance block cannot be placed over confirmed bookings (feature 5)
CREATE TRIGGER maintenance_no_clash
BEFORE INSERT ON maintenance
FOR EACH ROW
BEGIN
    IF EXISTS (
        SELECT 1 FROM booking b
        WHERE b.turf_id = NEW.turf_id
          AND b.court_no = NEW.court_no
          AND b.status = 'CONFIRMED'
          AND TIMESTAMP(b.date, b.start_time) < NEW.block_end
          AND TIMESTAMP(b.date, b.end_time)   > NEW.block_start
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Confirmed bookings exist during this maintenance period.';
    END IF;
END$$

-- Accepting the player who takes the last place closes the match (feature 8).
-- The waitlist is promoted by the app: a trigger on match_join may not update match_join itself.
CREATE TRIGGER match_auto_close
AFTER UPDATE ON match_join
FOR EACH ROW
BEGIN
    IF NEW.req_status = 'ACCEPTED' AND OLD.req_status <> 'ACCEPTED' THEN
        UPDATE match_post
        SET status = 'FULL'
        WHERE match_id = NEW.match_id
          AND status = 'OPEN'
          AND players_needed <= (SELECT COUNT(*)
                                 FROM match_join mj
                                 WHERE mj.match_id = NEW.match_id
                                   AND mj.req_status = 'ACCEPTED');
    END IF;
END$$

DELIMITER ;
