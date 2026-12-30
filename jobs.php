<?php
require 'db.php';
$error = '';
$old = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $p = array_map('trim', $_POST);
    $hourly = ($p['pay_type'] ?? '') === 'hourly';
    $pay = $hourly ? ($p['hourly_rate'] ?? '') : ($p['monthly_salary'] ?? '');
    if (!in_array($p['pay_type'] ?? '', ['hourly', 'monthly'], true)) {
        $error = 'Choose the pay type.';
        $old = $p;
    } elseif (!is_numeric($pay) || $pay <= 0) {
        $error = 'Enter the ' . ($hourly ? 'hourly rate' : 'monthly salary') . '.';
        $old = $p;
    } else {
        q('INSERT INTO jobs (role, employer, start_date, pay_type, hourly_rate, monthly_salary,
                             default_entry_time, default_exit_time, user_id) VALUES (?,?,?,?,?,?,?,?,?)',
          [clean_text($p['role'] ?? '', 100, true), clean_text($p['employer'] ?? '', 100, true), valid_date($p['start_date'] ?? ''), $hourly ? 'hourly' : 'monthly',
           $hourly ? valid_money($pay) : null, $hourly ? null : valid_money($pay),
           valid_time($p['default_entry_time'] ?? ''), valid_time($p['default_exit_time'] ?? ''), ME]);
        header('Location: jobs.php'); exit;
    }
}
$jobs = q('SELECT * FROM jobs WHERE user_id = ' . ME . ' ORDER BY start_date DESC')->fetchAll();
$adding = isset($_GET['add']) || $error;
page_start($adding ? 'Add job' : 'Jobs');

if ($adding): ?>
<p class="back"><a href="jobs.php">← Jobs</a></p>
<h1>Add a job</h1>
<style>
  #job-form [hidden] { display: none !important; }
  #job-form label, #job-form button { animation: reveal .35s ease; }
  @keyframes reveal { from { opacity: 0; transform: translateY(-6px); } }
</style>
<form class="card" method="post" id="job-form"><?= token() ?>
  <?php if ($error) echo '<p class="err">' . h($error) . '</p>'; ?>
  <label>Role <input name="role" required value="<?= h($old['role'] ?? '') ?>"></label>
  <label>Employer <input name="employer" required value="<?= h($old['employer'] ?? '') ?>"></label>
  <label>Start date <input type="date" name="start_date" required value="<?= h($old['start_date'] ?? date('Y-m-d')) ?>"></label>
  <label>Pay type <select name="pay_type" required>
    <option value="">Choose…</option>
    <option value="hourly" <?= (($old['pay_type'] ?? '') === 'hourly') ? 'selected' : '' ?>>Hourly</option>
    <option value="monthly" <?= (($old['pay_type'] ?? '') === 'monthly') ? 'selected' : '' ?>>Fixed monthly salary</option>
  </select></label>
  <label>Hourly rate <input type="number" step="0.01" min="0.01" name="hourly_rate" value="<?= h($old['hourly_rate'] ?? '') ?>"></label>
  <label>Monthly salary <input type="number" step="0.01" min="0.01" name="monthly_salary" value="<?= h($old['monthly_salary'] ?? '') ?>"></label>
  <label>Usual entry time (optional) <input type="time" name="default_entry_time" value="<?= h($old['default_entry_time'] ?? '') ?>"></label>
  <label>Usual exit time (optional) <input type="time" name="default_exit_time" value="<?= h($old['default_exit_time'] ?? '') ?>"></label>
  <button>Add job</button>
  <a class="btn ghost" href="jobs.php">Cancel</a>
</form>
<script>
// show one box at a time; a box that has appeared stays visible
(() => {
  const form = document.getElementById('job-form'), f = form.elements;
  const box = el => el.closest('label');
  const button = form.querySelector('button');
  const rates = {hourly: f.hourly_rate, monthly: f.monthly_salary};

  [f.employer, f.start_date, f.pay_type, f.default_entry_time, f.default_exit_time]
    .forEach(el => box(el).hidden = true);
  button.hidden = true;

  function update() {
    // only the rate box that matches the pay type is shown and sent
    for (const [type, el] of Object.entries(rates)) {
      const chosen = f.pay_type.value === type;
      box(el).hidden = !chosen;
      el.disabled = !chosen;
      el.required = chosen;
    }
    const rate = rates[f.pay_type.value];
    const steps = [f.role, f.employer, f.start_date, f.pay_type];

    for (let i = 1; i < steps.length; i++) {
      if (steps[i - 1].value.trim() && !box(steps[i - 1]).hidden) box(steps[i]).hidden = false;
    }
    // until the earlier boxes have appeared, keep the rate box hidden
    if (box(f.pay_type).hidden) Object.values(rates).forEach(el => box(el).hidden = true);

    if (rate && !box(rate).hidden && Number(rate.value) > 0) {
      box(f.default_entry_time).hidden = false;
      button.hidden = false;
    }
    if (f.default_entry_time.value || f.default_exit_time.value) {
      box(f.default_entry_time).hidden = false;
      box(f.default_exit_time).hidden = false;
    }
  }

  form.addEventListener('input', update);
  form.addEventListener('change', update);
  window.addEventListener('pageshow', update);   // after using the Back button
  update();
})();
</script>
<?php page_end(); return; endif;

$earned = 0; $days = 0; $hours = 0;
$summaries = [];
foreach ($jobs as $j) {
    $m = months($j['id']);
    $summaries[$j['id']] = $m;
    $earned += total($m, 'amount');
    $days += total($m, 'days');
    $hours += total($m, 'hours');
}
?>
<div class="head">
  <div>
    <p class="back"><a href="index.php">← Home</a></p>
    <h1>Jobs</h1>
  </div>
  <a class="btn" href="jobs.php?add=1">+ Add job</a>
</div>
<div class="grid">
  <div class="card"><div class="mute">Earned</div><div class="big"><?= rs($earned) ?></div></div>
  <div class="card"><div class="mute">Days worked</div><div class="big"><?= (int)$days ?></div></div>
  <div class="card"><div class="mute">Hours worked</div><div class="big"><?= number_format($hours, 2) ?></div></div>
  <div class="card"><div class="mute">Jobs</div><div class="big"><?= count($jobs) ?></div></div>
</div>
<?php foreach (['Current job' => true, 'Recent jobs' => false] as $title => $current): ?>
<h2><?= $title ?></h2>
<div class="grid">
<?php $found = false;
foreach ($jobs as $j) {
    if (($j['end_date'] === null) !== $current) continue;
    $found = true;
    $m = $summaries[$j['id']]; ?>
    <a class="card" href="job.php?id=<?= $j['id'] ?>">
      <b><?= h($j['role']) ?></b><div><?= h($j['employer']) ?></div>
      <div class="mute"><?= day($j['start_date']) ?> – <?= $j['end_date'] ? day($j['end_date']) : 'now' ?></div>
      <div class="big"><?= rs(total($m, 'amount')) ?></div>
      <div class="mute">total earned</div>
      <span class="hint">Job log</span>
    </a>
<?php }
if (!$found) echo '<p class="mute">None yet.</p>';
echo '</div>';
endforeach;
page_end();
