-- =====================================================================
-- TurfMate sample data (MySQL 8.0+)
-- Run after schema.sql and views.sql. Gives every feature something to show.
-- Every sample user's password is: turfmate123 (stored as a bcrypt hash).
-- Dates are set for a demo between 26 Dec 2026 and early Jan 2027: New Year Knockout is open for
-- registration, the Winter Futsal Cup is in progress, and the cricket league is ready for fixtures.
-- =====================================================================

USE turfmate;

-- ---------- users and roles ----------
INSERT INTO user (user_id, first_name, last_name, email, phone, password_hash) VALUES
(1,  'Rahim',   'Ahmed',     'rahim@example.com',   '01711000001', '$2y$12$kwH/wgyCJOkK0V6bas9Q8utdCaARrK5u29JJwADT8KP3LXw8v7V8K'),
(2,  'Karim',   'Hossain',   'karim@example.com',   '01711000002', '$2y$12$dwRBAZPkXNCtSRW2ybR4luUGE2L0/8OY00PRZlaJgq2IVO0ae0CD.'),
(3,  'Nadia',   'Islam',     'nadia@example.com',   '01711000003', '$2y$12$lSUSRQEGXEUuRvuB0VXyWOJ3XVcw9y50Mk/wNrLsTEUWr4SwuN6EW'),
(4,  'Tanvir',  'Rahman',    'tanvir@example.com',  '01711000004', '$2y$12$ND70B/TBR5Ks9fRIsYwTRueXSRmqvUWz0Q4tyt0aBId2BCNgwH.96'),
(5,  'Sadia',   'Akter',     'sadia@example.com',   '01711000005', '$2y$12$LY.oIcMp8LevGbFZ4Ie/muUgMqIfuGpdXUqSP8y0YaPrXrlS4RG2O'),
(6,  'Fahim',   'Chowdhury', 'fahim@example.com',   '01711000006', '$2y$12$vJSQfKu7/UdIkR2rYwffsejkm4.s0ytCY8uvbFnkfEgzDOFJl485q'),
(7,  'Arif',    'Hasan',     'arif@example.com',    '01711000007', '$2y$12$FXyQF9Q4.7KD8F57haTl/efk4UX90u9yniKuezLagyiy/GGuXcR1e'),
(8,  'Imran',   'Kabir',     'imran@example.com',   '01711000008', '$2y$12$C8oE.TeuJ.KRYAF7Q.4lme0mB31aNy4JVc6wnMdLQz8yYkR4Kp9Eq'),
(9,  'Rafiq',   'Uddin',     'rafiq@example.com',   '01711000009', '$2y$12$rW1qL/iihNVYQNMylk3cYezANXDXvFsn3QL6P21aTop68RO1yt1g6'),
(10, 'Sabbir',  'Khan',      'sabbir@example.com',  '01711000010', '$2y$12$rXihTYWyOC4Slx3nW1j6TulQjPyfEfxtPm/0mLVW2LDvLyGuhNYNC'),
(11, 'Mahmud',  'Alam',      'mahmud@example.com',  '01711000011', '$2y$12$e4KanXB6bpiQHutBN/88gOx.Y3cr/tlBBlQntp7y3/Ou8dXAnBcOq'),
(12, 'Farhana', 'Begum',     'farhana@example.com', '01711000012', '$2y$12$kbRSxI2dIX4E4D5Wa1hyReFb6KFvRViDvBguU7aJHT9axZ0NZneBK'),
(13, 'Jamal',   'Sikder',    'jamal@example.com',   '01711000013', '$2y$12$UW16F/xVfTCt.dXV2qtaFOHS9gnCdtUS3YQHu8RMlkiHPH14kjRCG'),
(14, 'Nusrat',  'Jahan',     'nusrat@example.com',  '01711000014', '$2y$12$Vwd4TuWnGSjSKt.UcmHG/uvmf6yhUdZBdUDO1QEK4SEQsx9UySJM2'),
(15, 'Tasnim', 'Haque', 'tasnim@example.com', '01711000015', '$2y$12$NPszYRAJp9E/DfUxCS0aDeTxCaQiOpgZVm54W/aGkcw0KvYohNSHi'),
(16, 'Rakib', 'Hasan', 'rakib@example.com', '01711000016', '$2y$12$vogRqiGYy0hZk6Ue0Lc4v.pUFUyIgfaBvNaaid2wvYt3wLbkDA7Zi'),
(17, 'Mehedi', 'Islam', 'mehedi@example.com', '01711000017', '$2y$12$lRDfflDaFsiVRiAqv0HmEu2HYc.62jwSXshNaZSjoegnHrlHSqxZW'),
(18, 'Shafin', 'Ahmed', 'shafin@example.com', '01711000018', '$2y$12$3X2NoP3H3HsmzJAiKmp8UeClqG9aC5.9tJ3iyjUDUNOmM9DgOvqXK'),
(19, 'Ayon', 'Saha', 'ayon@example.com', '01711000019', '$2y$12$P7Tqkv2J1KAaZO11Cg0VoeCO.OxJ4bXoEQIZClJSnNl3lVDJOa7aO'),
(20, 'Zahid', 'Hossain', 'zahid@example.com', '01711000020', '$2y$12$q3lFhgXyK/muM1k6Dfftr.BXpLh6Wqk2he6tKiXDkG76dsEqQJWZG'),
(21, 'Nafis', 'Rahman', 'nafis@example.com', '01711000021', '$2y$12$s1uF6OGOxX0v9E0SwM9GdO45KVdvE0G/lj9uNd20rj/CXDMBZxUzG'),
(22, 'Rifat', 'Karim', 'rifat@example.com', '01711000022', '$2y$12$.K4V39s2gOCYW83bAITSluystvuokKcTWgNobletWq2lcnHymUO8q'),
(23, 'Sakib', 'Mollah', 'sakib@example.com', '01711000023', '$2y$12$a8Hf3xTrIgZd6SibuaJmt.rLxgSldZs7uaHHwYVaanDef8FSKuEH6'),
(24, 'Tahsin', 'Ali', 'tahsin@example.com', '01711000024', '$2y$12$tWme4e3E6.lXYu6TEglYHu4kPkae0UeBiGr9n/siU1sl2eFvN/lou');

