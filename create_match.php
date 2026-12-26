<?php
/* Feature 7 (Person C): a player opens their confirmed booking as a match. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/match_functions.php';

// Only players can create matches.
if (!is_player()) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in as a player to open a match.'];
    header('Location: open_matches.php');
    exit;
}

$my_id    = (int) $_SESSION['user_id'];
$bookings = array_column(get_bookings_for_match($my_id), null, 'booking_id');   // keyed by booking_id

// Values shown in the form. On a failed submit they keep what the player typed.
$form = [
    'booking_id'      => is_string($_GET['booking_id'] ?? null) ? $_GET['booking_id'] : '',
    'total_players'   => '10',
    'players_needed'  => '',
    'skill_required'  => '',
    'min_reliability' => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $key => $default) {
        $form[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    }

    // ---- check every field ----
    $booking = $bookings[$form['booking_id']] ?? null;
    if ($booking === null) {
        $errors['booking_id'] = 'Choose one of your confirmed bookings.';
    }

    $is_count = fn($v) => ctype_digit($v) && strlen($v) <= 3;

    // No upper limit from the court: capacity is how many play at once, and substitutes are extra.
    if (!$is_count($form['total_players']) || (int) $form['total_players'] < 2) {
        $errors['total_players'] = 'Enter the total number of players, at least 2.';
    }

    if (!$is_count($form['players_needed']) || (int) $form['players_needed'] < 1) {
        $errors['players_needed'] = 'Enter how many players you are looking for, at least 1.';
    } elseif (!isset($errors['total_players']) && (int) $form['players_needed'] >= (int) $form['total_players']) {
        $errors['players_needed'] = 'This must be less than the total, because you are playing too.';
    }

    if ($form['skill_required'] !== '' && !array_key_exists($form['skill_required'], SKILL_LEVELS)) {
        $errors['skill_required'] = 'Choose a skill level from the list.';
    }

    if ($form['min_reliability'] !== '' && (!is_numeric($form['min_reliability'])
            || (float) $form['min_reliability'] < 0 || (float) $form['min_reliability'] > 100)) {
        $errors['min_reliability'] = 'Enter a score from 0 to 100, or leave it empty.';
    }

    if (empty($errors)) {
        $match_id = create_match(
            $my_id,
            (int) $form['booking_id'],
            (int) $form['total_players'],
            (int) $form['players_needed'],
            $form['skill_required'] !== '' ? $form['skill_required'] : null,       // NULL = any level
            $form['min_reliability'] !== '' ? (float) $form['min_reliability'] : null   // NULL = no minimum
        );

        if ($match_id !== null) {
            $_SESSION['flash'] = ['type' => 'success', 'text' => 'Your match is open. Players can now ask to join.'];
            header('Location: match.php?id=' . $match_id);
            exit;
        }
        $errors['booking_id'] = 'This booking can no longer be opened as a match.';
    }
}

// Small helpers for the form markup below.
$invalid = fn($f) => isset($errors[$f]) ? 'is-invalid' : '';
$error   = fn($f) => isset($errors[$f]) ? '<div class="field-error">' . e($errors[$f]) . '</div>' : '';

$page_title  = 'Open match';
$active_page = 'open_match';
$extra_css   = 'matches.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <p class="back-link"><a href="open_matches.php">Back to matches</a></p>

    <div class="page-header">
        <div>
            <h1>Open a match</h1>
            <p>Choose one of your bookings and look for players to fill the empty places.</p>
        </div>
    </div>

    <?php if (empty($bookings)): ?>

        <div class="empty-state">
            <h3>You have no booking to open</h3>
            <p>You need a confirmed, upcoming booking that is not already a match.</p>
            <a class="btn btn-primary" href="find_turf.php">Find a turf</a>
        </div>

    <?php else: ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">Some details need fixing. Check the fields marked below.</div>
        <?php endif; ?>

        <div class="split">
        <form class="form" method="post" action="create_match.php" novalidate>

            <div class="form-group">
                <label for="booking_id" class="required">Your booking</label>
                <select id="booking_id" name="booking_id" class="<?= $invalid('booking_id') ?>">
                    <?php foreach ($bookings as $b): ?>
                        <option value="<?= (int) $b['booking_id'] ?>" data-price="<?= (float) $b['total_price'] ?>" <?= (string) $b['booking_id'] === $form['booking_id'] ? 'selected' : '' ?>>
                            <?= e(date('D j M', strtotime($b['date'])) . ', ' . format_match_time($b['start_time'], $b['end_time'])
                                . ', ' . $b['turf_name'] . ' Court ' . $b['court_no'] . ' (' . $b['sport'] . ', ' . $b['capacity']
                                . ' on court, ' . number_format((float) $b['total_price']) . ' BDT)') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $error('booking_id') ?>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="total_players" class="required">Total players in the match</label>
                    <input type="number" id="total_players" name="total_players" min="2" step="1"
                           class="<?= $invalid('total_players') ?>" value="<?= e($form['total_players']) ?>">
                    <div class="form-hint">Everyone, including you and any substitutes. The booking price is split equally between them.</div>
                    <?= $error('total_players') ?>
                </div>
                <div class="form-group">
                    <label for="players_needed" class="required">Players you are looking for</label>
                    <input type="number" id="players_needed" name="players_needed" min="1" step="1"
                           class="<?= $invalid('players_needed') ?>" value="<?= e($form['players_needed']) ?>">
                    <div class="form-hint">For example, 3 if you already have 7 of 10.</div>
                    <?= $error('players_needed') ?>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="skill_required">Skill level</label>
                    <select id="skill_required" name="skill_required" class="<?= $invalid('skill_required') ?>">
                        <option value="">Any level</option>
                        <?php foreach (SKILL_LEVELS as $value => $label): ?>
                            <option value="<?= $value ?>" <?= $value === $form['skill_required'] ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= $error('skill_required') ?>
                </div>
                <div class="form-group">
                    <label for="min_reliability">Minimum reliability score</label>
                    <input type="number" id="min_reliability" name="min_reliability" min="0" max="100" step="1"
                           class="<?= $invalid('min_reliability') ?>" value="<?= e($form['min_reliability']) ?>">
                    <div class="form-hint">Optional, 0 to 100. New players start at 100.</div>
                    <?= $error('min_reliability') ?>
                </div>
            </div>

            <div class="form-actions">
                <a class="btn btn-secondary" href="open_matches.php">Cancel</a>
                <button class="btn btn-primary" type="submit">Open match</button>
            </div>
        </form>

        <aside class="split-side summary">
            <div class="summary-price"><span id="cost">-</span> <small>BDT per player</small></div>
            <p class="summary-note">The booking price divided by the total players.</p>
            <dl class="facts">
                <div><dt>1. You open the match</dt><dd>It appears in Look for match</dd></div>
                <div><dt>2. Players ask to join</dt><dd>You accept or reject</dd></div>
                <div><dt>3. The match fills up</dt><dd>Others join a waitlist</dd></div>
            </dl>
        </aside>
        </div>

        <script>
            // Shows the cost per player while the host fills in the form.
            const booking = document.getElementById('booking_id');
            const total = document.getElementById('total_players');
            function showCost() {
                const price = Number(booking.selectedOptions[0].dataset.price);
                const players = Number(total.value);
                document.getElementById('cost').textContent =
                    players >= 2 ? Math.round(price / players).toLocaleString('en') : '-';
            }
            booking.addEventListener('change', showCost);
            total.addEventListener('input', showCost);
            showCost();
        </script>

    <?php endif; ?>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
