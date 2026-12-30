<?php
define('NO_LOGIN', true);
require 'db.php';
$login = q('SELECT * FROM app_login WHERE id = 1')->fetch();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $pass = $_POST['password'] ?? '';
    if (isset($_POST['logout'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: login.php'); exit;
    } elseif (!$login) {
        // the first password can only be chosen on the computer that runs the app
        if (!$isLocal) stop('Set the password on the computer that runs the app.', 403);
        if (strlen($pass) < 8) $error = 'Use at least 8 characters.';
        elseif ($pass !== ($_POST['again'] ?? '')) $error = 'The two passwords do not match.';
        else {
            q('INSERT INTO app_login (id, hash) VALUES (1, ?)', [password_hash($pass, PASSWORD_DEFAULT)]);
            $ok = true;
        }
    } elseif ($login['locked_until'] > time()) {
        $error = 'Too many wrong tries. Wait 5 minutes.';
    } elseif (password_verify($pass, $login['hash'])) {
        q('UPDATE app_login SET fails = 0, locked_until = 0 WHERE id = 1');
        $ok = true;
    } else {
        sleep(1);
        // 5 wrong tries lock the login for 5 minutes
        $fails = $login['fails'] + 1;
        q('UPDATE app_login SET fails = ?, locked_until = ? WHERE id = 1',
          [$fails >= 5 ? 0 : $fails, $fails >= 5 ? time() + 300 : 0]);
        $error = $fails >= 5 ? 'Too many wrong tries. Wait 5 minutes.' : 'Wrong password.';
    }
    if (!empty($ok)) {
        session_regenerate_id(true);
        $_SESSION['user'] = 1;
        $_SESSION['seen'] = time();
        header('Location: index.php'); exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Log in</title>
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>"></head><body>
<form class="card signin" method="post"><?= token() ?>
  <img src="logo.png" alt="">
  <h1><?= $login ? 'Log in' : 'Choose a password' ?></h1>
  <?php if ($error) echo '<p class="err">' . h($error) . '</p>'; ?>
  <label>Password <input type="password" name="password" required autofocus autocomplete="<?= $login ? 'current-password' : 'new-password' ?>"></label>
  <?php if (!$login): ?><label>Type it again <input type="password" name="again" required autocomplete="new-password"></label><?php endif ?>
  <button><?= $login ? 'Log in' : 'Save password' ?></button>
</form>
</body></html>
