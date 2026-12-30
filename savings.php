<?php
require 'db.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    if (isset($_POST['delete'])) {
        q('DELETE FROM other_income WHERE id = ? AND user_id = ?', [(int)$_POST['delete'], ME]);
    } elseif (is_numeric($_POST['amount'] ?? '') && $_POST['amount'] > 0) {
        q('INSERT INTO other_income (received_date, source, amount, money_time, user_id) VALUES (?,?,?,?,?)',
          [valid_date($_POST['received_date'] ?? ''), clean_text($_POST['source'] ?? '', 255, true), valid_money($_POST['amount']), valid_time($_POST['money_time'] ?? ''), ME]);
    }
    header('Location: savings.php'); exit;
}
$rows = q('SELECT * FROM other_income WHERE user_id = ' . ME . ' ORDER BY received_date DESC, money_time DESC, id DESC')->fetchAll();
$adding = isset($_GET['add']);
page_start($adding ? 'Add other income' : 'Savings');

if ($adding): ?>
<p class="back"><a href="savings.php">← Savings</a></p>
<h1>Add other income</h1>
<form class="card" method="post"><?= token() ?>
  <label>Date received <input type="date" name="received_date" required value="<?= date('Y-m-d') ?>"></label>
  <label>Time <input type="time" name="money_time" value="<?= date('H:i') ?>"></label>
  <label>Source <input name="source" maxlength="255" required></label>
  <label>Amount <input type="number" step="0.01" min="0.01" name="amount" required></label>
  <button>Save</button>
  <a class="btn ghost" href="savings.php">Cancel</a>
</form>
<?php page_end(); return; endif;

// savings month by month: job earnings (all jobs) + other income
$byMonth = [];
$blank = ['job' => 0, 'other' => 0];
foreach (q('SELECT id FROM jobs WHERE user_id = ' . ME)->fetchAll() as $j) {
    foreach (months($j['id']) as $m => $r) {
        $byMonth[$m] = $byMonth[$m] ?? $blank;
        $byMonth[$m]['job'] += $r['amount'];
    }
}
foreach ($rows as $r) {
    $m = substr($r['received_date'], 0, 7);
    $byMonth[$m] = $byMonth[$m] ?? $blank;
    $byMonth[$m]['other'] += $r['amount'];
}
krsort($byMonth);
$job = total($byMonth, 'job');
$other = total($byMonth, 'other');
?>
<div class="head">
  <div>
    <p class="back"><a href="index.php">← Home</a></p>
    <h1>Savings</h1>
  </div>
  <a class="btn" href="savings.php?add=1">+ Add other income</a>
</div>
<div class="grid">
  <div class="card"><div class="mute">Total savings</div><div class="big"><?= rs($job + $other) ?></div></div>
  <div class="card"><div class="mute">Job earnings</div><div class="big"><?= rs($job) ?></div></div>
  <div class="card"><div class="mute">Other income</div><div class="big"><?= rs($other) ?></div></div>
</div>
<div class="card"><h2>Savings by month</h2>
<?php if (!$byMonth): ?>
<p class="mute">Nothing saved yet.</p>
<?php else: ?>
<table><tr><th>Month</th><th>Job earnings</th><th>Other income</th><th>Saved</th></tr>
<?php foreach ($byMonth as $m => $r): ?>
<tr><td><?= date('M Y', strtotime("$m-01")) ?></td><td><?= rs($r['job']) ?></td><td><?= rs($r['other']) ?></td><td><b><?= rs($r['job'] + $r['other']) ?></b></td></tr>
<?php endforeach ?>
</table>
<?php endif ?>
</div>
<div class="card"><h2>Other income</h2>
<?php if (!$rows): ?>
<p class="mute">No other income yet.</p>
<?php else: ?>
<table><tr><th>Date</th><th>Time</th><th>Source</th><th>Amount</th><th></th></tr>
<?php foreach ($rows as $r): ?>
<tr><td><?= day($r['received_date']) ?></td><td><?= clock($r['money_time']) ?></td><td><?= h($r['source']) ?></td><td><?= rs($r['amount']) ?></td>
<td><form method="post" data-confirm="Delete this entry?"><?= token() ?><button name="delete" value="<?= $r['id'] ?>">Delete</button></form></td></tr>
<?php endforeach ?>
</table>
<?php endif ?>
</div>
<?php page_end();
