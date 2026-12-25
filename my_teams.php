<?php
/* Feature 11 (Person D): a player's teams. Create a team, add and remove players,
   and see each team's tournament requests. */
if (session_status() === PHP_SESSION_NONE) session_start();
require __DIR__ . '/includes/team_functions.php';

if (empty($_SESSION['user_id'])) {
    $_SESSION['flash'] = ['type' => 'info', 'text' => 'Log in as a player to see your teams.'];
    header('Location: login.php');
    exit;
}
if (!in_array('player', $_SESSION['roles'] ?? [], true)) {
    $_SESSION['flash'] = ['type' => 'error', 'text' => 'Only player accounts can have teams.'];
    header('Location: tournaments.php');
    exit;
}

$me = (int) $_SESSION['user_id'];
$create_error = '';
$create_name  = '';

/* ---------- handle the three forms on this page ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $team_id = (int) ($_POST['team_id'] ?? 0);
    $back    = 'my_teams.php' . ($team_id ? '#team-' . $team_id : '');

    if ($action === 'create_team') {
        $create_name = trim($_POST['team_name'] ?? '');
        if ($create_name === '') {
            $create_error = 'Enter a name for your team.';
        } elseif (mb_strlen($create_name) > 100) {
            $create_error = 'Keep the name under 100 characters.';
        } elseif (team_name_taken($create_name)) {
            $create_error = 'A team called ' . $create_name . ' already exists. Pick another name.';
        } else {
            $new_id = create_team($create_name, $me);
            $_SESSION['flash'] = ['type' => 'success', 'text' => $create_name . ' is created and you are its captain. Add your players below.'];
            header('Location: my_teams.php#team-' . $new_id);
            exit;
        }
    } else {
        // adding or removing players: only the captain of that team may do it
        $team = get_team($team_id);
        if (!$team || (int) $team['captain_id'] !== $me) {
            $_SESSION['flash'] = ['type' => 'error', 'text' => 'Only the captain can change this team.'];
            header('Location: my_teams.php');
            exit;
        }

        if ($action === 'add_member') {
            $email  = trim($_POST['email'] ?? '');
            $player = $email !== '' ? find_player_by_email($email) : null;

            if ($email === '') {
                $flash = ['type' => 'error', 'text' => 'Enter the email of the player you want to add.'];
            } elseif (!$player) {
                $flash = ['type' => 'error', 'text' => 'No player account uses ' . $email . '. Check the email, or ask them to sign up as a player.'];
            } elseif (is_team_member($team_id, (int) $player['user_id'])) {
                $flash = ['type' => 'warning', 'text' => $player['first_name'] . ' is already in ' . $team['team_name'] . '.'];
            } else {
                add_team_member($team_id, (int) $player['user_id']);
                $flash = ['type' => 'success', 'text' => $player['first_name'] . ' ' . $player['last_name'] . ' added to ' . $team['team_name'] . '.'];
            }
            $_SESSION['team_msg'] = $flash + ['team_id' => $team_id];
            header('Location: ' . $back);
            exit;
        }

        if ($action === 'remove_member') {
            $player_id = (int) ($_POST['player_id'] ?? 0);
            if ($player_id === $me) {
                $msg = ['type' => 'error', 'text' => 'The captain cannot be removed from the team.'];
            } else {
                remove_team_member($team_id, $player_id);
                $msg = ['type' => 'success', 'text' => 'Player removed from ' . $team['team_name'] . '.'];
            }
            $_SESSION['team_msg'] = $msg + ['team_id' => $team_id];
            header('Location: ' . $back);
            exit;
        }
    }
}

$teams = get_player_teams($me);

// a message about adding or removing a player is shown inside that team's box
$team_msg = $_SESSION['team_msg'] ?? null;
unset($_SESSION['team_msg']);

$status_badge = ['PENDING' => 'badge-pending', 'APPROVED' => 'badge-approved', 'REJECTED' => 'badge-rejected'];
$status_label = ['PENDING' => 'Waiting for organiser', 'APPROVED' => 'Approved', 'REJECTED' => 'Rejected'];

$page_title  = 'My teams';
$active_page = 'teams';
$extra_css   = 'tournament.css';
include __DIR__ . '/includes/header.php';
?>

<div class="container">

    <div class="page-header">
        <div>
            <h1>My teams</h1>
            <p>Teams you play for. Captains add players here and enter their team into tournaments.</p>
        </div>
    </div>

    <form class="panel create-team" method="post" action="my_teams.php" novalidate>
        <input type="hidden" name="action" value="create_team">
        <div class="form-group">
            <label for="team_name">Create a team</label>
            <div class="inline-form">
                <input type="text" id="team_name" name="team_name" maxlength="100"
                       class="<?= $create_error ? 'is-invalid' : '' ?>"
                       value="<?= e($create_name) ?>" placeholder="Team name, for example Banani Blasters">
                <button class="btn btn-primary" type="submit">Create team</button>
            </div>
            <?php if ($create_error): ?><div class="field-error"><?= e($create_error) ?></div><?php endif; ?>
            <div class="form-hint">You become the captain. You can then add players by their email.</div>
        </div>
    </form>

    <?php if (empty($teams)): ?>

        <div class="empty-state">
            <h3>You are not in a team yet</h3>
            <p>Create one above, or ask a captain to add you using your account email.</p>
        </div>

    <?php else: ?>

        <?php foreach ($teams as $team):
            $is_captain = (int) $team['captain_id'] === $me;
            $members    = get_team_members((int) $team['team_id']);
            $regs       = get_team_registrations((int) $team['team_id']);
        ?>
            <section class="panel team-panel" id="team-<?= (int) $team['team_id'] ?>">
                <div class="team-head">
                    <div>
                        <h2><?= e($team['team_name']) ?></h2>
                        <p class="text-muted text-small">
                            <?= (int) $team['squad_size'] ?> <?= (int) $team['squad_size'] === 1 ? 'player' : 'players' ?>,
                            captain <?= e($team['captain']) ?>
                        </p>
                    </div>
                    <?php if ($is_captain): ?>
                        <span class="badge badge-confirmed">You are the captain</span>
                    <?php endif; ?>
                </div>

                <?php if ($team_msg && (int) $team_msg['team_id'] === (int) $team['team_id']): ?>
                    <div class="alert alert-<?= e($team_msg['type']) ?>"><?= e($team_msg['text']) ?></div>
                <?php endif; ?>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Player</th><th>Skill</th><th>Joined</th><?php if ($is_captain): ?><th class="actions"></th><?php endif; ?></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($members as $m): ?>
                                <tr>
                                    <td>
                                        <?= e($m['first_name'] . ' ' . $m['last_name']) ?>
                                        <?php if ((int) $m['user_id'] === (int) $team['captain_id']): ?><span class="chip">Captain</span><?php endif; ?>
                                    </td>
                                    <td><?= e(ucfirst(strtolower($m['skill_level']))) ?></td>
                                    <td><?= e(format_date($m['joined_on'])) ?></td>
                                    <?php if ($is_captain): ?>
                                        <td class="actions">
                                            <?php if ((int) $m['user_id'] !== $me): ?>
                                                <form method="post" action="my_teams.php">
                                                    <input type="hidden" name="action" value="remove_member">
                                                    <input type="hidden" name="team_id" value="<?= (int) $team['team_id'] ?>">
                                                    <input type="hidden" name="player_id" value="<?= (int) $m['user_id'] ?>">
                                                    <button class="btn btn-outline btn-sm" type="submit">Remove</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($is_captain): ?>
                    <form class="add-member" method="post" action="my_teams.php">
                        <input type="hidden" name="action" value="add_member">
                        <input type="hidden" name="team_id" value="<?= (int) $team['team_id'] ?>">
                        <label for="email-<?= (int) $team['team_id'] ?>">Add a player</label>
                        <div class="inline-form">
                            <input type="email" id="email-<?= (int) $team['team_id'] ?>" name="email" placeholder="Their account email">
                            <button class="btn btn-secondary" type="submit">Add player</button>
                        </div>
                    </form>
                <?php endif; ?>

                <h3 class="team-subhead">Tournaments</h3>
                <?php if (empty($regs)): ?>
                    <p class="text-muted">
                        Not entered in any tournament yet.
                        <?php if ($is_captain): ?><a href="tournaments.php?open_only=1">Find a tournament to enter</a>.<?php endif; ?>
                    </p>
                <?php else: ?>
                    <ul class="reg-list">
                        <?php foreach ($regs as $r): ?>
                            <li>
                                <a href="tournament.php?id=<?= (int) $r['tournament_id'] ?>"><?= e($r['t_name']) ?></a>
                                <span class="text-muted text-small"><?= e($r['sport']) ?>, starts <?= e(format_date($r['start_date'])) ?></span>
                                <span class="badge <?= $status_badge[$r['reg_status']] ?>"><?= e($status_label[$r['reg_status']]) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

    <?php endif; ?>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
