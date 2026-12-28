<?php
require 'db.php';

$spent  = (float)q('SELECT COALESCE(SUM(amount),0) FROM expenses')->fetchColumn();
$pocket = (float)q('SELECT COALESCE(SUM(amount),0) FROM pocket_money')->fetchColumn();
$other  = (float)q('SELECT COALESCE(SUM(amount),0) FROM other_income')->fetchColumn();
$jobs   = q('SELECT * FROM jobs ORDER BY start_date DESC')->fetchAll();

// totals per month across all jobs, pocket money and expenses
$earned = 0; $days = 0; $hours = 0; $byMonth = [];
$blank = ['job' => 0, 'pocket' => 0, 'other' => 0, 'spent' => 0];
foreach ($jobs as $j) {
    foreach (months($j['id']) as $m => $r) {
        $earned += $r['amount']; $days += $r['days']; $hours += $r['hours'];
        $byMonth[$m] = $byMonth[$m] ?? $blank;
        $byMonth[$m]['job'] += $r['amount'];
    }
}
foreach (['pocket' => ['pocket_money', 'received_date'], 'spent' => ['expenses', 'expense_date'], 'other' => ['other_income', 'received_date']] as $key => [$table, $col]) {
    foreach (q("SELECT DATE_FORMAT($col, '%Y-%m') AS m, SUM(amount) AS total FROM $table GROUP BY m") as $r) {
        $byMonth[$r['m']] = $byMonth[$r['m']] ?? $blank;
        $byMonth[$r['m']][$key] = (float)$r['total'];
    }
}
ksort($byMonth);
$cats  = q('SELECT category, SUM(amount) AS total FROM expenses GROUP BY category ORDER BY total DESC')->fetchAll();
$daily = q('SELECT expense_date AS d, SUM(amount) AS total FROM expenses GROUP BY expense_date ORDER BY d')->fetchAll();

// work calendar: the last 53 weeks, one column per week, Sunday on top
$today = new DateTime('today');
$start = (clone $today)->modify('-' . $today->format('w') . ' days')->modify('-52 weeks');
$work = [];
foreach (q('SELECT work_date AS d, SUM(hours) AS hours, SUM(earnings) AS earned FROM work_logs
            WHERE worked = 1 AND work_date BETWEEN ? AND ? GROUP BY work_date',
           [$start->format('Y-m-d'), $today->format('Y-m-d')]) as $r) $work[$r['d']] = $r;
$most = $work ? max(array_column($work, 'hours')) : 0;

// this month compared with last month
$now = new DateTime('today');
$thisM = $now->format('Y-m');
$lastStart = new DateTime('first day of last month');
$lastM = $lastStart->format('Y-m');
$cur = $byMonth[$thisM] ?? $blank;
$prev = $byMonth[$lastM] ?? $blank;
$dayNo = (int)$now->format('j');
$spentBetween = function ($from, $to) {
    return (float)q('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date BETWEEN ? AND ?', [$from, $to])->fetchColumn();
};
$mtd = $spentBetween("$thisM-01", $now->format('Y-m-d'));
// same number of days last month, so the comparison is fair
$prevMtd = $spentBetween("$lastM-01", sprintf('%s-%02d', $lastM, min($dayNo, (int)$lastStart->format('t'))));
$projected = $mtd / $dayNo * (int)$now->format('t');
$net = $cur['job'] + $cur['pocket'] + $cur['other'] - $cur['spent'];

// daily spending over the last 30 days (fewer if you started recently)
$firstSpend = q('SELECT MIN(expense_date) FROM expenses')->fetchColumn();
$span = $firstSpend ? max(1, min(30, (int)(new DateTime($firstSpend))->diff($now)->format('%r%a') + 1)) : 0;
$avgDay = $span ? $spentBetween((clone $now)->modify('-' . ($span - 1) . ' days')->format('Y-m-d'), $now->format('Y-m-d')) / $span : 0;
$cash = $OPENING_CASH + $pocket - $spent;
$runway = $avgDay > 0 ? max(0, (int)floor($cash / $avgDay)) : null;
$rate = q('SELECT SUM(earnings) / NULLIF(SUM(hours), 0) FROM work_logs WHERE worked = 1 AND earnings > 0')->fetchColumn();

// average spending on each weekday, counting days with nothing spent
$weekSum = array_fill(0, 7, 0); $weekCount = array_fill(0, 7, 0);
if ($firstSpend) {
    $byDate = array_column($daily, 'total', 'd');
    for ($d = new DateTime($firstSpend); $d <= $now; $d->modify('+1 day')) {
        $weekCount[$d->format('w')]++;
        $weekSum[$d->format('w')] += $byDate[$d->format('Y-m-d')] ?? 0;
    }
}
$weekAvg = array_map(function ($sum, $n) { return $n ? round($sum / $n, 2) : 0; }, $weekSum, $weekCount);

// running total of savings (job earnings + other income)
$running = 0; $saved = [];
foreach ($byMonth as $r) $saved[] = $running += $r['job'] + $r['other'];