-- players 15-24 were added so teams have realistic squad sizes (5-a-side football, 11-a-side cricket)
-- overlapping roles: Mahmud (11) is an owner and a player; Nusrat (14) is an organiser and a player
INSERT INTO player (user_id, skill_level) VALUES
(1, 'ADVANCED'), (2, 'INTERMEDIATE'), (3, 'INTERMEDIATE'), (4, 'ADVANCED'),
(5, 'INTERMEDIATE'), (6, 'BEGINNER'), (7, 'ADVANCED'), (8, 'INTERMEDIATE'),
(9, 'BEGINNER'), (10, 'INTERMEDIATE'), (11, 'INTERMEDIATE'), (14, 'BEGINNER'),
(15, 'INTERMEDIATE'), (16, 'BEGINNER'), (17, 'ADVANCED'), (18, 'INTERMEDIATE'), (19, 'BEGINNER'),
(20, 'ADVANCED'), (21, 'INTERMEDIATE'), (22, 'BEGINNER'), (23, 'INTERMEDIATE'), (24, 'BEGINNER');

INSERT INTO turf_owner (user_id, business_name) VALUES
(11, 'Alam Sports Ltd.'),
(12, 'Begum Turf Services');

INSERT INTO organiser (user_id, org_name) VALUES
(13, 'Dhaka Futsal League'),
(14, 'Weekend Ballers Club');

INSERT INTO player_position (player_id, position) VALUES
(1, 'Striker'), (1, 'Midfielder'), (2, 'Defender'), (3, 'Goalkeeper'), (4, 'Midfielder'),
(5, 'Winger'), (6, 'Defender'), (7, 'Striker'), (8, 'Goalkeeper'), (9, 'Defender'),
(10, 'Midfielder'), (11, 'Striker'), (14, 'Winger');

