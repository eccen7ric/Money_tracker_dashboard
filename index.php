<?php
require 'db.php';

$spent  = (float)q('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id = ' . ME)->fetchColumn();
$pocket = (float)q('SELECT COALESCE(SUM(amount),0) FROM pocket_money WHERE user_id = ' . ME)->fetchColumn();
$other  = (float)q('SELECT COALESCE(SUM(amount),0) FROM other_income WHERE user_id = ' . ME)->fetchColumn();
$jobs   = q('SELECT * FROM jobs WHERE user_id = ' . ME . ' ORDER BY start_date DESC')->fetchAll();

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
    foreach (q("SELECT DATE_FORMAT($col, '%Y-%m') AS m, SUM(amount) AS total FROM $table WHERE user_id = " . ME . " GROUP BY m") as $r) {
        $byMonth[$r['m']] = $byMonth[$r['m']] ?? $blank;
        $byMonth[$r['m']][$key] = (float)$r['total'];
    }
}
ksort($byMonth);
$cats  = q('SELECT category, SUM(amount) AS total FROM expenses WHERE user_id = ' . ME . ' GROUP BY category ORDER BY total DESC')->fetchAll();
$daily = q('SELECT expense_date AS d, SUM(amount) AS total FROM expenses WHERE user_id = ' . ME . ' GROUP BY expense_date ORDER BY d')->fetchAll();

