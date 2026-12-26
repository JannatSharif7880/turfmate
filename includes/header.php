<?php
/* =====================================================================
   TurfMate shared header (PHP)
   Put at the very top of every page:

       <?php
       $page_title  = 'Find a turf';      // shown in the browser tab
       $active_page = 'find';             // which navbar link is highlighted
       include __DIR__ . '/includes/header.php';
       ?>

   active_page values: find, matches, open_match, tournaments, bookings, teams,
                       my_turfs, dashboard, my_tournaments, profile

   Login (Person B) must fill these session values after a user logs in:
       $_SESSION['user_id']    = 1;
       $_SESSION['first_name'] = 'Rahim';
       $_SESSION['last_name']  = 'Ahmed';
       $_SESSION['roles']      = ['player'];   // any of: player, owner, organiser

   To show a message on the next page (e.g. after saving a form):
       $_SESSION['flash'] = ['type' => 'success', 'text' => 'Booking confirmed.'];
       // type: success, error, warning, info
   ===================================================================== */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* The folder the project lives in under htdocs, e.g. C:\xampp\htdocs\turfmate -> '/turfmate'.
   Change it here only, once, if your folder has a different name. */
if (!defined('BASE_URL')) {
    define('BASE_URL', '/turfmate');
}

function e($text) {                 // safely print text from the database
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

$page_title  = $page_title  ?? 'TurfMate';
$active_page = $active_page ?? '';

$logged_in = isset($_SESSION['user_id']);
$roles     = $_SESSION['roles'] ?? [];
$is_player    = in_array('player', $roles, true);
$is_owner     = in_array('owner', $roles, true);
$is_organiser = in_array('organiser', $roles, true);

$first    = $_SESSION['first_name'] ?? '';
$last     = $_SESSION['last_name'] ?? '';
$initials = strtoupper(substr($first, 0, 1) . substr($last, 0, 1));

/* navbar links: [key, label, file, who can see it] */
$links = [
    ['find',           'Find a turf',     'find_turf.php',       true],
    ['matches',        'Look for match',  'open_matches.php',    !$logged_in || $is_player],
    ['open_match',     'Open match',      'create_match.php',    $logged_in && $is_player],
    ['bookings',       'My bookings',     'my_bookings.php',     $logged_in && $is_player],
    ['teams',          'My teams',        'my_teams.php',        $logged_in && $is_player],
    ['profile',        'My profile',      'profile.php',         $logged_in && $is_player],
    ['tournaments',    'Tournaments',     'tournaments.php',     true],
    ['my_turfs',       'My turfs',        'my_turfs.php',        $logged_in && $is_owner],
    ['dashboard',      'Dashboard',       'owner_dashboard.php', $logged_in && $is_owner],
    ['my_tournaments', 'My tournaments',  'my_tournaments.php',  $logged_in && $is_organiser],
];

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($page_title) ?> | TurfMate</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
    <?php if (!empty($extra_css)): ?>
        <link rel="stylesheet" href="<?= BASE_URL ?>/assets/<?= e($extra_css) ?>">
    <?php endif; ?>
</head>
<body>

<nav class="navbar">
    <?php /* people with several roles have more links, so their menu gets more width */ ?>
    <div class="container"<?= count(array_filter(array_column($links, 3))) > 7 ? ' style="max-width: 1360px"' : '' ?>>
        <a class="navbar-brand" href="<?= BASE_URL ?>/index.php">TurfMate</a>

        <ul class="navbar-links">
            <?php foreach ($links as [$key, $label, $file, $visible]): ?>
                <?php if ($visible): ?>
                    <li><a href="<?= BASE_URL ?>/<?= $file ?>"<?= $active_page === $key ? ' class="active"' : '' ?>><?= e($label) ?></a></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>

        <div class="navbar-user">
            <?php if ($logged_in): ?>
                <a href="<?= BASE_URL ?>/profile.php" class="flex" style="color: inherit; text-decoration: none;">
                    <span class="avatar"><?= e($initials) ?></span>
                    <span><?= e($first) ?></span>
                </a>
                <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/logout.php">Log out</a>
            <?php else: ?>
                <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/login.php">Log in</a>
                <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>/signup.php">Sign up</a>
            <?php endif; ?>
        </div>
    </div>
</nav>

<main>
<?php if ($flash): ?>
    <div class="container">
        <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['text']) ?></div>
    </div>
<?php endif; ?>
