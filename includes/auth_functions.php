<?php
/* Login, sign up and roles. Include this before any HTML is printed. */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db.php';

function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_ok(): bool { return is_string($_POST['csrf'] ?? null) && hash_equals(csrf_token(), $_POST['csrf']); }
function post(string $k): string { return is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : ''; }

function auth_query(string $sql, array $p): ?array {
    global $conn;
    $s = $conn->prepare($sql);
    $s->execute($p);
    $r = $s->get_result();
    return $r ? $r->fetch_assoc() : null;
}

/** Saves the logged-in user in the session, in the format header.php expects. */
function start_user_session(int $id): void {
    $u = auth_query("SELECT first_name, last_name,
            EXISTS (SELECT 1 FROM player WHERE user_id = u.user_id) AS player,
            EXISTS (SELECT 1 FROM turf_owner WHERE user_id = u.user_id) AS owner,
            EXISTS (SELECT 1 FROM organiser WHERE user_id = u.user_id) AS organiser
        FROM user u WHERE user_id = ?", [$id]);
    session_regenerate_id(true);               // stops session fixation
    $_SESSION['user_id']    = $id;
    $_SESSION['first_name'] = $u['first_name'];
    $_SESSION['last_name']  = $u['last_name'];
    $_SESSION['roles']      = array_values(array_filter(['player', 'owner', 'organiser'], fn($r) => $u[$r]));
}

function login_user(string $email, string $password): bool {
    $u = auth_query('SELECT user_id, password_hash FROM user WHERE email = ?', [$email]);
    if (!$u || !password_verify($password, $u['password_hash'])) return false;
    start_user_session((int) $u['user_id']);
    return true;
}

/** Creates the user and their role rows. Returns a list of problems; empty means success. */
function register_user(array $f, array $roles): array {
    global $conn;
    $errors = [];
    foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $k => $label)
        if ($f[$k] === '' || mb_strlen($f[$k]) > 50) $errors[] = "$label is required (up to 50 characters).";
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL) || strlen($f['email']) > 100) $errors[] = 'Enter a valid email address.';
    if ($f['phone'] !== '' && !preg_match('/^\+?[0-9 -]{6,20}$/', $f['phone'])) $errors[] = 'Enter a valid phone number.';
    if (strlen($f['password']) < 8 || strlen($f['password']) > 72) $errors[] = 'Use a password of 8 to 72 characters.';
    if ($f['password'] !== $f['confirm']) $errors[] = 'The two passwords do not match.';
    if (!$roles) $errors[] = 'Choose at least one role.';
    if (in_array('player', $roles, true) && !in_array($f['skill_level'], ['BEGINNER', 'INTERMEDIATE', 'ADVANCED'], true))
        $errors[] = 'Choose your skill level.';
    if (in_array('owner', $roles, true) && ($f['business_name'] === '' || mb_strlen($f['business_name']) > 100))
        $errors[] = 'Turf owners need a business name (up to 100 characters).';
    if (in_array('organiser', $roles, true) && ($f['org_name'] === '' || mb_strlen($f['org_name']) > 100))
        $errors[] = 'Organisers need an organisation name (up to 100 characters).';
    if ($errors) return $errors;

    $conn->begin_transaction();
    try {
        auth_query('INSERT INTO user (first_name, last_name, email, phone, password_hash) VALUES (?, ?, ?, ?, ?)',
            [$f['first_name'], $f['last_name'], $f['email'], $f['phone'] ?: null, password_hash($f['password'], PASSWORD_DEFAULT)]);
        $id = (int) $conn->insert_id;
        if (in_array('player', $roles, true))    auth_query('INSERT INTO player (user_id, skill_level) VALUES (?, ?)', [$id, $f['skill_level']]);
        if (in_array('owner', $roles, true))     auth_query('INSERT INTO turf_owner (user_id, business_name) VALUES (?, ?)', [$id, $f['business_name']]);
        if (in_array('organiser', $roles, true)) auth_query('INSERT INTO organiser (user_id, org_name) VALUES (?, ?)', [$id, $f['org_name']]);
        $conn->commit();
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        // 1062 = duplicate value; email is the only one a visitor can repeat
        return [$ex->getCode() === 1062 ? 'That email already has an account. Log in instead.' : 'Could not create the account. Please try again.'];
    }
    start_user_session($id);
    return [];
}

/** Sends the user back to the page they wanted, or to the page for their role. */
function redirect_after_login(): void {
    $to = $_SESSION['after_login'] ?? null;
    unset($_SESSION['after_login']);
    if (!$to) {
        $roles = $_SESSION['roles'];
        $to = 'find_turf.php';
        if (in_array('organiser', $roles, true)) $to = 'my_tournaments.php';
        if (in_array('owner', $roles, true) && is_file(__DIR__ . '/../owner_dashboard.php')) $to = 'owner_dashboard.php';
    }
    header("Location: $to");
    exit;
}

/** For player-only pages. Returns the player's user_id. */
function require_player(): int {
    if (empty($_SESSION['user_id'])) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'];
        $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in to continue.'];
        header('Location: login.php');
        exit;
    }
    if (!in_array('player', $_SESSION['roles'] ?? [], true)) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Only players can book courts.'];
        header('Location: find_turf.php');
        exit;
    }
    return (int) $_SESSION['user_id'];
}