// work calendar: the last 53 weeks, one column per week, Sunday on top
$today = new DateTime('today');
$start = (clone $today)->modify('-' . $today->format('w') . ' days')->modify('-52 weeks');
$work = [];
foreach (q('SELECT work_date AS d, SUM(hours) AS hours, SUM(earnings) AS earned FROM work_logs
            WHERE worked = 1 AND job_id IN (SELECT id FROM jobs WHERE user_id = ' . ME . ') AND work_date BETWEEN ? AND ? GROUP BY work_date',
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
    return (float)q('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id = ' . ME . ' AND expense_date BETWEEN ? AND ?', [$from, $to])->fetchColumn();
};
$mtd = $spentBetween("$thisM-01", $now->format('Y-m-d'));
// same number of days last month, so the comparison is fair
// on the last day of a month, compare with the whole of last month (so Jan 29-31 are not left out after February)
$prevDay = $now->format('j') === $now->format('t') ? (int)$lastStart->format('t') : min($dayNo, (int)$lastStart->format('t'));
$prevMtd = $spentBetween("$lastM-01", sprintf('%s-%02d', $lastM, $prevDay));
$projected = $mtd / $dayNo * (int)$now->format('t');
// December 2026 is the first month to compare against, so comparisons start in January 2027
$canCompare = $lastM >= '2026-12';
$net = $cur['job'] + $cur['pocket'] + $cur['other'] - $cur['spent'];

// daily spending over the last 30 days (fewer if you started recently)
$firstSpend = q('SELECT MIN(expense_date) FROM expenses WHERE user_id = ' . ME)->fetchColumn();
$span = $firstSpend ? max(1, min(30, (int)(new DateTime($firstSpend))->diff($now)->format('%r%a') + 1)) : 0;
$avgDay = $span ? $spentBetween((clone $now)->modify('-' . ($span - 1) . ' days')->format('Y-m-d'), $now->format('Y-m-d')) / $span : 0;
$cash = $OPENING_CASH + $pocket - $spent;
$runway = $avgDay > 0 ? max(0, (int)floor($cash / $avgDay)) : null;
$rate = q('SELECT SUM(earnings) / NULLIF(SUM(hours), 0) FROM work_logs WHERE worked = 1 AND earnings > 0 AND job_id IN (SELECT id FROM jobs WHERE user_id = ' . ME . ')')->fetchColumn();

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

// dot chart: each month split in three, one dot column each
$year = (int)($_GET['year'] ?? date('Y'));
if ($year < 2000 || $year > 2100) $year = (int)date('Y');
$slots = array_fill(0, 36, ['in' => 0, 'out' => 0]);
foreach (q("SELECT expense_date AS d, 'out' AS k, amount FROM expenses WHERE user_id = " . ME . " AND YEAR(expense_date) = ?
            UNION ALL SELECT received_date, 'in', amount FROM pocket_money WHERE user_id = " . ME . " AND YEAR(received_date) = ?
            UNION ALL SELECT received_date, 'in', amount FROM other_income WHERE user_id = " . ME . " AND YEAR(received_date) = ?
            UNION ALL SELECT work_date, 'in', earnings FROM work_logs WHERE earnings > 0 AND job_id IN (SELECT id FROM jobs WHERE user_id = " . ME . ") AND YEAR(work_date) = ?
            UNION ALL SELECT salary_month, 'in', amount FROM salaries WHERE job_id IN (SELECT id FROM jobs WHERE user_id = " . ME . ") AND YEAR(salary_month) = ?", array_fill(0, 5, $year)) as $r) {
    $slot = ((int)substr($r['d'], 5, 2) - 1) * 3 + min(2, intdiv((int)substr($r['d'], 8, 2) - 1, 10));
    $slots[$slot][$r['k']] += $r['amount'];
}
$top = max(1, max(array_column($slots, 'in')), max(array_column($slots, 'out')));
$step = $top / 10;   // value of one dot

$all = ledger();
$incoming = array_slice(array_filter($all, fn($r) => $r['kind'] === 'in'), 0, 6);
$outgoing = array_slice(array_filter($all, fn($r) => $r['kind'] === 'out'), 0, 6);

$moneyIn = $cur['job'] + $cur['pocket'] + $cur['other'];
$usedPct = $moneyIn > 0 ? (int)round($cur['spent'] / $moneyIn * 100) : 0;
$change = fn($a, $b) => $b > 0 ? round(($a - $b) / $b * 100, 1) : null;
$badge = function ($pct, $upIsGood) {
    if ($pct === null) return '<span class="badge">New</span>';
    $good = $pct == 0 || ($pct > 0) === $upIsGood;
    return '<span class="badge' . ($good ? '' : ' bad') . '">' . ($pct >= 0 ? '↗ ' : '↘ ') . abs($pct) . '%</span>';
};
$mini = [];
for ($i = 2; $i >= 0; $i--) {
    $m = date('Y-m', strtotime("first day of -$i month"));
    $mini[date('M', strtotime("$m-01"))] = $byMonth[$m]['job'] ?? 0;
}
$monthDays = (int)$now->format('t');
$done = (int)round($dayNo / $monthDays * 100);

page_start('Dashboard');
?>
<div class="title">
  <div><h1>Money Studio</h1><p class="mute">Track your jobs, spending and savings in one place.</p></div>
</div>
<div class="actions">
  <details class="menu"><summary class="btn dark">New entry ▾</summary><div>
    <a href="expenses.php?add=1">Expense</a><?php if (in_array(null, array_column($jobs, 'end_date'), true)): ?><a href="log.php">Work log</a><?php endif ?><a href="pocket.php?add=1">Pocket money</a><a href="savings.php?add=1">Other income</a>
  </div></details>
  <a class="btn ghost" href="jobs.php?add=1">+ Add job</a>
</div>

<div class="top">
  <div class="card">
    <h2>Month progress</h2>
    <div class="today-mark">Today<b><?= $now->format('d/m/Y') ?></b></div>
    <div class="progress"><div style="width:<?= $done ?>%"><?= $done ?>% completed</div></div>
    <div class="ends"><span>Start date<b><?= $now->format('01/m/Y') ?></b></span><span>End date<b><?= $now->format('t/m/Y') ?></b></span></div>
  </div>
  <div class="card">
    <h2>Job earnings <a class="round" href="jobs.php" aria-label="Open jobs">↗</a></h2>
    <div class="split">
      <div><?= $badge($change($cur['job'], $canCompare ? $prev['job'] : 0), true) ?><div class="big"><?= rs($cur['job']) ?></div><div class="mute"><?= $canCompare ? 'vs last month' : 'Comparison starts in January' ?></div></div>
      <div class="mini"><?php $mx = max(1, max($mini)); foreach ($mini as $m => $v): ?><i style="height:<?= max(6, round(60 * $v / $mx)) ?>px" title="<?= $m . ' · ' . rs($v) ?>"></i><?php endforeach ?></div>
    </div>
  </div>
  <div class="card">
    <h2>Spent <a class="round" href="expenses.php" aria-label="Open expenses">↗</a></h2>
    <div class="split">
      <div><?= $badge($change($mtd, $canCompare ? $prevMtd : 0), false) ?><div class="big"><?= rs($mtd) ?></div><div class="mute"><?= $canCompare ? 'vs ' . rs($prevMtd) . ' in the same days last month' : 'Comparison starts in January' ?></div></div>
      <div class="donut" style="--p:<?= min(100, $usedPct) ?>" title="Share of this month's money in that you spent"><span><?= $usedPct ?>%</span></div>
    </div>
  </div>
</div>

<div class="middle" id="analytics">
  <div class="card">
    <h2>Analytics history
      <span class="years"><a href="?year=<?= $year - 1 ?>#analytics" aria-label="Previous year">←</a> <?= $year ?> <a href="?year=<?= $year + 1 ?>#analytics" aria-label="Next year">→</a></span></h2>
    <div class="dots-wrap">
      <div class="axis"><?php for ($i = 5; $i >= 0; $i--) echo '<span>' . number_format($step * $i * 2) . '</span>'; ?></div>
      <div class="dots">
      <?php foreach ($slots as $i => $v):
          $spentDots = $v['out'] > 0 ? max(1, (int)round($v['out'] / $step)) : 0;
          $inDots = $v['in'] > 0 ? max(1, (int)round($v['in'] / $step)) : 0;
          $tip = date('M', mktime(0, 0, 0, intdiv($i, 3) + 1, 1)) . ' ' . ['1–10', '11–20', '21–end'][$i % 3] . "\nMoney in " . rs($v['in']) . "\nSpent " . rs($v['out']); ?>
        <div class="col" data-tip="<?= h($tip) ?>"><?php for ($d = 0; $d < max($spentDots, $inDots); $d++) echo '<i' . ($d < $spentDots ? '' : ' class="pale"') . '></i>'; ?></div>
      <?php endforeach ?>
      </div>
    </div>
    <div class="months"><?php for ($m = 1; $m <= 12; $m++) echo '<span>' . date('M', mktime(0, 0, 0, $m, 1)) . '</span>'; ?></div>
    <p class="key mute"><i></i> Spent <i class="pale"></i> Money in</p>
  </div>
  <div class="card history">
    <h2>Money history <a href="transactions.php" style="font-size:12px;font-weight:500">See all</a></h2>
    <input type="radio" name="tab" id="tab-in" checked><input type="radio" name="tab" id="tab-out">
    <div class="tabs"><label for="tab-in">Money in</label><label for="tab-out">Spent</label></div>
    <?php foreach (['in' => $incoming, 'out' => $outgoing] as $k => $list): ?>
    <div class="list <?= $k ?>">
      <?php if (!$list) echo '<p class="mute">Nothing yet.</p>';
      foreach ($list as $r): ?>
      <div class="item"><span class="avatar"><?= h(substr($r['what'], 0, 1)) ?></span>
        <span><b><?= h($r['what']) ?></b><small><?= h($r['note'] !== '' ? $r['note'] : day($r['d'])) ?></small></span>
        <span class="amount"><?= rs($r['amount']) ?><small><?= date('d M', strtotime($r['d'])) . ($r['t'] ? ', ' . clock($r['t']) : '') ?></small></span></div>
      <?php endforeach ?>
    </div>
    <?php endforeach ?>
  </div>
</div>

<div class="card">
  <h2>My jobs</h2>
  <?php if (!$jobs) echo '<p class="mute">No jobs yet.</p>'; else { ?>
  <table><tr><th>Job</th><th>Working status</th><th>Time</th><th>Earned</th></tr>
  <?php foreach ($jobs as $j): ?>
  <tr><td><a href="job.php?id=<?= $j['id'] ?>"><?= h($j['role']) ?></a><small><?= h($j['employer']) ?></small></td>
    <td><span class="badge<?= $j['end_date'] ? ' grey' : '' ?>"><?= $j['end_date'] ? 'Left' : 'Working' ?></span></td>
    <td><?= day($j['start_date']) ?> – <?= $j['end_date'] ? day($j['end_date']) : 'now' ?></td>
    <td><?= rs(total(months($j['id']), 'amount')) ?></td></tr>
  <?php endforeach ?>
  </table>
  <?php } ?>
</div>

<div class="stats">
  <div class="card"><div class="mute">Cash in hand</div><div class="big"><?= rs($cash) ?></div></div>
  <div class="card"><div class="mute">Savings</div><div class="big"><?= rs($earned + $other) ?></div></div>
  <div class="card"><div class="mute">Total spent</div><div class="big"><?= rs($spent) ?></div></div>
  <div class="card"><div class="mute">Pocket money</div><div class="big"><?= rs($pocket) ?></div></div>
  <div class="card"><div class="mute">Job earnings, all time</div><div class="big"><?= rs($earned) ?></div></div>
  <div class="card"><div class="mute">Days worked</div><div class="big"><?= (int)$days ?></div></div>
  <div class="card"><div class="mute">Hours worked</div><div class="big"><?= number_format($hours, 2) ?></div></div>
  <div class="card"><div class="mute">Money in minus spent, this month</div><div class="big"><?= rs($net) ?></div></div>
  <div class="card"><div class="mute">Likely spend by month end</div><div class="big"><?= rs($projected) ?></div></div>
  <div class="card"><div class="mute">Average spend a day</div><div class="big"><?= rs($avgDay) ?></div></div>
  <div class="card"><div class="mute">Days your cash will last</div><div class="big"><?= $runway === null ? '-' : $runway ?></div></div>
  <div class="card"><div class="mute">Earned per hour</div><div class="big"><?= rs($rate) ?></div></div>
</div>

<div class="card" id="calendar">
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
    <span id="picked">Tap a dot to see that day</span>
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

<div class="pair">
<div class="card"><h2>Month by month</h2><canvas id="monthly" height="160"></canvas></div>
<div class="card"><h2>Daily spending with trend line</h2><canvas id="daily" height="160"></canvas></div>
<div class="card"><h2>Spending by category</h2><canvas id="cats" height="160"></canvas></div>
<div class="card"><h2>Average spending by weekday</h2><canvas id="week" height="160"></canvas></div>
</div>
<div class="card"><h2>Savings growth</h2><canvas id="saved" height="80"></canvas></div>

<script src="chart.umd.js"></script>
<script>
const months = <?= json_encode(array_keys($byMonth)) ?>;
const data = <?= json_encode(array_values($byMonth)) ?>;
const daily = <?= json_encode($daily) ?>;
const cats = <?= json_encode($cats, JSON_HEX_TAG) ?>;
const bar = (label, values, color) => ({label, data: values, backgroundColor: color, borderRadius: 8});
Chart.defaults.color = '#8b8885';
Chart.defaults.borderColor = '#f0eeec';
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
  bar('Job earnings', data.map(r => r.job), '#2f2b29'),
  bar('Pocket money', data.map(r => r.pocket), '#f97a2f'),
  bar('Other income', data.map(r => r.other), '#c9c4c0'),
  bar('Spent', data.map(r => r.spent), '#ffc29b')]}});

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
  {type: 'bar', ...bar('Spent', y, '#ffc29b')},
  {type: 'line', label: 'Trend', data: trend, borderColor: '#2f2b29', borderDash: [6, 5], pointRadius: 0}]}});

lazy('cats', {type: 'bar',
  data: {labels: cats.map(r => r.category), datasets: [bar('Spent', cats.map(r => r.total), '#f97a2f')]},
  options: {indexAxis: 'y', plugins: {legend: {display: false}}}});

lazy('week', {type: 'bar',
  data: {labels: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'], datasets: [bar('Average spent', <?= json_encode($weekAvg) ?>, '#ffc29b')]},
  options: {plugins: {legend: {display: false}}}});

lazy('saved', {type: 'line', data: {labels: months, datasets: [
  {label: 'Total saved', data: <?= json_encode($saved) ?>, borderColor: '#2f2b29', backgroundColor: 'rgba(249,122,47,.14)', fill: true, cubicInterpolationMode: 'monotone'}]}});
</script>
<?php page_end();
