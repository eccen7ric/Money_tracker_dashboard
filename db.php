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

function page_start($title) { ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?></title>
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>"></head><body>
<main>
<?php }
function page_end() { echo '</main><script src="theme.js?v=' . filemtime(__DIR__ . '/theme.js') . '"></script></body></html>'; }