-- ---------- turfs and courts ----------
INSERT INTO turf (turf_id, turf_name, road, area, city, advance_pct, photo,
                  has_parking, has_floodlights, has_changing_rooms, has_cafe, has_prayer_room, owner_id) VALUES
(1, 'Kick-Off Arena',     'Road 27',            'Dhanmondi', 'Dhaka', 25.00, 'photos/kickoff_arena.jpg',    TRUE,  TRUE, TRUE,  FALSE, FALSE, 11),
(2, 'Green Field Sports', 'Section 10, Road 3', 'Mirpur',    'Dhaka', 25.00, 'photos/green_field.jpg',      FALSE, TRUE, FALSE, TRUE,  FALSE, 11),
(3, 'Uttara Turf Club',   'Sector 7, Road 12',  'Uttara',    'Dhaka', 30.00, 'photos/uttara_turf_club.jpg', TRUE,  TRUE, TRUE,  FALSE, TRUE,  12);

INSERT INTO court (turf_id, court_no, sport, capacity) VALUES
(1, 1, 'Football', 10),
(1, 2, 'Cricket',  12),
(2, 1, 'Football', 14),
(3, 1, 'Football', 10),
(3, 2, 'Football', 10);

INSERT INTO court_pricing (turf_id, court_no, day_type, band_start, band_end, rate) VALUES
(1, 1, 'WEEKDAY', '08:00', '17:00', 1400), (1, 1, 'WEEKDAY', '17:00', '23:00', 1800),
(1, 1, 'WEEKEND', '08:00', '17:00', 1700), (1, 1, 'WEEKEND', '17:00', '23:00', 2200),
(1, 2, 'WEEKDAY', '08:00', '17:00', 1200), (1, 2, 'WEEKEND', '08:00', '17:00', 1500),
(2, 1, 'WEEKDAY', '08:00', '17:00', 1300), (2, 1, 'WEEKDAY', '17:00', '23:00', 1800),
(2, 1, 'WEEKEND', '08:00', '17:00', 1600), (2, 1, 'WEEKEND', '17:00', '23:00', 2100),
(3, 1, 'WEEKDAY', '08:00', '17:00', 1500), (3, 1, 'WEEKDAY', '17:00', '23:00', 1800),
(3, 2, 'WEEKDAY', '08:00', '17:00', 1500), (3, 2, 'WEEKDAY', '17:00', '23:00', 1800);

-- ---------- bookings ----------
INSERT INTO booking (booking_id, date, start_time, end_time, status, hold_expires_at, total_price, turf_id, court_no, player_id) VALUES
-- player bookings
(1,  '2026-11-28', '19:00', '20:00', 'COMPLETED', NULL,                  2200, 1, 1, 1),
(2,  '2026-11-30', '18:00', '19:30', 'COMPLETED', NULL,                  2700, 2, 1, 4),
(3,  '2027-01-01', '20:00', '21:00', 'CONFIRMED', NULL,                  2200, 1, 1, 2),
(4,  '2026-12-31', '17:00', '18:00', 'CONFIRMED', NULL,                  1800, 3, 1, 5),
(5,  '2026-12-10', '08:00', '10:00', 'CANCELLED', NULL,                  2400, 1, 2, 6),
(6,  '2026-12-11', '19:00', '20:00', 'EXPIRED',   '2026-12-04 19:05:00', 1800, 2, 1, 7),
-- tournament fixture bookings (no player)
(7,  '2026-12-01', '16:00', '17:00', 'COMPLETED', NULL,                  1500, 3, 1, NULL),
(8,  '2026-12-01', '16:00', '17:00', 'COMPLETED', NULL,                  1500, 3, 2, NULL),
(9,  '2026-12-04', '16:00', '17:00', 'COMPLETED', NULL,                  1500, 3, 1, NULL),
(10, '2026-12-04', '16:00', '17:00', 'COMPLETED', NULL,                  1500, 3, 2, NULL),
(11, '2026-12-29', '16:00', '17:00', 'CONFIRMED', NULL,                  1500, 3, 1, NULL),
(12, '2026-12-29', '16:00', '17:00', 'CONFIRMED', NULL,                  1500, 3, 2, NULL);

