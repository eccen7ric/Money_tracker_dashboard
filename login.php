<?php
define('NO_LOGIN', true);
require 'db.php';
require 'botguard.php';
$first = !q('SELECT COUNT(*) FROM app_users')->fetchColumn();
$signup = $first || isset($_GET['new']);
$error = '';
$name = strtolower(trim($_POST['username'] ?? ''));

function enter($id) {
    session_regenerate_id(true);
    $_SESSION['user'] = (int)$id;
    $_SESSION['seen'] = time();
    $_SESSION['welcome'] = 1;   // show the loading screen once
    header('Location: index.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $pass = $_POST['password'] ?? '';
    if (isset($_POST['logout'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php'); exit;
    }
    $blocked = bot_check();
    if ($blocked) {
        $error = $blocked;
    } elseif ($signup) {
        // the owner (first account) can only be made on the computer that runs the app
        if ($first && !$isLocal) stop('Create the first account on the computer that runs the app.', 403);
        $code = strtoupper(trim($_POST['invite'] ?? ''));
        if (!preg_match('/^[a-z0-9_]{3,30}$/D', $name)) $error = 'Username: 3 to 30 letters, numbers or _.';
        elseif (strlen($pass) < 8) $error = 'Password: at least 8 characters.';
        elseif ($pass !== ($_POST['again'] ?? '')) $error = 'The two passwords do not match.';
        elseif (!$first && ($code === '' || !q('SELECT 1 FROM app_users WHERE id = 1 AND invite = ?', [$code])->fetch())) {
            sleep(1);
            bot_log('fail');
            $error = 'That invite code is not valid.';
        }
        elseif (q('SELECT 1 FROM app_users WHERE username = ?', [$name])->fetch()) $error = 'That username is taken.';
        // each code works once
        elseif (!$first && !q('UPDATE app_users SET invite = NULL WHERE id = 1 AND invite = ?', [$code])->rowCount()) $error = 'That invite code is not valid.';
        else {
            q('INSERT INTO app_users (id, username, hash) VALUES (?,?,?)', [$first ? 1 : null, $name, password_hash($pass, PASSWORD_DEFAULT)]);
            enter($db->lastInsertId() ?: 1);
        }
    } else {
        $user = q('SELECT * FROM app_users WHERE username = ?', [$name])->fetch();
        if ($user && $user['locked_until'] > time()) {
            $error = 'Too many wrong tries. Wait 5 minutes.';
        } elseif ($user && password_verify($pass, $user['hash'])) {
            q('UPDATE app_users SET fails = 0, locked_until = 0 WHERE id = ?', [$user['id']]);
            bot_log('clear');
            enter($user['id']);
        } else {
            sleep(1);
            bot_log('fail');
            // 5 wrong tries lock that account for 5 minutes
            if ($user) {
                $fails = $user['fails'] + 1;
                q('UPDATE app_users SET fails = ?, locked_until = ? WHERE id = ?',
                  [$fails >= 5 ? 0 : $fails, $fails >= 5 ? time() + 300 : 0, $user['id']]);
            }
            $error = 'Wrong username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#f97a2f">
<link rel="apple-touch-icon" href="icon-192.png">
<title><?= $signup ? 'Sign up' : 'Log in' ?></title>
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>"></head><body>
<form class="card signin" method="post"><?= token() ?>
  <img src="logo.png" alt="">
  <h1><?= $signup ? 'Create account' : 'Log in' ?></h1>
  <?php if ($error) echo '<p class="err">' . h($error) . '</p>'; ?>
  <label>Username <input name="username" required autofocus maxlength="30" autocomplete="username" value="<?= h($name) ?>"></label>
  <label>Password <input type="password" name="password" required autocomplete="<?= $signup ? 'new-password' : 'current-password' ?>"></label>
  <?php if ($signup): ?><label>Type it again <input type="password" name="again" required autocomplete="new-password"></label><?php endif ?>
  <?php if ($signup && !$first): ?><label>Invite code <input name="invite" required autocomplete="off"></label><?php endif ?>
  <?php bot_fields(); ?>
  <button><?= $signup ? 'Create account' : 'Log in' ?></button>
  <?php if (!$first): ?><p><br><a href="login.php<?= $signup ? '' : '?new=1' ?>"><?= $signup ? 'I already have an account' : 'Create an account' ?></a></p><?php endif ?>
</form>
</body></html>
