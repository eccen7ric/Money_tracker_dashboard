<?php
require 'db.php';
if (!OWNER) stop('Only the owner can invite people.', 403);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    q('UPDATE app_users SET invite = ? WHERE id = 1', [strtoupper(bin2hex(random_bytes(5)))]);
    header('Location: invite.php'); exit;
}
$code = q('SELECT invite FROM app_users WHERE id = 1')->fetchColumn();
page_start('Invite');
?>
<h1>Invite someone</h1>
<div class="card">
  <?php if ($code): ?>
    <p class="mute">Send this code to one person. It works once.</p>
    <div class="invite"><?= h($code) ?></div>
    <p>They open the app, choose <b>Create an account</b> and type the code. They cannot see your data.</p>
  <?php else: ?>
    <p>Create a code for each new person.</p>
  <?php endif ?>
  <form method="post"><?= token() ?><button><?= $code ? 'Replace with a new code' : 'Create invite code' ?></button></form>
</div>
<?php page_end();
