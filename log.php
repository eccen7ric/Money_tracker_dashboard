<?php
require 'db.php';
// opened from the menu: use the current job
if (empty($_GET['job'])) {
    $cur = q('SELECT id FROM jobs WHERE end_date IS NULL AND user_id = ' . ME . ' ORDER BY start_date DESC LIMIT 1')->fetch();
    if (!$cur) { header('Location: jobs.php'); exit; }
    header('Location: log.php?job=' . $cur['id']); exit;
}
$job = get_job($_GET['job']);
$id = $job['id'];
$date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$log = q('SELECT * FROM work_logs WHERE job_id = ? AND work_date = ?', [$id, $date])->fetch();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_token();
    $date = valid_date($_POST['work_date'] ?? '');
    $worked = ($_POST['worked'] ?? '') === '1' ? 1 : 0;
    $in  = $worked ? valid_time($_POST['entry_time'] ?? '') : null;
    $out = $worked ? valid_time($_POST['exit_time'] ?? '') : null;
    $break = $worked ? min(1440, max(0, (int)($_POST['break_minutes'] ?? 0))) : 0;
    if ($worked && (!$in || !$out)) {
        $error = 'Enter both the entry and exit time.';
    } else {
        // keep the old hourly rate when editing a day that already exists
        $old = q('SELECT hourly_rate FROM work_logs WHERE job_id = ? AND work_date = ?', [$id, $date])->fetch();
        $rate = $old ? $old['hourly_rate'] : $job['hourly_rate'];
        try {
            q('INSERT INTO work_logs (job_id, work_date, worked, entry_time, exit_time, break_minutes, hourly_rate, note)
               VALUES (?,?,?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE worked = VALUES(worked), entry_time = VALUES(entry_time),
                 exit_time = VALUES(exit_time), break_minutes = VALUES(break_minutes), note = VALUES(note)',
              [$id, $date, $worked, $in, $out, $break, $rate, clean_text($_POST['note'] ?? '', 255)]);
            header("Location: job.php?id=$id"); exit;
        } catch (PDOException $e) {
            $error = 'Could not save. Check the times and break.';
        }
    }
}
$in  = substr((string)($log ? $log['entry_time'] : $job['default_entry_time']), 0, 5);
$out = substr((string)($log ? $log['exit_time'] : $job['default_exit_time']), 0, 5);
page_start($log ? 'Edit log' : 'Add log');
?>
<p class="back"><a href="job.php?id=<?= $id ?>">← <?= h($job['role']) ?></a></p>
<h1><?= $log ? 'Edit log' : 'Add log' ?></h1>
<form class="card" method="post"><?= token() ?>
  <p class="err"><?= h($error) ?></p>
  <?php if ($log) echo '<p class="mute">This day is already saved. Saving again updates it.</p>'; ?>
  <label>Date <input type="date" name="work_date" value="<?= h($date) ?>" required
         onchange="(window.go || (u => location.href = u))('log.php?job=<?= $id ?>&date='+this.value)"></label>
  <label>Worked? <select name="worked">
      <option value="1">Yes</option><option value="0" <?= $log && !$log['worked'] ? 'selected' : '' ?>>No (absent)</option></select></label>
  <label>Entry time <input type="time" name="entry_time" value="<?= h($in) ?>"></label>
  <label>Exit time <input type="time" name="exit_time" value="<?= h($out) ?>"></label>
  <label>Break (minutes) <input type="number" min="0" name="break_minutes" value="<?= (int)($log['break_minutes'] ?? 0) ?>"></label>
  <label>Note <input name="note" maxlength="255" value="<?= h($log['note'] ?? '') ?>"></label>
  <button>Save</button>
  <a class="btn ghost" href="job.php?id=<?= $id ?>">Cancel</a>
</form>
<?php page_end();
