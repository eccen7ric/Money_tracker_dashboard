<?php
require 'db.php';

$spent  = (float)q('SELECT COALESCE(SUM(amount),0) FROM expenses')->fetchColumn();
$pocket = (float)q('SELECT COALESCE(SUM(amount),0) FROM pocket_money')->fetchColumn();
$other  = (float)q('SELECT COALESCE(SUM(amount),0) FROM other_income')->fetchColumn();
$jobs   = q('SELECT * FROM jobs ORDER BY start_date DESC')->fetchAll();

// totals per month across all jobs, pocket money and expenses
$earned = 0; $days = 0; $hours = 0; $byMonth = [];
$blank = ['job' => 0, 'pocket' => 0, 'spent' => 0];
foreach ($jobs as $j) {
    foreach (months($j['id']) as $m => $r) {
        $earned += $r['amount']; $days += $r['days']; $hours += $r['hours'];
        $byMonth[$m] = $byMonth[$m] ?? $blank;
        $byMonth[$m]['job'] += $r['amount'];
    }
}
foreach (['pocket' => ['pocket_money', 'received_date'], 'spent' => ['expenses', 'expense_date']] as $key => [$table, $col]) {
    foreach (q("SELECT DATE_FORMAT($col, '%Y-%m') AS m, SUM(amount) AS total FROM $table GROUP BY m") as $r) {
        $byMonth[$r['m']] = $byMonth[$r['m']] ?? $blank;
        $byMonth[$r['m']][$key] = (float)$r['total'];
    }
}
ksort($byMonth);
$cats  = q('SELECT category, SUM(amount) AS total FROM expenses GROUP BY category ORDER BY total DESC')->fetchAll();
$daily = q('SELECT expense_date AS d, SUM(amount) AS total FROM expenses GROUP BY expense_date ORDER BY d')->fetchAll();

// calendar
$month = $_GET['month'] ?? date('Y-m');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) $month = date('Y-m');
$first = strtotime("$month-01");
$cal = [];
$range = [$month . '-01', date('Y-m-t', $first)];
foreach (q('SELECT work_date AS d, SUM(earnings) AS v FROM work_logs WHERE worked = 1 AND work_date BETWEEN ? AND ? GROUP BY work_date', $range) as $r) { $cal[$r['d']]['worked'] = true; $cal[$r['d']]['earned'] = $r['v']; }

page_start('Dashboard');
?>
<h1>Dashboard</h1>
<div class="grid">
  <div class="card"><div class="mute">Cash in hand</div><div class="big"><?= rs($OPENING_CASH + $pocket - $spent) ?></div></div>
  <a class="card" href="expenses.php"><div class="mute">Total spent</div><div class="big"><?= rs($spent) ?></div><span class="hint">Expenses</span></a>
  <a class="card" href="pocket.php"><div class="mute">Pocket money received</div><div class="big"><?= rs($pocket) ?></div><span class="hint">Pocket money</span></a>
  <a class="card" href="savings.php"><div class="mute">Savings</div><div class="big"><?= rs($earned + $other) ?></div><span class="hint">Savings</span></a>
  <a class="card" href="jobs.php"><div class="mute">Job earnings</div><div class="big"><?= rs($earned) ?></div><span class="hint">Jobs</span></a>
  <a class="card" href="jobs.php"><div class="mute">Days worked</div><div class="big"><?= (int)$days ?></div><span class="hint">Jobs</span></a>
  <a class="card" href="jobs.php"><div class="mute">Hours worked</div><div class="big"><?= number_format($hours, 2) ?></div><span class="hint">Jobs</span></a>
<?php $current = array_filter($jobs, function ($j) { return $j['end_date'] === null; });
foreach ($current as $j): ?>
  <a class="card" href="job.php?id=<?= $j['id'] ?>">
    <div class="mute">Current job</div>
    <div class="big" style="font-size:22px"><?= h($j['role']) ?></div>
    <div class="mute"><?= h($j['employer']) ?></div>
    <span class="hint">Job log</span>
  </a>
<?php endforeach;
if (!$current): ?>
  <a class="card" href="jobs.php?add=1"><div class="mute">Current job</div><div class="big" style="font-size:22px">None</div><span class="hint">Add a job</span></a>
<?php endif ?>
</div>

