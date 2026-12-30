<?php
require 'db.php';
$job = get_job($_GET['id'] ?? 0);
$id = $job['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    if (($_POST['end_date'] ?? '') !== '') {
        $end = valid_date($_POST['end_date']);
        if ($end < $job['start_date']) stop('The last working day cannot be before the start date.');
        q('UPDATE jobs SET end_date = ? WHERE id = ?', [$end, $id]);
    }
    if (($_POST['month'] ?? '') !== '' && ($_POST['amount'] ?? '') !== '') {
        q('INSERT INTO salaries (job_id, salary_month, amount) VALUES (?,?,?)
           ON DUPLICATE KEY UPDATE amount = VALUES(amount)',
          [$id, valid_date($_POST['month'] . '-01'), valid_money($_POST['amount'])]);
    }
    header("Location: job.php?id=$id"); exit;
}
$months = months($id);
$logs = q('SELECT * FROM work_logs WHERE job_id = ? ORDER BY work_date DESC', [$id])->fetchAll();
$days = total($months, 'days');
$hours = total($months, 'hours');
$amounts = array_filter(array_column($months, 'amount'));
$max = $amounts ? max($amounts) : 1;
$paying = $job['pay_type'] === 'monthly' && isset($_GET['pay']);
page_start($job['role']);
?>
<p class="back"><a href="jobs.php">← Jobs</a></p>
<div class="head">
  <h1><?= h($job['role']) ?></h1>
  <div>
    <a class="btn" href="log.php?job=<?= $id ?>">+ Add log</a>
    <?php if ($job['pay_type'] === 'monthly' && !$paying): ?><a class="btn" href="job.php?id=<?= $id ?>&pay=1">+ Record salary</a><?php endif ?>
  </div>
</div>
<p class="mute"><?= h($job['employer']) ?> · <?= day($job['start_date']) ?> – <?= $job['end_date'] ? day($job['end_date']) : 'now' ?> ·
<?= $job['pay_type'] === 'hourly' ? rs($job['hourly_rate']) . ' per hour' : rs($job['monthly_salary']) . ' per month' ?></p>

<div class="grid">
  <div class="card"><div class="mute">Total earned</div><div class="big"><?= rs(total($months, 'amount')) ?></div></div>
  <div class="card"><div class="mute">Days worked</div><div class="big"><?= (int)$days ?></div></div>
  <div class="card"><div class="mute">Hours worked</div><div class="big"><?= number_format($hours, 2) ?></div></div>
  <div class="card"><div class="mute">Average hours a day</div><div class="big"><?= $days ? number_format($hours / $days, 2) : '-' ?></div></div>
</div>

<div class="card"><h2>Monthly earnings</h2>
<table><tr><th>Month</th><th>Days</th><th>Hours</th><th>Salary</th><th style="width:40%"></th></tr>
<?php foreach ($months as $m => $r): ?>
<tr><td><?= date('M Y', strtotime("$m-01")) ?></td><td><?= h($r['days']) ?></td><td><?= h($r['hours']) ?></td>
<td><?= rs($r['amount']) ?></td><td><div class="bar" style="width:<?= round(100 * $r['amount'] / $max) ?>%"></div></td></tr>
<?php endforeach ?>
</table>
<?php if (!$months) echo '<p class="mute">Nothing recorded yet.</p>'; ?>
</div>

<?php if ($paying): ?>
<form class="card" method="post"><?= token() ?><h2>Salary received</h2>
  <label>Month <input type="month" name="month" required value="<?= date('Y-m') ?>"></label>
  <label>Amount <input type="number" step="0.01" name="amount" required value="<?= h($job['monthly_salary']) ?>"></label>
  <button>Save salary</button>
  <a class="btn ghost" href="job.php?id=<?= $id ?>">Cancel</a>
</form>
<?php endif ?>

<div class="card"><h2>Log</h2>
<table><tr><th>Date</th><th>Worked</th><th>Entry</th><th>Exit</th><th>Hours</th><th>Earnings</th><th></th></tr>
<?php foreach ($logs as $l): ?>
<tr><td><?= date('D, d M Y', strtotime($l['work_date'])) ?></td>
<td><?= $l['worked'] ? '<span class="ok">✓</span>' : 'Absent' ?></td>
<td><?= $l['entry_time'] ? date('g:i A', strtotime($l['entry_time'])) : '' ?></td><td><?= $l['exit_time'] ? date('g:i A', strtotime($l['exit_time'])) : '' ?></td>
<td><?= h($l['hours']) ?></td><td><?= $job['pay_type'] === 'hourly' ? rs($l['earnings']) : '-' ?></td>
<td><a href="log.php?job=<?= $id ?>&date=<?= $l['work_date'] ?>">Edit</a></td></tr>
<?php endforeach ?>
</table></div>

<?php if (!$job['end_date']): ?>
<details class="card"><summary>I have left this job</summary>
  <form method="post"><?= token() ?><label>Last working day <input type="date" name="end_date" required></label><button>Move to recent jobs</button></form>
</details>
<?php endif;
page_end();