$recent = q("SELECT expense_date AS d, category AS what, description AS note, -amount AS amount FROM expenses
             UNION ALL SELECT received_date, 'Pocket money', '', amount FROM pocket_money
             UNION ALL SELECT received_date, 'Other income', source, amount FROM other_income
             ORDER BY d DESC LIMIT 8")->fetchAll();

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

<div class="actions">
  <a class="btn" href="expenses.php?add=1">+ Expense</a>
  <a class="btn" href="log.php">+ Work log</a>
  <a class="btn" href="pocket.php?add=1">+ Pocket money</a>
  <a class="btn" href="savings.php?add=1">+ Other income</a>
</div>

<h2>This month</h2>
<div class="grid">
  <div class="card"><div class="mute">Money in minus spent</div><div class="big <?= $net < 0 ? 'out' : 'ok' ?>"><?= rs($net) ?></div><div class="mute">Jobs, pocket money and other income</div></div>
  <div class="card"><div class="mute">Spent so far</div><div class="big"><?= rs($mtd) ?></div>
    <div class="<?= $mtd > $prevMtd ? 'out' : 'ok' ?>"><?= $prevMtd > 0 ? ($mtd > $prevMtd ? '▲ ' : '▼ ') . round(abs($mtd - $prevMtd) / $prevMtd * 100) . '% vs same days last month' : '<span class="mute">Nothing to compare yet</span>' ?></div></div>
  <div class="card"><div class="mute">Likely spend by month end</div><div class="big"><?= rs($projected) ?></div><div class="mute">Last month: <?= rs($prev['spent']) ?></div></div>
  <div class="card"><div class="mute">Job earnings</div><div class="big"><?= rs($cur['job']) ?></div><div class="mute">Last month: <?= rs($prev['job']) ?></div></div>
</div>

<h2>Habits</h2>
<div class="grid">
  <div class="card"><div class="mute">Average spend a day</div><div class="big"><?= rs($avgDay) ?></div><div class="mute">Last <?= $span ?> <?= $span === 1 ? 'day' : 'days' ?></div></div>
  <div class="card"><div class="mute">Days your cash will last</div><div class="big"><?= $runway === null ? '-' : $runway ?></div><div class="mute">At that daily spend</div></div>
  <div class="card"><div class="mute">Earned per hour worked</div><div class="big"><?= rs($rate) ?></div><div class="mute">Hourly jobs</div></div>
</div>

<div class="card"><h2>Recent money activity</h2>
<?php if (!$recent) echo '<p class="mute">Nothing recorded yet.</p>'; else { ?>
<table><tr><th>Date</th><th>Type</th><th>Details</th><th>Amount</th></tr>
<?php foreach ($recent as $r): ?>
<tr><td><?= day($r['d']) ?></td><td><?= h($r['what']) ?></td><td><?= h($r['note']) ?></td>
<td class="<?= $r['amount'] < 0 ? 'out' : 'ok' ?>"><?= ($r['amount'] < 0 ? '−' : '+') . rs(abs($r['amount'])) ?></td></tr>
<?php endforeach ?>
</table>
<?php } ?>
</div>

<div class="card">
  <h2><?= count($work) ?> <?= count($work) === 1 ? 'day' : 'days' ?> worked in the last year</h2>
  <div class="year-wrap"><div class="year">
<?php
foreach (['Mon' => 3, 'Wed' => 5, 'Fri' => 7] as $name => $row) echo "<span style='grid-area:$row/1'>$name</span>";
$shown = '';
for ($d = clone $start, $i = 0; $d <= $today; $d->modify('+1 day'), $i++) {
    $col = intdiv($i, 7) + 2;
    $row = $i % 7 + 2;
    // month name above the first full week of each month
    if ($row === 2 && $d->format('M') !== $shown && $d->format('j') <= 7) {
        $shown = $d->format('M');
        echo "<span style='grid-area:1/$col'>$shown</span>";
    }
    $key = $d->format('Y-m-d');
    $w = $work[$key] ?? null;
    $level = $w ? ($most > 0 ? max(1, (int)ceil(4 * $w['hours'] / $most)) : 4) : 0;
    $text = $d->format('D, d M Y') . ' · ' . ($w ? 'worked ' . (float)$w['hours'] . ' h' . ($w['earned'] > 0 ? ' · ' . rs($w['earned']) : '') : 'no work');
    echo "<i class='l$level" . ($d == $today ? ' today' : '') . "' style='grid-area:$row/$col' title='" . h($text) . "'></i>";
}
?>
  </div></div>
  <div class="legend mute">
    <span id="picked">Tap a square to see that day</span>
    <span>Less <i class="l0"></i><i class="l1"></i><i class="l2"></i><i class="l3"></i><i class="l4"></i> More</span>
  </div>
</div>
<script>
// show the chosen day's details, and start at the newest week on small screens
document.querySelector('.year').addEventListener('click', e => {
  if (e.target.title) document.getElementById('picked').textContent = e.target.title;
});
addEventListener('load', () => { const w = document.querySelector('.year-wrap'); w.scrollLeft = w.scrollWidth; });
</script>

<div class="card"><h2>Month by month</h2><canvas id="monthly" height="100"></canvas></div>
<div class="card"><h2>Daily spending with trend line</h2><canvas id="daily" height="100"></canvas></div>
<div class="card"><h2>Spending by category</h2><canvas id="cats" height="100"></canvas></div>
<div class="card"><h2>Average spending by weekday</h2><canvas id="week" height="100"></canvas></div>
<div class="card"><h2>Savings growth</h2><canvas id="saved" height="100"></canvas></div>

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
  bar('Other income', data.map(r => r.other), '#d7c4a3'),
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

lazy('week', {type: 'bar',
  data: {labels: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], datasets: [bar('Average spent', <?= json_encode($weekAvg) ?>, '#e59284')]},
  options: {plugins: {legend: {display: false}}}});

lazy('saved', {type: 'line', data: {labels: months, datasets: [
  {label: 'Total saved', data: <?= json_encode($saved) ?>, borderColor: '#8fceae', backgroundColor: 'rgba(143,206,174,.18)', fill: true, cubicInterpolationMode: 'monotone'}]}});
</script>
<?php page_end();
