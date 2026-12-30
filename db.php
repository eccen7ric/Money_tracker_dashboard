<?php
require __DIR__ . '/config.php';   // your password lives here

date_default_timezone_set('Asia/Kolkata');
require __DIR__ . '/security.php';   // errors hidden, https, login, input checks
require __DIR__ . '/backup.php';

try {
    $db = new PDO('mysql:host=127.0.0.1;dbname=money;charset=utf8mb4', $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    error_log($e->getMessage());
    stop('Cannot connect to the database. Check that MySQL is running and the settings in config.php.', 500);
}

// made automatically the first time (before you switch to the limited database user)
$tables = [
    'other_income' => 'id INT AUTO_INCREMENT PRIMARY KEY, received_date DATE NOT NULL, source VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL',
    'app_login'    => 'id TINYINT PRIMARY KEY, hash VARCHAR(255) NOT NULL, fails INT NOT NULL DEFAULT 0, locked_until INT NOT NULL DEFAULT 0',
];
foreach ($tables as $name => $columns) {
    if (!$db->query("SHOW TABLES LIKE '$name'")->fetch()) $db->exec("CREATE TABLE $name ($columns)");
}
if (!defined('NO_LOGIN')) {
    require_login();
    $backupOk = backup_daily($db);
}

// one-time update: a time column for money entries
$update = [];
foreach (['expenses', 'pocket_money', 'other_income'] as $t) {
    if (!$db->query("SHOW COLUMNS FROM $t LIKE 'money_time'")->fetch()) $update[$t] = "ALTER TABLE money.$t ADD COLUMN money_time TIME NULL;";
}
if ($update && !defined('NO_LOGIN')) {
    try {
        foreach (array_keys($update) as $t) $db->exec("ALTER TABLE $t ADD COLUMN money_time TIME NULL");
    } catch (PDOException $e) {   // the limited database user may not change tables
        http_response_code(500);
        exit('<h2>One-time update needed</h2><p>In phpMyAdmin, log in as root, open the SQL tab, paste this, click Go, then refresh this page.</p><pre>' . implode("\n", $update) . '</pre>');
    }
}

function q($sql, $args = []) { global $db; $s = $db->prepare($sql); $s->execute($args); return $s; }
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function rs($v) { return $v === null ? '-' : '₹' . number_format((float)$v, 2); }
function day($d) { return date('d M Y', strtotime($d)); }
function clock($t) { return $t ? date('g:i A', strtotime($t)) : ''; }
// every movement of money, newest first: d=date, t=time, kind=in or out
function ledger() {
    return q("SELECT expense_date AS d, money_time AS t, category AS what, description AS note, amount, 'out' AS kind FROM expenses
              UNION ALL SELECT received_date, money_time, 'Pocket money', '', amount, 'in' FROM pocket_money
              UNION ALL SELECT received_date, money_time, 'Other income', source, amount, 'in' FROM other_income
              UNION ALL SELECT work_date, exit_time, 'Job earnings', '', earnings, 'in' FROM work_logs WHERE earnings > 0
              UNION ALL SELECT salary_month, NULL, 'Salary', '', amount, 'in' FROM salaries
              ORDER BY d DESC, t DESC")->fetchAll();
}
function token() { return '<input type="hidden" name="token" value="' . $_SESSION['token'] . '">'; }
function check_token() {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) stop('Page expired. Go back and reload.', 403);
}
function get_job($id) {
    $job = q('SELECT * FROM jobs WHERE id = ?', [(int)$id])->fetch();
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

function page_start($title) {
    $here = basename($_SERVER['SCRIPT_NAME']);
    $menu = [
        'index.php' => ['Dashboard', '▦'], 'jobs.php' => ['Jobs', '▣'], 'log.php' => ['Work log', '◷'],
        'expenses.php' => ['Expenses', '▤'], 'pocket.php' => ['Pocket money', '◈'], 'savings.php' => ['Savings', '◎'], 'transactions.php' => ['Transactions', '⇄'],
    ];
    $active = $here === 'job.php' ? 'jobs.php' : $here; ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Ccircle cx='32' cy='32' r='32' fill='%23f97a2f'/%3E%3Cpath d='M20 17h26M20 27h26M25 17c18 0 18 21 0 21h-5l18 15' fill='none' stroke='white' stroke-width='5' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>"></head><body>
<div class="app">
<aside>
  <div class="brand"><img src="logo.png" alt="Logo"><div>My Money<small>Personal tracker</small></div></div>
  <div class="nav-title">Main menu</div>
  <nav><?php foreach ($menu as $url => [$name, $icon]): ?>
    <a href="<?= $url ?>"<?= $url === $active ? ' class="on"' : '' ?>><i><?= $icon ?></i><?= $name ?></a>
  <?php endforeach ?></nav>
  <div class="nav-title">Other</div>
  <nav><a href="index.php#analytics"><i>▥</i>Analytics</a><a href="index.php#calendar"><i>▧</i>Work calendar</a></nav>
  <form method="post" action="login.php" class="logout"><?= token() ?><button class="ghost" name="logout" value="1">Log out</button></form>
  <?php global $backupOk; ?>
  <small class="backup<?= $backupOk ? '' : ' err' ?>" title="<?= h(backup_folder()) ?>"><?= $backupOk ? 'Backed up today' : 'Backup failed: see the PHP error log' ?></small>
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
