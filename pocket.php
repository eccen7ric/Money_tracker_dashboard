<?php
require 'db.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    if (isset($_POST['delete'])) {
        q('DELETE FROM pocket_money WHERE id = ? AND user_id = ?', [(int)$_POST['delete'], ME]);
    } elseif (is_numeric($_POST['amount'] ?? '') && $_POST['amount'] > 0) {
        q('INSERT INTO pocket_money (received_date, amount, money_time, user_id) VALUES (?,?,?,?)', [valid_date($_POST['received_date'] ?? ''), valid_money($_POST['amount']), valid_time($_POST['money_time'] ?? ''), ME]);
    }
    header('Location: pocket.php'); exit;
}
$rows = q('SELECT * FROM pocket_money WHERE user_id = ' . ME . ' ORDER BY received_date DESC, money_time DESC, id DESC')->fetchAll();
$adding = isset($_GET['add']);
page_start($adding ? 'Add pocket money' : 'Pocket money');

if ($adding): ?>
<p class="back"><a href="pocket.php">← Pocket money</a></p>
<h1>Add pocket money</h1>
<form class="card" method="post"><?= token() ?>
  <label>Date received <input type="date" name="received_date" required value="<?= date('Y-m-d') ?>"></label>
  <label>Time <input type="time" name="money_time" value="<?= date('H:i') ?>"></label>
  <label>Amount <input type="number" step="0.01" min="0.01" name="amount" required></label>
  <button>Save</button>
  <a class="btn ghost" href="pocket.php">Cancel</a>
</form>
<?php page_end(); return; endif;

$ym = date('Y-m');
$monthTotal = 0;
$byMonth = [];
foreach ($rows as $r) {
    if (strncmp($r['received_date'], $ym, 7) === 0) $monthTotal += $r['amount'];
    $m = substr($r['received_date'], 0, 7);
    $byMonth[$m] = ($byMonth[$m] ?? 0) + $r['amount'];
}
krsort($byMonth);
$maxMonth = $byMonth ? max($byMonth) : 1;
?>
<div class="head">
  <div>
    <p class="back"><a href="index.php">← Home</a></p>
    <h1>Pocket money</h1>
  </div>
  <a class="btn" href="pocket.php?add=1">+ Add pocket money</a>
</div>
<div class="grid">
  <div class="card"><div class="mute">Total received</div><div class="big"><?= rs(array_sum(array_column($rows, 'amount'))) ?></div></div>
  <div class="card"><div class="mute">This month</div><div class="big"><?= rs($monthTotal) ?></div></div>
  <div class="card"><div class="mute">Times received</div><div class="big"><?= count($rows) ?></div></div>
</div>
<div class="card"><h2>By month</h2>
<?php if (!$byMonth) echo '<p class="mute">Nothing received yet.</p>';
foreach ($byMonth as $m => $total): ?>
  <div class="mute" style="margin-top:10px"><?= date('M Y', strtotime($m . '-01')) ?> · <?= rs($total) ?></div>
  <div class="bar" style="width:<?= max(2, round(100 * $total / $maxMonth)) ?>%"></div>
<?php endforeach ?>
</div>
<div class="card"><h2>Entries</h2>
<?php if (!$rows): ?>
<p class="mute">No pocket money yet.</p>
<?php else: ?>
<table><tr><th>Date</th><th>Time</th><th>Amount</th><th></th></tr>
<?php foreach ($rows as $r): ?>
<tr><td><?= day($r['received_date']) ?></td><td><?= clock($r['money_time']) ?></td><td><?= rs($r['amount']) ?></td>
<td><form method="post" data-confirm="Delete this entry?"><?= token() ?><button name="delete" value="<?= $r['id'] ?>">Delete</button></form></td></tr>
<?php endforeach ?>
</table>
<?php endif ?>
</div>
<?php page_end();