<div class="card">
  <h2>Calendar</h2>
  <p><a href="?month=<?= date('Y-m', strtotime('-1 month', $first)) ?>" aria-label="Previous month">←</a> &nbsp; <b><?= date('F Y', $first) ?></b> &nbsp;
     <a href="?month=<?= date('Y-m', strtotime('+1 month', $first)) ?>" aria-label="Next month">→</a></p>
  <p class="mute">✓ worked · ₹ earned that day</p>
  <table class="cal"><tr><th>Sun</th><th>Mon</th><th>Tue</th><th>Wed</th><th>Thu</th><th>Fri</th><th>Sat</th></tr><tr>
<?php
$lead = (int)date('w', $first);   // 0 = Sunday
echo str_repeat('<td></td>', $lead);
for ($i = 1; $i <= date('t', $first); $i++) {
    $date = sprintf('%s-%02d', $month, $i);
    $c = $cal[$date] ?? [];
    $class = trim((isset($c['worked']) ? 'worked ' : '') . ($date === date('Y-m-d') ? 'today' : ''));
    echo '<td' . ($class ? " class=\"$class\"" : '') . "><b>$i</b>";
    if (isset($c['worked'])) echo ' <span class="ok">✓</span>';
    if (!empty($c['earned'])) echo '<div class="ok">₹' . round($c['earned']) . '</div>';
    echo '</td>';
    if (($lead + $i) % 7 === 0) echo '</tr><tr>';
}
?>
  </tr></table>
</div>

<div class="card"><h2>Month by month</h2><canvas id="monthly" height="100"></canvas></div>
<div class="card"><h2>Daily spending with trend line</h2><canvas id="daily" height="100"></canvas></div>
<div class="card"><h2>Spending by category</h2><canvas id="cats" height="100"></canvas></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script>
const months = <?= json_encode(array_keys($byMonth)) ?>;
const data = <?= json_encode(array_values($byMonth)) ?>;
const daily = <?= json_encode($daily) ?>;
const cats = <?= json_encode($cats, JSON_HEX_TAG) ?>;
const bar = (label, values, color) => ({label, data: values, backgroundColor: color, borderRadius: 8});
Chart.defaults.color = '#a8a093';
Chart.defaults.borderColor = 'rgba(246,241,231,.08)';
Chart.defaults.font.family = '"Segoe UI", system-ui, sans-serif';
const still = matchMedia('(prefers-reduced-motion: reduce)').matches;

// a chart is drawn only when you scroll to it, so you see it animate
function lazy(id, config) {
  const canvas = document.getElementById(id);
  config.options = {...config.options, animation: still ? false : {duration: 1400, easing: 'easeOutQuart',
    delay: c => c.type === 'data' && c.mode === 'default' ? c.dataIndex * 40 : 0}};
  new IntersectionObserver((entries, watch) => {
    if (!entries[0].isIntersecting) return;
    watch.disconnect();
    new Chart(canvas, config);
  }, {threshold: .4}).observe(canvas);
}

lazy('monthly', {type: 'bar', data: {labels: months, datasets: [
  bar('Job earnings', data.map(r => r.job), '#8fceae'),
  bar('Pocket money', data.map(r => r.pocket), '#e4b15a'),
  bar('Spent', data.map(r => r.spent), '#e59284')]}});

// straight line that best fits the daily totals (days with no spending count as 0)
const byDay = Object.fromEntries(daily.map(r => [r.d, Number(r.total)])), labels = [], y = [];
if (daily.length) for (let t = Date.parse(daily[0].d); t <= Date.parse(daily[daily.length - 1].d); t += 864e5) {
  const d = new Date(t).toISOString().slice(0, 10); labels.push(d); y.push(byDay[d] || 0);
}
const n = y.length, mx = (n - 1) / 2, my = y.reduce((a, b) => a + b, 0) / (n || 1);
let num = 0, den = 0;
y.forEach((v, x) => { num += (x - mx) * (v - my); den += (x - mx) ** 2; });
const trend = y.map((_, x) => Math.max(0, my + (den ? num / den : 0) * (x - mx)));
lazy('daily', {data: {labels, datasets: [
  {type: 'bar', ...bar('Spent', y, '#e59284')},
  {type: 'line', label: 'Trend', data: trend, borderColor: '#f0c97a', borderDash: [6, 5], pointRadius: 0}]}});

lazy('cats', {type: 'bar',
  data: {labels: cats.map(r => r.category), datasets: [bar('Spent', cats.map(r => r.total), '#e4b15a')]},
  options: {indexAxis: 'y', plugins: {legend: {display: false}}}});
</script>
<?php page_end();
