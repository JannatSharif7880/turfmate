<?php
/* Feature 10 (Person D): an organiser creates a tournament. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/tournament_functions.php';

// Only organisers can create tournaments.
if (empty($_SESSION['user_id'])) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in as an organiser to create a tournament.'];
    header('Location: login.php');
    exit;
}
if (!is_organiser()) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Only organiser accounts can create tournaments.'];
    header('Location: tournaments.php');
    exit;
}

$today = date('Y-m-d');

// Values shown in the form. On a failed submit they keep what the organiser typed.
$form = [
    't_name'        => '',
    'sport'         => 'Football',
    'format'        => 'LEAGUE',
    'start_date'    => '',
    'end_date'      => '',
    'reg_deadline'  => '',
    'entry_fee'     => '0',
    'max_teams'     => '8',
    'min_team_size' => '5',
    'max_team_size' => '8',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $key => $default) {
        $form[$key] = trim((string) ($_POST[$key] ?? ''));
    }

    // ---- check every field; these match the CHECK constraints in schema.sql ----
    if ($form['t_name'] === '') {
        $errors['t_name'] = 'Enter a name for the tournament.';
    } elseif (mb_strlen($form['t_name']) > 100) {
        $errors['t_name'] = 'Keep the name under 100 characters.';
    }

    if (!in_array($form['sport'], TOURNAMENT_SPORTS, true)) {
        $errors['sport'] = 'Choose a sport.';
    }
    if (!array_key_exists($form['format'], TOURNAMENT_FORMATS)) {
        $errors['format'] = 'Choose league or knockout.';
    }

    $is_date = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;

    if (!$is_date($form['reg_deadline'])) {
        $errors['reg_deadline'] = 'Enter the last day teams can register.';
    } elseif ($form['reg_deadline'] < $today) {
        $errors['reg_deadline'] = 'The registration deadline cannot be in the past.';
    }

    if (!$is_date($form['start_date'])) {
        $errors['start_date'] = 'Enter the first day of the tournament.';
    } elseif (!isset($errors['reg_deadline']) && $form['start_date'] < $form['reg_deadline']) {
        $errors['start_date'] = 'The tournament must start on or after the registration deadline.';
    }

    if (!$is_date($form['end_date'])) {
        $errors['end_date'] = 'Enter the last day of the tournament.';
    } elseif (!isset($errors['start_date']) && $form['end_date'] < $form['start_date']) {
        $errors['end_date'] = 'The last day cannot be before the first day.';
    }

    if ($form['entry_fee'] === '' || !is_numeric($form['entry_fee']) || (float) $form['entry_fee'] < 0) {
        $errors['entry_fee'] = 'Enter the entry fee in BDT. Use 0 for a free tournament.';
    }

    if (!ctype_digit($form['max_teams']) || (int) $form['max_teams'] < 2) {
        $errors['max_teams'] = 'A tournament needs at least 2 teams.';
    } elseif ((int) $form['max_teams'] > 64) {
        $errors['max_teams'] = 'The most a tournament can take is 64 teams.';
    }

    if (!ctype_digit($form['min_team_size']) || (int) $form['min_team_size'] < 1) {
        $errors['min_team_size'] = 'Enter the smallest squad allowed, at least 1.';
    }
    if (!ctype_digit($form['max_team_size']) || (int) $form['max_team_size'] < 1) {
        $errors['max_team_size'] = 'Enter the largest squad allowed.';
    } elseif (!isset($errors['min_team_size']) && (int) $form['max_team_size'] < (int) $form['min_team_size']) {
        $errors['max_team_size'] = 'The largest squad cannot be smaller than the smallest squad.';
    }

    if (empty($errors)) {
        $new_id = create_tournament([
            't_name'        => $form['t_name'],
            'sport'         => $form['sport'],
            'format'        => $form['format'],
            'start_date'    => $form['start_date'],
            'end_date'      => $form['end_date'],
            'reg_deadline'  => $form['reg_deadline'],
            'entry_fee'     => (float) $form['entry_fee'],
            'max_teams'     => (int) $form['max_teams'],
            'min_team_size' => (int) $form['min_team_size'],
            'max_team_size' => (int) $form['max_team_size'],
        ], (int) $_SESSION['user_id']);

        $text = $form['t_name'] . ' is created. Teams can now register until ' . format_date($form['reg_deadline']) . '.';
        $_SESSION['flash'] = ['type' => 'success', 'text' => $text];
        header('Location: tournament.php?id=' . $new_id);
        exit;
    }
}

// Small helpers for the form markup below.
$invalid = fn($f) => isset($errors[$f]) ? 'is-invalid' : '';
$error   = fn($f) => isset($errors[$f]) ? '<div class="field-error">' . e($errors[$f]) . '</div>' : '';

$page_title  = 'Create a tournament';
$active_page = 'my_tournaments';
$extra_css   = 'tournament.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <p class="text-small"><a href="my_tournaments.php">Back to my tournaments</a></p>

    <div class="page-header">
        <div>
            <h1>Create a tournament</h1>
            <p>Teams see it on the Tournaments page as soon as you create it, and can register until the deadline.</p>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">Some details need fixing. Check the fields marked below.</div>
    <?php endif; ?>

    <form class="form" method="post" action="create_tournament.php" novalidate>

        <h2 class="form-section">The basics</h2>

        <div class="form-group">
            <label for="t_name" class="required">Tournament name</label>
            <input type="text" id="t_name" name="t_name" maxlength="100" required
                   class="<?= $invalid('t_name') ?>" value="<?= e($form['t_name']) ?>"
                   placeholder="For example, Winter Futsal Cup 2026">
            <?= $error('t_name') ?>
        </div>

        <div class="form-group">
            <label for="sport" class="required">Sport</label>
            <select id="sport" name="sport" class="<?= $invalid('sport') ?>">
                <?php foreach (TOURNAMENT_SPORTS as $s): ?>
                    <option value="<?= e($s) ?>" <?= $s === $form['sport'] ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>
            <?= $error('sport') ?>
        </div>

        <div class="form-group">
            <span class="label required">Format</span>
            <div class="format-choice">
                <?php foreach (TOURNAMENT_FORMATS as $value => $label): ?>
                    <label class="format-option">
                        <input type="radio" name="format" value="<?= $value ?>" <?= $form['format'] === $value ? 'checked' : '' ?>>
                        <span>
                            <strong><?= $label ?></strong>
                            <small><?= $value === 'LEAGUE' ? 'Every team plays every other team' : 'Lose once and you are out' ?></small>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?= $error('format') ?>
        </div>

        <h2 class="form-section">Dates</h2>

        <div class="form-row form-row-3">
            <div class="form-group">
                <label for="reg_deadline" class="required">Registration deadline</label>
                <input type="date" id="reg_deadline" name="reg_deadline" min="<?= $today ?>"
                       class="<?= $invalid('reg_deadline') ?>" value="<?= e($form['reg_deadline']) ?>">
                <div class="form-hint">Last day teams can register.</div>
                <?= $error('reg_deadline') ?>
            </div>
            <div class="form-group">
                <label for="start_date" class="required">First day</label>
                <input type="date" id="start_date" name="start_date" min="<?= $today ?>"
                       class="<?= $invalid('start_date') ?>" value="<?= e($form['start_date']) ?>">
                <?= $error('start_date') ?>
            </div>
            <div class="form-group">
                <label for="end_date" class="required">Last day</label>
                <input type="date" id="end_date" name="end_date" min="<?= $today ?>"
                       class="<?= $invalid('end_date') ?>" value="<?= e($form['end_date']) ?>">
                <?= $error('end_date') ?>
            </div>
        </div>

        <h2 class="form-section">Teams and fee</h2>

        <div class="form-row">
            <div class="form-group">
                <label for="max_teams" class="required">Maximum teams</label>
                <input type="number" id="max_teams" name="max_teams" min="2" max="64" step="1"
                       class="<?= $invalid('max_teams') ?>" value="<?= e($form['max_teams']) ?>">
                <div class="form-hint">For a knockout, 4, 8 or 16 teams gives even rounds.</div>
                <?= $error('max_teams') ?>
            </div>
            <div class="form-group">
                <label for="entry_fee" class="required">Entry fee per team (BDT)</label>
                <input type="number" id="entry_fee" name="entry_fee" min="0" step="100"
                       class="<?= $invalid('entry_fee') ?>" value="<?= e($form['entry_fee']) ?>">
                <div class="form-hint">Use 0 for a free tournament.</div>
                <?= $error('entry_fee') ?>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label for="min_team_size" class="required">Smallest squad</label>
                <input type="number" id="min_team_size" name="min_team_size" min="1" step="1"
                       class="<?= $invalid('min_team_size') ?>" value="<?= e($form['min_team_size']) ?>">
                <div class="form-hint">Players per team, including the captain.</div>
                <?= $error('min_team_size') ?>
            </div>
            <div class="form-group">
                <label for="max_team_size" class="required">Largest squad</label>
                <input type="number" id="max_team_size" name="max_team_size" min="1" step="1"
                       class="<?= $invalid('max_team_size') ?>" value="<?= e($form['max_team_size']) ?>">
                <?= $error('max_team_size') ?>
            </div>
        </div>

        <div class="form-actions">
            <a class="btn btn-secondary" href="my_tournaments.php">Cancel</a>
            <button class="btn btn-primary" type="submit">Create tournament</button>
        </div>
    </form>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
