<?php
require 'db.php';
$cats = ['Travel', 'Food', 'Drink', 'Coffee', 'Snacks', 'Stationery', 'Other'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    if (isset($_POST['delete'])) {
        q('DELETE FROM expenses WHERE id = ? AND user_id = ?', [(int)$_POST['delete'], ME]);
    } elseif (is_numeric($_POST['amount'] ?? '') && $_POST['amount'] > 0 && in_array($_POST['category'] ?? '', $cats, true)) {
        q('INSERT INTO expenses (expense_date, category, description, amount, money_time, user_id) VALUES (?,?,?,?,?,?)',
          [valid_date($_POST['expense_date'] ?? ''), $_POST['category'], clean_text($_POST['description'] ?? '', 255), valid_money($_POST['amount']), valid_time($_POST['money_time'] ?? ''), ME]);
    }
    header('Location: expenses.php'); exit;
}
$rows = q('SELECT * FROM expenses WHERE user_id = ' . ME . ' ORDER BY expense_date DESC, money_time DESC, id DESC')->fetchAll();
$adding = isset($_GET['add']);
page_start($adding ? 'Add expense' : 'Expenses');

if ($adding): ?>
<p class="back"><a href="expenses.php">← Expenses</a></p>
<h1>Add expense</h1>
<form class="card" method="post"><?= token() ?>
  <label>Date <input type="date" name="expense_date" required value="<?= date('Y-m-d') ?>"></label>
  <label>Time <input type="time" name="money_time" value="<?= date('H:i') ?>"></label>
  <label>Category <select name="category"><?php foreach ($cats as $c) echo "<option>$c</option>"; ?></select></label>
  <label>Description <input name="description" maxlength="255"></label>
  <label>Amount <input type="number" step="0.01" min="0.01" name="amount" required></label>
  <button>Save</button>
  <a class="btn ghost" href="expenses.php">Cancel</a>
</form>
<?php page_end(); return; endif;

$ym = date('Y-m');
$monthTotal = 0;
$byCat = [];
foreach ($rows as $r) {
    if (strncmp($r['expense_date'], $ym, 7) === 0) $monthTotal += $r['amount'];
    $byCat[$r['category']] = ($byCat[$r['category']] ?? 0) + $r['amount'];
}
arsort($byCat);
$top = $byCat ? array_key_first($byCat) : null;
$maxCat = $byCat ? max($byCat) : 1;
?>
<div class="head">
  <div>
    <p class="back"><a href="index.php">← Home</a></p>
    <h1>Expenses</h1>
  </div>
  <a class="btn" href="expenses.php?add=1">+ Add expense</a>
</div>
<div class="grid">
  <div class="card"><div class="mute">Total spent</div><div class="big"><?= rs(array_sum(array_column($rows, 'amount'))) ?></div></div>
  <div class="card"><div class="mute">This month</div><div class="big"><?= rs($monthTotal) ?></div></div>
  <div class="card"><div class="mute">Entries</div><div class="big"><?= count($rows) ?></div></div>
  <div class="card"><div class="mute">Top category</div><div class="big" style="font-size:22px"><?= $top ? h($top) : '—' ?></div><?php if ($top): ?><div class="mute"><?= rs($byCat[$top]) ?></div><?php endif ?></div>
</div>
<div class="card"><h2>By category</h2>
<?php if (!$byCat) echo '<p class="mute">Nothing spent yet.</p>';
foreach ($byCat as $name => $total): ?>
  <div class="mute" style="margin-top:10px"><?= h($name) ?> · <?= rs($total) ?></div>
  <div class="bar" style="width:<?= max(2, round(100 * $total / $maxCat)) ?>%"></div>
<?php endforeach ?>
</div>
<div class="card"><h2>Entries</h2>
<?php if (!$rows): ?>
<p class="mute">No expenses yet.</p>
<?php else: ?>
<table><tr><th>Date</th><th>Time</th><th>Category</th><th>Description</th><th>Amount</th><th></th></tr>
<?php foreach ($rows as $r): ?>
<tr><td><?= day($r['expense_date']) ?></td><td><?= clock($r['money_time']) ?></td><td><?= h($r['category']) ?></td><td><?= h($r['description']) ?></td><td><?= rs($r['amount']) ?></td>
<td><form method="post" data-confirm="Delete this entry?"><?= token() ?><button name="delete" value="<?= $r['id'] ?>">Delete</button></form></td></tr>
<?php endforeach ?>
</table>
<?php endif ?>
</div>
<?php page_end();
