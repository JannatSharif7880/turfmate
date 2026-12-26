-- =====================================================================
-- Module C test data (matches). Run after seed.sql, as often as you like:
-- it resets ONLY its own rows (bookings 101-104, 201-205 and 301-306, and their matches).
-- Dates are relative to today, so the matches are always upcoming.
-- The times avoid the bookings and maintenance in seed.sql, so the two never overlap.
-- =====================================================================
USE turfmate;

START TRANSACTION;

DELETE FROM payment WHERE booking_id BETWEEN 101 AND 104;
DELETE FROM booking WHERE booking_id BETWEEN 101 AND 104;   -- also removes their matches (CASCADE)

INSERT INTO booking (booking_id, date, start_time, end_time, status, total_price, turf_id, court_no, player_id) VALUES
(101, CURDATE() + INTERVAL 3 DAY, '19:00', '20:00', 'CONFIRMED', 2200, 1, 1, 1),  -- Rahim: no match yet
(102, CURDATE() + INTERVAL 4 DAY, '18:00', '19:00', 'CONFIRMED', 1800, 2, 1, 2),  -- Karim
(103, CURDATE() + INTERVAL 5 DAY, '18:00', '19:00', 'CONFIRMED', 1800, 3, 1, 4),  -- Tanvir
(104, CURDATE() - INTERVAL 1 DAY, '19:00', '20:00', 'COMPLETED', 2200, 1, 1, 5);  -- Sadia: already played

INSERT INTO match_post (match_id, total_players, players_needed, skill_required, min_reliability, status, booking_id) VALUES
(101, 10, 2, NULL,           NULL,  'OPEN', 102),   -- 1 spot left, 2 requests waiting
(102, 10, 2, 'INTERMEDIATE', 60.00, 'FULL', 103),   -- full, with a waitlist
(103, 10, 2, NULL,           NULL,  'FULL', 104);   -- played, attendance not marked

INSERT INTO match_join (player_id, match_id, req_status, requested_at) VALUES
(7,  101, 'ACCEPTED',   NOW() - INTERVAL 5 HOUR),
(6,  101, 'PENDING',    NOW() - INTERVAL 4 HOUR),
(8,  101, 'PENDING',    NOW() - INTERVAL 3 HOUR),
(5,  102, 'ACCEPTED',   NOW() - INTERVAL 5 HOUR),
(10, 102, 'ACCEPTED',   NOW() - INTERVAL 4 HOUR),
(9,  102, 'WAITLISTED', NOW() - INTERVAL 3 HOUR),   -- first in line
(11, 102, 'WAITLISTED', NOW() - INTERVAL 2 HOUR),
(1,  103, 'ACCEPTED',   NOW() - INTERVAL 3 DAY),
(8,  103, 'ACCEPTED',   NOW() - INTERVAL 3 DAY);

-- More upcoming matches, so searching and suggestions have something to show
DELETE FROM payment WHERE booking_id BETWEEN 201 AND 205;
DELETE FROM booking WHERE booking_id BETWEEN 201 AND 205;

INSERT INTO booking (booking_id, date, start_time, end_time, status, total_price, turf_id, court_no, player_id) VALUES
(201, CURDATE() + INTERVAL 2 DAY, '15:00', '16:30', 'CONFIRMED', 1800, 1, 2, 10),  -- Sabbir, cricket
(202, CURDATE() + INTERVAL 3 DAY, '18:00', '19:30', 'CONFIRMED', 2700, 2, 1, 7),   -- Arif
(203, CURDATE() + INTERVAL 6 DAY, '18:00', '19:00', 'CONFIRMED', 2200, 1, 1, 3),   -- Nadia
(204, CURDATE() + INTERVAL 7 DAY, '19:00', '20:30', 'CONFIRMED', 2250, 3, 2, 8),   -- Imran
(205, CURDATE() + INTERVAL 8 DAY, '14:00', '16:00', 'CONFIRMED', 3000, 1, 2, 11);  -- Mahmud, cricket

INSERT INTO match_post (match_id, total_players, players_needed, skill_required, min_reliability, status, booking_id) VALUES
(201, 12, 4, 'BEGINNER',     NULL,  'OPEN', 201),
(202, 14, 5, 'ADVANCED',     50.00, 'OPEN', 202),
(203, 10, 3, NULL,           NULL,  'OPEN', 203),
(204, 10, 4, 'INTERMEDIATE', NULL,  'OPEN', 204),
(205, 12, 6, NULL,           NULL,  'OPEN', 205);

INSERT INTO match_join (player_id, match_id, req_status) VALUES
(4, 202, 'ACCEPTED'), (5, 203, 'ACCEPTED'), (2, 205, 'ACCEPTED'), (9, 205, 'ACCEPTED');

-- Bookings with no match yet, one per player, for testing Open match
DELETE FROM payment WHERE booking_id BETWEEN 301 AND 306;
DELETE FROM booking WHERE booking_id BETWEEN 301 AND 306;   -- also removes matches opened from them

INSERT INTO booking (booking_id, date, start_time, end_time, status, total_price, turf_id, court_no, player_id) VALUES
(301, CURDATE() + INTERVAL 4 DAY,  '18:00', '19:00', 'CONFIRMED', 1800, 1, 1, 2),   -- Karim
(302, CURDATE() + INTERVAL 5 DAY,  '16:00', '17:30', 'CONFIRMED', 1800, 1, 2, 3),   -- Nadia, cricket
(303, CURDATE() + INTERVAL 6 DAY,  '18:00', '20:00', 'CONFIRMED', 3600, 2, 1, 4),   -- Tanvir
(304, CURDATE() + INTERVAL 7 DAY,  '19:00', '20:00', 'CONFIRMED', 1800, 3, 1, 5),   -- Sadia
(305, CURDATE() + INTERVAL 9 DAY,  '17:00', '18:30', 'CONFIRMED', 2700, 3, 2, 6),   -- Fahim
(306, CURDATE() + INTERVAL 11 DAY, '14:00', '16:00', 'CONFIRMED', 2400, 1, 2, 9);   -- Rafiq, cricket

COMMIT;