INSERT INTO maintenance (turf_id, court_no, block_start, block_end, reason) VALUES
(3, 2, '2027-01-02 08:00:00', '2027-01-02 14:00:00', 'Turf surface repair'),
(1, 2, '2027-01-03 06:00:00', '2027-01-03 12:00:00', 'Net replacement');

INSERT INTO payment (payment_id, amount, type, method, paid_at, booking_id) VALUES
(1, 550,  'ADVANCE', 'bKash', '2026-11-25 14:10:00', 1),
(2, 1650, 'BALANCE', 'Cash',  '2026-11-28 18:50:00', 1),
(3, 675,  'ADVANCE', 'Nagad', '2026-11-27 10:00:00', 2),
(4, 2025, 'BALANCE', 'Cash',  '2026-11-30 17:45:00', 2),
(5, 550,  'ADVANCE', 'bKash', '2026-12-03 21:30:00', 3),
(6, 540,  'ADVANCE', 'Card',  '2026-12-04 09:15:00', 4),
(7, 600,  'ADVANCE', 'bKash', '2026-11-29 11:00:00', 5),
(8, 600,  'REFUND',  'bKash', '2026-12-01 12:00:00', 5);

INSERT INTO turf_rating (player_id, turf_id, rating, comment) VALUES
(1, 1, 5, 'Great surface and lights'),
(2, 1, 4, 'A bit pricey on weekends'),
(4, 2, 4, 'Good, but parking is tight'),
(5, 3, 4, NULL),
(7, 3, 5, 'Best turf in Uttara');

-- ---------- teams ----------
INSERT INTO team (team_id, team_name, captain_id) VALUES
(1, 'Dhanmondi Dynamos',  1),
(2, 'Mirpur Mavericks',   4),
(3, 'Uttara United',      7),
(4, 'Gulshan Gladiators', 10),
-- cricket teams
(5, 'Dhanmondi Cricket Club', 2),
(6, 'Uttara Royals',          20),
(7, 'Mirpur Tigers',          5);   -- only 8 players: too few for an 11-a-side tournament

-- football teams: 5 players each, nobody plays for two of them
-- cricket teams: 5 and 6 have 11 players each; 7 has only 8 (to show the team size rule)
INSERT INTO team_member (team_id, player_id, joined_on) VALUES
(1, 1, '2026-10-01'), (1, 2, '2026-10-02'), (1, 3, '2026-10-05'), (1, 15, '2026-10-06'), (1, 16, '2026-10-06'),
(2, 4, '2026-10-03'), (2, 5, '2026-10-03'), (2, 6, '2026-10-10'), (2, 17, '2026-10-11'), (2, 18, '2026-10-11'),
(3, 7, '2026-09-20'), (3, 8, '2026-09-21'), (3, 9, '2026-09-25'), (3, 19, '2026-09-26'), (3, 20, '2026-09-26'),
(4, 10, '2026-10-12'), (4, 11, '2026-10-12'), (4, 14, '2026-10-15'), (4, 21, '2026-10-16'), (4, 22, '2026-10-16'),
(5, 2, '2026-11-01'), (5, 1, '2026-11-01'), (5, 3, '2026-11-01'), (5, 4, '2026-11-02'), (5, 5, '2026-11-02'), (5, 6, '2026-11-02'),
(5, 7, '2026-11-03'), (5, 8, '2026-11-03'), (5, 9, '2026-11-03'), (5, 10, '2026-11-04'), (5, 11, '2026-11-04'),
(6, 20, '2026-11-05'), (6, 14, '2026-11-05'), (6, 15, '2026-11-05'), (6, 16, '2026-11-05'), (6, 17, '2026-11-06'), (6, 18, '2026-11-06'),
(6, 19, '2026-11-06'), (6, 21, '2026-11-07'), (6, 22, '2026-11-07'), (6, 23, '2026-11-07'), (6, 24, '2026-11-07'),
(7, 5, '2026-11-10'), (7, 3, '2026-11-10'), (7, 4, '2026-11-10'), (7, 6, '2026-11-11'), (7, 9, '2026-11-11'), (7, 10, '2026-11-11'),
(7, 23, '2026-11-12'), (7, 24, '2026-11-12');

