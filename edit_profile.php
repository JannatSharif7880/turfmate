<?php
/* Feature 9 (Person C): a player changes their skill level and preferred positions. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/match_functions.php';

if (!is_player()) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in as a player to edit your profile.'];
    header('Location: open_matches.php');
    exit;
}

$my_id       = (int) $_SESSION['user_id'];
$skill_level = get_player_profile($my_id)['skill_level'];
$positions   = get_positions($my_id);
$error       = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $skill_level = is_string($_POST['skill_level'] ?? null) ? $_POST['skill_level'] : '';
    // keep only positions from the list
    $positions = array_values(array_intersect(array_merge(...array_values(POSITIONS)), (array) ($_POST['positions'] ?? [])));

    if (!array_key_exists($skill_level, SKILL_LEVELS)) {
        $error = 'Choose a skill level.';
    } else {
        update_player_profile($my_id, $skill_level, $positions);
        $_SESSION['flash'] = ['type' => 'success', 'text' => 'Profile saved.'];
        header('Location: profile.php');
        exit;
    }
}

$page_title  = 'Edit profile';
$active_page = 'profile';
$extra_css   = 'matches.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <p class="back-link"><a href="profile.php">Back to my profile</a></p>

    <div class="page-header"><h1>Edit profile</h1></div>

    <form class="form" method="post" action="edit_profile.php">
        <div class="form-group">
            <label for="skill_level" class="required">Skill level</label>
            <select id="skill_level" name="skill_level">
                <?php foreach (SKILL_LEVELS as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $value === $skill_level ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($error !== ''): ?><div class="field-error"><?= e($error) ?></div><?php endif; ?>
        </div>

        <?php foreach (POSITIONS as $sport => $choices): ?>
            <div class="form-group">
                <span class="label"><?= e($sport) ?> positions</span>
                <div class="checkbox-group">
                    <?php foreach ($choices as $choice): ?>
                        <label class="checkbox">
                            <input type="checkbox" name="positions[]" value="<?= e($choice) ?>" <?= in_array($choice, $positions, true) ? 'checked' : '' ?>>
                            <?= e($choice) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="form-actions">
            <a class="btn btn-secondary" href="profile.php">Cancel</a>
            <button class="btn btn-primary" type="submit">Save profile</button>
        </div>
    </form>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
