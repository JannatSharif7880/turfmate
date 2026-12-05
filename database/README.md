# TurfMate Database

MySQL database for **TurfMate**, a turf booking, sports matchmaking and tournament management system.
All SQL is written by hand (no ORM).

## Files

Run the files **in this order**:

| Order | File | What it does |
|---|---|---|
| 1 | `schema.sql` | Creates the `turfmate` database, all 22 tables, their keys and constraints, and the triggers |
| 2 | `views.sql` | Creates views that calculate the derived attributes (these values are never stored) |
| 3 | `seed.sql` | Adds sample data for testing and the demo |

> **Warning:** `schema.sql` starts with `DROP DATABASE IF EXISTS turfmate`. Running it again deletes
> all existing data and rebuilds the database from scratch.

## Requirements

- **MySQL 8.0.16 or newer** (needed for `CHECK` constraints and window functions)
- One of: **phpMyAdmin** (comes with XAMPP), **MySQL Workbench**, or the **`mysql` command line**

## Setup

### Option A: phpMyAdmin (XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open <http://localhost/phpmyadmin>.
3. Go to the **Import** tab, choose `schema.sql`, and click **Import**.
4. Repeat for `views.sql`, then `seed.sql`.

### Option B: MySQL Workbench

1. Connect to your local MySQL server.
2. **File > Open SQL Script**, open `schema.sql`, and click the lightning-bolt button to run it.
3. Repeat for `views.sql`, then `seed.sql`.

### Option C: Command line

```bash
mysql -u root -p < schema.sql
mysql -u root -p < views.sql
mysql -u root -p < seed.sql
```

> The files use `DELIMITER $$` to create triggers. phpMyAdmin, Workbench and the `mysql` command line
> all understand this. Do not run these files through Python or PHP database drivers; use one of the
> tools above.

## Tables

| Group | Tables |
|---|---|
| Users and roles | `user`, `player`, `turf_owner`, `organiser`, `player_position` |
| Turfs and courts | `turf`, `turf_photo`, `turf_facility`, `court`, `court_pricing`, `maintenance`, `turf_rating` |
| Bookings | `booking`, `payment` |
| Teams | `team`, `team_member` |
| Matchmaking | `match_post`, `match_join`, `player_review` |
| Tournaments | `tournament`, `registration`, `fixture` |

Design notes:

- `player`, `turf_owner` and `organiser` share `user_id` with `user` (one person can hold several roles).
- `court` and `fixture` are weak entities with composite keys: `(turf_id, court_no)` and `(tournament_id, match_no)`.
- `match_post.booking_id` and `fixture.booking_id` are `UNIQUE`, because each is a one-to-one relationship with a booking.

## Views (derived attributes)

| View | Calculates |
|---|---|
| `v_turf_avg_rating` | Average rating of each turf |
| `v_booking_duration` | Length of each booking in minutes |
| `v_match_cost` | Cost per player for each open match (booking price / total players) |
| `v_tournament_places` | Places left in each tournament (max teams - approved registrations) |
| `v_player_reliability` | Reliability score 0-100: 60% attendance rate + 40% average review score (new players start at 100) |
| `v_standings` | Played, won, drawn, lost, goal difference, points and rank for each team in each tournament |

Example:

```sql
SELECT * FROM v_standings WHERE tournament_id = 1 ORDER BY team_rank;
```

## Rules enforced by the database

- **No double bookings.** A booking that overlaps an active booking on the same court is rejected.
  Active means `CONFIRMED`, `COMPLETED`, or `HELD` with an unexpired hold.
- **Maintenance is respected.** Bookings during a maintenance block are rejected, and a maintenance block
  cannot be added over existing confirmed bookings.
- **Checks on values**, for example: ratings and review scores must be 1-5, end time must be after start
  time, a team cannot play against itself, a player cannot review themselves, and status columns only
  accept their allowed values.

## Sample data and demo logins

Every sample user's password is **`turfmate123`** (stored as a bcrypt hash).

| Email | Role(s) | Useful for showing |
|---|---|---|
| `rahim@example.com` | Player | Captain of Dhanmondi Dynamos; hosted match post 1 |
| `karim@example.com` | Player | Has an upcoming booking that is open as match post 2 |
| `tanvir@example.com` | Player | Captain of Mirpur Mavericks |
| `arif@example.com` | Player | Captain of Uttara United |
| `imran@example.com` | Player | Missed a match, so has a low reliability score |
| `mahmud@example.com` | Turf owner + player | Owns Kick-Off Arena and Green Field Sports (owner dashboard) |
| `farhana@example.com` | Turf owner | Owns Uttara Turf Club |
| `jamal@example.com` | Organiser | Runs the Winter Futsal Cup 2026 (league, 4 matches played) |
| `nusrat@example.com` | Organiser + player | Runs the New Year Knockout (registration open) |

The sample data also includes bookings that are confirmed, completed, cancelled and expired,
payments including a refund, turf ratings, a full match post with a waitlist, and player reviews.
