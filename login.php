    <?php
require_once __DIR__ . '/includes/auth_functions.php';
if (!empty($_SESSION['user_id'])) redirect_after_login();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) $error = 'Please reload and try again.';
    elseif (login_user(post('email'), (string) ($_POST['password'] ?? ''))) redirect_after_login();
    else $error = 'Wrong email or password.';
}
$page_title = 'Log in';
include __DIR__ . '/includes/header.php';
?>
<div class="container">
    <div class="page-header"><h1>Log in</h1></div>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="panel form">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <div class="form-group"><label for="email">Email</label><input type="email" id="email" name="email" value="<?= e(post('email')) ?>" required></div>
        <div class="form-group"><label for="password">Password</label><input type="password" id="password" name="password" required></div>
        <button class="btn btn-primary">Log in</button>
        <p>New here? <a href="signup.php">Sign up</a></p>
    </form>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>