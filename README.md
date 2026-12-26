# TurfMate shared header and footer (PHP)

Every page gets the same navigation bar and footer from **one** file, so a change made here shows up on
every page. The header also links `assets/style.css`, so pages don't need to link it themselves.

The navigation bar shows the right links for whoever is logged in:

| Who | Links |
|---|---|
| Not logged in | Find a turf, Open matches, Tournaments, plus Log in / Sign up buttons |
| Player | Find a turf, Open matches, Tournaments, My bookings |
| Turf owner | adds My turfs and Dashboard |
| Organiser | adds My tournaments |

A user with several roles sees all of their links. Their initials and first name appear on the right.

## Folder layout

Inside `C:\xampp\htdocs\turfmate` (the same as the GitHub repo):

```
turfmate/
    assets/            style.css, img/, style guide
    database/          schema.sql, views.sql, seed.sql
    includes/
        header.php
        footer.php
    example_page.php   copy this to start a new page
    find_turf.php, my_bookings.php, ...   (everyone's pages)
```

Open the site at `http://localhost/turfmate/`. If the folder has a different name, change `BASE_URL`
once at the top of `includes/header.php`.

## Making a page

Copy `example_page.php`, rename it, and change the top two lines and the content:

```php
<?php
$page_title  = 'My bookings';     // browser tab title
$active_page = 'bookings';        // which navbar link is underlined
include __DIR__ . '/includes/header.php';
?>

<div class="container">
    ... your page content only (forms, tables, cards from the style guide) ...
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
```

- `$active_page` values: `find`, `matches`, `tournaments`, `bookings`, `my_turfs`, `dashboard`,
  `my_tournaments`, `profile`.
- Your own extra CSS file: set `$extra_css = 'tournament.css';` before the include. The file goes in `assets/`.
- Show a message on the next page, for example after saving a form:
  `$_SESSION['flash'] = ['type' => 'success', 'text' => 'Booking confirmed.'];`
  (types: `success`, `error`, `warning`, `info`).
- Print text from the database safely with `e(...)`, for example `<?= e($turf['turf_name']) ?>`.
  This stops names containing `<` or quotes from breaking the page.

## What login must store (Person B)

After a successful login (`password_verify()` against `user.password_hash`), save:

| Session key | Example |
|---|---|
| `$_SESSION['user_id']` | `1` |
| `$_SESSION['first_name']` | `'Rahim'` |
| `$_SESSION['last_name']` | `'Ahmed'` |
| `$_SESSION['roles']` | `['player']`, any of `'player'`, `'owner'`, `'organiser'` |

Roles come from which of the `player`, `turf_owner` and `organiser` tables contain the user's `user_id`.
Sign up stores new passwords with `password_hash($password, PASSWORD_DEFAULT)`.
Every sample user in `seed.sql` has the password `turfmate123`.

## Page names

The navbar links point to these files. Use these names, or ask the owner of this folder to change them.

| Page | File | Owner |
|---|---|---|
| Find a turf | `find_turf.php` | A |
| My bookings | `my_bookings.php` | A |
| My turfs | `my_turfs.php` | B |
| Owner dashboard | `owner_dashboard.php` | B |
| Log in / Sign up / Log out | `login.php`, `signup.php`, `logout.php` | B |
| Open matches | `open_matches.php` | C |
| Profile | `profile.php` | C |
| Tournaments | `tournaments.php` | D |
| My tournaments | `my_tournaments.php` | D |
| Home | `index.php` | (anyone) |

## Rules

- Don't edit `header.php` or `footer.php` yourself; ask their owner.
- Never copy the navbar or footer into your own page: always include `header.php` and `footer.php`.
