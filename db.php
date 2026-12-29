<?php
require __DIR__ . '/config.php';   // your password lives here

date_default_timezone_set('Asia/Kolkata');
session_start();
if (empty($_SESSION['token'])) $_SESSION['token'] = bin2hex(random_bytes(16));

try {
    $db = new PDO('mysql:host=127.0.0.1;dbname=money;charset=utf8mb4', $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    exit('Cannot connect to MySQL. Check the password in db.php. ' . htmlspecialchars($e->getMessage()));
}

// made automatically the first time; holds income other than jobs and pocket money
$db->exec('CREATE TABLE IF NOT EXISTS other_income (
    id INT AUTO_INCREMENT PRIMARY KEY,
    received_date DATE NOT NULL,
    source VARCHAR(255) NOT NULL,
    amount DECIMAL(10,2) NOT NULL
)');

function q($sql, $args = []) { global $db; $s = $db->prepare($sql); $s->execute($args); return $s; }
function h($v) { return htmlspecialchars((string)$v); }
function rs($v) { return $v === null ? '-' : '₹' . number_format((float)$v, 2); }
function day($d) { return date('d M Y', strtotime($d)); }
function token() { return '<input type="hidden" name="token" value="' . $_SESSION['token'] . '">'; }
function check_token() {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) exit('Page expired. Go back and reload.');
}
function get_job($id) {
    $job = q('SELECT * FROM jobs WHERE id = ?', [(int)$id])->fetch();
    if (!$job) exit('Job not found. <a href="jobs.php">Back to jobs</a>');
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
    $count = fn($t) => (int)q("SELECT COUNT(*) FROM $t")->fetchColumn();
    $menu = [
        'index.php' => ['Dashboard', '▦', null], 'jobs.php' => ['Jobs', '▣', $count('jobs')], 'log.php' => ['Work log', '◷', null],
        'expenses.php' => ['Expenses', '▤', $count('expenses')], 'pocket.php' => ['Pocket money', '◈', $count('pocket_money')],
        'savings.php' => ['Savings', '◎', null],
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
  <nav><?php foreach ($menu as $url => [$name, $icon, $n]): ?>
    <a href="<?= $url ?>"<?= $url === $active ? ' class="on"' : '' ?>><i><?= $icon ?></i><?= $name ?><?php if ($n !== null) echo "<em>$n</em>"; ?></a>
  <?php endforeach ?></nav>
  <div class="nav-title">Other</div>
  <nav><a href="index.php#analytics"><i>▥</i>Analytics</a><a href="index.php#calendar"><i>▧</i>Work calendar</a></nav>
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
