<?php
require 'db.php';
$type = $_GET['type'] ?? 'all';
if (!in_array($type, ['all', 'in', 'out'], true)) $type = 'all';
$month = $_GET['month'] ?? 'all';
if (!preg_match('/^\d{4}-\d{2}$/D', $month)) $month = 'all';

// job earnings, salaries and other income are left out here; they are on the Jobs and Savings pages
$all = array_filter(ledger(), fn($r) => !in_array($r['what'], ['Job earnings', 'Salary', 'Other income'], true));
$months = array_unique(array_map(fn($r) => substr($r['d'], 0, 7), $all));
$rows = array_filter($all, fn($r) => $month === 'all' || substr($r['d'], 0, 7) === $month);
$in = array_sum(array_column(array_filter($rows, fn($r) => $r['kind'] === 'in'), 'amount'));
$out = array_sum(array_column(array_filter($rows, fn($r) => $r['kind'] === 'out'), 'amount'));
$days = [];
foreach ($rows as $r) if ($type === 'all' || $r['kind'] === $type) $days[$r['d']][] = $r;
page_start('Transactions');
?>
<h1>Transactions</h1>
<div class="grid">
  <div class="card"><div class="mute">Money in</div><div class="big ok"><?= rs($in) ?></div></div>
  <div class="card"><div class="mute">Spent</div><div class="big out"><?= rs($out) ?></div></div>
  <div class="card"><div class="mute">Difference</div><div class="big"><?= rs($in - $out) ?></div></div>
</div>
<div class="filters">
  <?php foreach (['all' => 'All', 'in' => 'Money in', 'out' => 'Spent'] as $k => $name): ?>
    <a class="btn <?= $k === $type ? 'dark' : 'ghost' ?>" href="transactions.php?type=<?= $k ?>&month=<?= $month ?>"><?= $name ?></a>
  <?php endforeach ?>
  <select aria-label="Month" onchange="(window.go || (u => location.href = u))('transactions.php?type=<?= $type ?>&month=' + this.value)">
    <option value="all">All months</option>
    <?php foreach ($months as $m): ?><option value="<?= h($m) ?>"<?= $m === $month ? ' selected' : '' ?>><?= date('F Y', strtotime("$m-01")) ?></option><?php endforeach ?>
  </select>
</div>
<div class="card">
<?php if (!$days) echo '<p class="mute">No transactions.</p>';
foreach ($days as $d => $list): ?>
  <div class="day"><?= date('D, d M Y', strtotime($d)) ?></div>
  <?php foreach ($list as $r): ?>
  <div class="item"><span class="avatar"><?= h(substr($r['what'], 0, 1)) ?></span>
    <span><b><?= h($r['what']) ?></b><small><?= h(implode(' · ', array_filter([clock($r['t']), $r['note']], 'strlen'))) ?></small></span>
    <span class="amount <?= $r['kind'] === 'in' ? 'ok' : 'out' ?>"><?= ($r['kind'] === 'in' ? '+' : '−') . rs($r['amount']) ?></span></div>
  <?php endforeach ?>
<?php endforeach ?>
</div>
<?php page_end();
