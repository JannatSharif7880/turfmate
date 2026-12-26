<?php
require_once __DIR__ . '/includes/auth_functions.php';
if (!empty($_SESSION['user_id'])) redirect_after_login();

$f = [];
foreach (['first_name', 'last_name', 'email', 'phone', 'skill_level', 'business_name', 'org_name'] as $k) $f[$k] = post($k);
$f['password'] = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
$f['confirm']  = is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '';
$roles = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? array_values(array_intersect(['player', 'owner', 'organiser'], (array) ($_POST['roles'] ?? [])))
    : ['player'];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = csrf_ok() ? register_user($f, $roles) : ['Please reload and try again.'];
    if (!$errors) redirect_after_login();
}
$page_title = 'Sign up';
include __DIR__ . '/includes/header.php';
?>
<div class="container">
    <div class="page-header"><h1>Sign up</h1></div>
    <?php foreach ($errors as $m): ?><div class="alert alert-error"><?= e($m) ?></div><?php endforeach; ?>
    <form method="post" class="panel form">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <?php foreach (['first_name' => ['First name', 'text', true], 'last_name' => ['Last name', 'text', true],
                        'email' => ['Email', 'email', true], 'phone' => ['Phone', 'tel', false],
                        'password' => ['Password (8 characters or more)', 'password', true],
                        'confirm' => ['Repeat password', 'password', true]] as $name => [$label, $type, $need]): ?>
            <div class="form-group"><label for="<?= $name ?>"><?= $label ?></label>
                <input type="<?= $type ?>" id="<?= $name ?>" name="<?= $name ?>" <?= $need ? 'required' : '' ?>
                       value="<?= $type === 'password' ? '' : e($f[$name]) ?>"></div>
        <?php endforeach; ?>
        <div class="form-group"><span class="label">I am a</span><div class="checkbox-group">
            <?php foreach (['player' => 'Player', 'owner' => 'Turf owner', 'organiser' => 'Organiser'] as $v => $label): ?>
                <label class="checkbox"><input type="checkbox" name="roles[]" value="<?= $v ?>" <?= in_array($v, $roles, true) ? 'checked' : '' ?>> <?= $label ?></label>
            <?php endforeach; ?></div></div>
        <div class="form-group"><label for="skill">Skill level (players)</label><select id="skill" name="skill_level">
            <?php foreach (['BEGINNER', 'INTERMEDIATE', 'ADVANCED'] as $s): ?><option value="<?= $s ?>" <?= $f['skill_level'] === $s ? 'selected' : '' ?>><?= ucfirst(strtolower($s)) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label for="business">Business name (turf owners)</label><input type="text" id="business" name="business_name" value="<?= e($f['business_name']) ?>"></div>
        <div class="form-group"><label for="org">Organisation name (organisers)</label><input type="text" id="org" name="org_name" value="<?= e($f['org_name']) ?>"></div>
        <button class="btn btn-primary">Create account</button>
        <p>Already registered? <a href="login.php">Log in</a></p>
    </form>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>