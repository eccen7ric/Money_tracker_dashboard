<?php
require __DIR__ . '/config.php';   // your password lives here

date_default_timezone_set('Asia/Kolkata');
require __DIR__ . '/security.php';   // errors hidden, https, login, input checks
require __DIR__ . '/backup.php';

try {
    $db = new PDO('mysql:host=' . ($DB_HOST ?? '127.0.0.1') . ';dbname=' . ($DB_NAME ?? 'money') . ';charset=utf8mb4', $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    stop('Cannot connect to the database. Check that MySQL is running and the settings in config.php.', 500);
}

// one-time update when the app changes its tables
$has = fn($table, $column = null) => $column === null
    ? (bool)$db->query("SHOW TABLES LIKE '$table'")->fetch()
    : (bool)$db->query("SHOW COLUMNS FROM `$table` LIKE '$column'")->fetch();
$update = [];
if (!$has('other_income')) $update[] = 'CREATE TABLE other_income (id INT AUTO_INCREMENT PRIMARY KEY, received_date DATE NOT NULL, source VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL)';
if (!$has('app_users')) $update[] = 'CREATE TABLE app_users (id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(30) NOT NULL UNIQUE, hash VARCHAR(255) NOT NULL, invite VARCHAR(20) NULL, fails INT NOT NULL DEFAULT 0, locked_until INT NOT NULL DEFAULT 0)';
foreach (['expenses', 'pocket_money', 'other_income'] as $t) {
    if (!$has($t) || !$has($t, 'money_time')) $update[] = "ALTER TABLE $t ADD COLUMN money_time TIME NULL";
}
// every entry belongs to one account; what is already there goes to the first account
foreach (['jobs', 'expenses', 'pocket_money', 'other_income'] as $t) {
    if (!$has($t) || !$has($t, 'user_id')) {
        $update[] = "ALTER TABLE $t ADD COLUMN user_id INT NOT NULL DEFAULT 1, ADD INDEX (user_id)";
        $update[] = "ALTER TABLE $t ALTER COLUMN user_id DROP DEFAULT";
    }
}
if ($update) {
    backup_daily($db);
    try {
        foreach ($update as $sql) $db->exec($sql);
    } catch (PDOException $e) {   // the limited database user may not change tables
        error_log($e->getMessage());
        if (!$isLocal) stop('The app is being updated. Try again later.', 503);
        http_response_code(500);
        exit('<h2>One-time update needed</h2><p>In phpMyAdmin, log in as root, click your database (' . htmlspecialchars($DB_NAME ?? 'money') . ') on the left, open the SQL tab, paste this, click Go, then refresh this page.</p><pre>' . htmlspecialchars(implode(";\n", $update)) . ';</pre>');
    }
}

if (!defined('NO_LOGIN')) {
    require_login();
    $s = $db->prepare('SELECT id, username FROM app_users WHERE id = ?');
    $s->execute([(int)$_SESSION['user']]);
    $account = $s->fetch();
    if (!$account) { unset($_SESSION['user']); header('Location: login.php'); exit; }
    define('ME', (int)$account['id']);   // every query below is limited to this account
    define('OWNER', ME === 1);
    if (!OWNER) $OPENING_CASH = 0;
    $backupOk = backup_daily($db);
}

function q($sql, $args = []) { global $db; $s = $db->prepare($sql); $s->execute($args); return $s; }
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function rs($v) { return $v === null ? '-' : '₹' . number_format((float)$v, 2); }
function day($d) { return date('d M Y', strtotime($d)); }
function clock($t) { return $t ? date('g:i A', strtotime($t)) : ''; }
// every movement of money, newest first: d=date, t=time, kind=in or out
function ledger() {
    return q("SELECT expense_date AS d, money_time AS t, category AS what, description AS note, amount, 'out' AS kind FROM expenses WHERE user_id = " . ME . "
              UNION ALL SELECT received_date, money_time, 'Pocket money', '', amount, 'in' FROM pocket_money WHERE user_id = " . ME . "
              UNION ALL SELECT received_date, money_time, 'Other income', source, amount, 'in' FROM other_income WHERE user_id = " . ME . "
              UNION ALL SELECT work_date, exit_time, 'Job earnings', '', earnings, 'in' FROM work_logs WHERE earnings > 0 AND job_id IN (SELECT id FROM jobs WHERE user_id = " . ME . ")
              UNION ALL SELECT salary_month, NULL, 'Salary', '', amount, 'in' FROM salaries WHERE job_id IN (SELECT id FROM jobs WHERE user_id = " . ME . ")
              ORDER BY d DESC, t DESC")->fetchAll();
}
function token() { return '<input type="hidden" name="token" value="' . $_SESSION['token'] . '">'; }
function check_token() {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) stop('Page expired. Go back and reload.', 403);
}
function get_job($id) {
    $job = q('SELECT * FROM jobs WHERE id = ? AND user_id = ?', [(int)$id, ME])->fetch();
    if (!$job) stop('Job not found.', 404);
    return $job;
}

// Month by month: daily logs added up; a saved row in `salaries` overrides them
function months($jobId) {
    $out = [];
    $logs = q("SELECT DATE_FORMAT(work_date, '%Y-%m') AS m, SUM(worked) AS days,
                      SUM(hours) AS hours, SUM(earnings) AS amount
               FROM work_logs WHERE job_id = ? GROUP BY m", [$jobId]);
    foreach ($logs as $r) $out[$r['m']] = $r;
    foreach (q('SELECT * FROM salaries WHERE job_id = ?', [$jobId]) as $r) {
        $m = substr($r['salary_month'], 0, 7);
        $old = $out[$m] ?? ['days' => null, 'hours' => null];
        $out[$m] = ['m' => $m, 'days' => $r['days_worked'] ?? $old['days'],
                    'hours' => $r['hours_worked'] ?? $old['hours'], 'amount' => $r['amount'], 'final' => true];
    }
    krsort($out);
    return $out;
}
function total($months, $key) { return array_sum(array_column($months, $key)); }

// compact bar graph with a round-number scale; $data is label => amount
function bar_graph($data) {
    $max = max($data);
    $room = 2 * $max;   // the scale goes to about twice the biggest amount, so its bar stops near the middle
    // gap between scale marks: 1, 2, 2.5 or 5 times a power of ten
    $base = pow(10, floor(log10(max($room / 4, 1))));
    foreach ([1, 2, 2.5, 5, 10] as $n) if (($step = $n * $base) >= $room / 4) break;
    $top = $step * ceil($room / $step);
    $marks = (int)round($top / $step);
    echo '<div class="graph" style="--marks:' . $marks . '">';
    foreach ($data as $label => $value) {
        echo '<span class="name">' . h($label) . '</span><span class="track"><span class="bar" style="width:' . round(100 * $value / $top, 2)
            . '%" title="' . h($label . ' · ' . rs($value)) . '"></span></span><span class="value">' . rs($value) . '</span>';
    }
    echo '<span></span><span class="scale">';
    for ($i = 0; $i <= $marks; $i++) echo '<i style="left:' . round(100 * $i / $marks, 2) . '%">₹' . number_format($i * $step, $step == floor($step) ? 0 : 1) . '</i>';
    echo '</span><span></span></div>';
}

// grey placeholder of the dashboard, shown once after logging in while the page loads
function skeleton() { ?>
<div class="skeleton" role="status" aria-label="Opening your money">
  <div class="sk-side"><i class="sk sk-brand"></i><?= str_repeat('<i class="sk"></i>', 8) ?></div>
  <div class="sk-main">
    <i class="sk sk-head"></i><i class="sk sk-title"></i>
    <div class="sk-row"><i class="sk"></i><i class="sk"></i><i class="sk"></i></div>
    <div class="sk-row two"><i class="sk"></i><i class="sk"></i></div>
    <i class="sk sk-wide"></i>
  </div>
</div>
<script>
(() => {
  const screen = document.querySelector('.skeleton'), start = Date.now();
  let gone = false;
  function hide() {
    if (gone) return;
    gone = true;
    setTimeout(() => { screen.classList.add('done'); setTimeout(() => screen.remove(), 450); },
               Math.max(0, 1100 - (Date.now() - start)));   // stay long enough to be seen
  }
  addEventListener('load', hide);
  setTimeout(hide, 5000);   // never stay stuck on a slow connection
})();
</script>
<?php }

function page_start($title) {
    $here = basename($_SERVER['SCRIPT_NAME']);
    $menu = [
        'index.php' => ['Dashboard', '▦'], 'jobs.php' => ['Jobs', '▣'], 'log.php' => ['Work log', '◷'],
        'expenses.php' => ['Expenses', '▤'], 'pocket.php' => ['Pocket money', '◈'], 'savings.php' => ['Savings', '◎'], 'transactions.php' => ['Transactions', '⇄'],
    ];
    if (OWNER) $menu['invite.php'] = ['Invite', '✚'];
    // no current job, nothing to log
    if (!q('SELECT 1 FROM jobs WHERE end_date IS NULL AND user_id = ?', [ME])->fetch()) unset($menu['log.php']);
    $active = $here === 'job.php' ? 'jobs.php' : $here; ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="manifest" href="manifest.json">
<meta name="theme-color" content="#f97a2f">
<link rel="apple-touch-icon" href="icon-192.png">
<title><?= h($title) ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Ccircle cx='32' cy='32' r='32' fill='%23f97a2f'/%3E%3Cpath d='M20 17h26M20 27h26M25 17c18 0 18 21 0 21h-5l18 15' fill='none' stroke='white' stroke-width='5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>"></head><body>
<?php if (!empty($_SESSION['welcome'])) { unset($_SESSION['welcome']); skeleton(); } ?>
<div class="app">
<aside>
  <div class="brand"><img src="logo.png" alt="Logo"><div>My Money<small><?= h($GLOBALS['account']['username']) ?></small></div>
    <button type="button" class="burger" aria-label="Menu" aria-expanded="false" aria-controls="drawer"><span></span><span></span><span></span></button></div>
  <div class="drawer" id="drawer">
  <div class="nav-title">Main menu</div>
  <nav><?php foreach ($menu as $url => [$name, $icon]): ?>
    <a href="<?= $url ?>"<?= $url === $active ? ' class="on"' : '' ?>><i><?= $icon ?></i><?= $name ?></a>
  <?php endforeach ?></nav>
  <div class="nav-title">Other</div>
  <nav><a href="index.php#analytics"><i>▥</i>Analytics</a><a href="index.php#calendar"><i>▧</i>Work calendar</a></nav>
  <form method="post" action="login.php" class="logout"><?= token() ?><button class="ghost" name="logout" value="1">Log out</button></form>
  <?php global $backupOk; ?>
  <?php if (OWNER): ?><small class="backup<?= $backupOk ? '' : ' err' ?>" title="<?= h(backup_folder()) ?>"><?= $backupOk ? 'Backed up today' : 'Backup failed: see the PHP error log' ?></small><?php endif ?>
  </div>
</aside>
<div class="content">
<header>
  <div><b><?= h($title) ?></b><small><?= date('l, d M Y') ?></small></div>
  <input type="search" id="search" placeholder="Search this page" aria-label="Search this page">
  <a class="btn" href="export.php">Export ⤓</a>
</header>
<main>
<?php }
function page_end() { echo '</main></div></div><script src="theme.js?v=' . filemtime(__DIR__ . '/theme.js') . '"></script><script src="nav.js?v=' . filemtime(__DIR__ . '/nav.js') . '"></script></body></html>'; }