-- ---------- matchmaking ----------
INSERT INTO match_post (match_id, total_players, players_needed, skill_required, min_reliability, status, team_id, booking_id) VALUES
(1, 10, 3, 'INTERMEDIATE', 60.00, 'FULL', NULL, 1),   -- past game, filled
(2, 10, 2, NULL,           NULL,  'OPEN', 1,    3);   -- upcoming, opened by a team

INSERT INTO match_join (player_id, match_id, req_status, requested_at, attended) VALUES
(5,  1, 'ACCEPTED',   '2026-11-25 15:00:00', TRUE),
(6,  1, 'ACCEPTED',   '2026-11-25 15:20:00', TRUE),
(8,  1, 'ACCEPTED',   '2026-11-25 16:05:00', FALSE),   -- no-show
(9,  1, 'WAITLISTED', '2026-11-26 09:00:00', NULL),
(10, 1, 'REJECTED',   '2026-11-26 10:30:00', NULL),
(7,  2, 'ACCEPTED',   '2026-12-04 20:00:00', NULL),
(6,  2, 'PENDING',    '2026-12-05 08:40:00', NULL),
(8,  2, 'PENDING',    '2026-12-05 09:10:00', NULL);

-- reviews between people who played match 1 together (host 1 with 5, 6, 8)
INSERT INTO player_review (rater_id, ratee_id, match_id, punctuality, teamwork, behaviour) VALUES
(1, 5, 1, 5, 5, 4),
(1, 8, 1, 1, 3, 3),
(5, 1, 1, 5, 4, 5),
(6, 1, 1, 4, 5, 5),
(5, 6, 1, 4, 4, 4);

-- ---------- tournaments ----------
INSERT INTO tournament (tournament_id, t_name, format, sport, entry_fee, reg_deadline, max_teams, min_team_size, max_team_size, start_date, end_date, organiser_id) VALUES
-- 5-a-side football: 5 on the pitch + up to 3 subs (8) or 5 subs (10); 11-a-side cricket: 11 + up to 4 subs
(1, 'Winter Futsal Cup 2026', 'LEAGUE',   'Football', 3000, '2026-11-25', 6, 5, 8,  '2026-12-01', '2027-01-10', 13),
(2, 'New Year Knockout',      'KNOCKOUT', 'Football', 2000, '2027-01-05', 8, 5, 10, '2027-01-08', '2027-01-09', 14),
(3, 'Dhaka Winter Cricket League', 'LEAGUE', 'Cricket', 4000, '2026-12-24', 4, 11, 15, '2027-01-04', '2027-01-20', 13);

INSERT INTO registration (team_id, tournament_id, reg_status, reg_date, fee_paid) VALUES
(1, 1, 'APPROVED', '2026-11-18', TRUE),
(2, 1, 'APPROVED', '2026-11-19', TRUE),
(3, 1, 'APPROVED', '2026-11-20', TRUE),
(4, 1, 'APPROVED', '2026-11-22', TRUE),
(3, 2, 'APPROVED', '2026-12-02', TRUE),
(1, 2, 'PENDING',  '2026-12-04', TRUE),
(2, 2, 'PENDING',  '2026-12-06', TRUE),
(5, 3, 'APPROVED', '2026-12-08', TRUE),
(6, 3, 'APPROVED', '2026-12-09', TRUE);

-- league: every team plays every other team once
INSERT INTO fixture (tournament_id, match_no, round, team_a_goals, team_b_goals, team_a_id, team_b_id, booking_id) VALUES
(1, 1, 'Round 1', 3,    1,    1, 2, 7),
(1, 2, 'Round 1', 2,    2,    3, 4, 8),
(1, 3, 'Round 2', 0,    1,    1, 3, 9),
(1, 4, 'Round 2', 4,    2,    2, 4, 10),
(1, 5, 'Round 3', NULL, NULL, 1, 4, 11),
(1, 6, 'Round 3', NULL, NULL, 2, 3, 12);
