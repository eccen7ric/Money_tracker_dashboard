<?php
// Daily backup: the first page opened each day saves the whole database to one .sql file.
function backup_folder() {
    global $BACKUP_DIR;
    if (!empty($BACKUP_DIR)) return $BACKUP_DIR;   // optional setting in config.php
    $home = getenv('USERPROFILE') ?: getenv('HOME') ?: dirname(__DIR__, 2);
    return $home . DIRECTORY_SEPARATOR . 'money_backups';
}

function backup_daily($db) {
    $dir = backup_folder();
    $file = $dir . DIRECTORY_SEPARATOR . 'money-' . date('Y-m-d') . '.sql';
    if (is_file($file)) return true;
    try {
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) throw new Exception("Cannot create $dir");
        // never keep backups where a browser could download them
        $web = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: __DIR__;
        foreach ([$web, __DIR__] as $public) {
            if (strpos(realpath($dir) . DIRECTORY_SEPARATOR, realpath($public) . DIRECTORY_SEPARATOR) === 0) {
                throw new Exception("$dir is inside the web folder. Set \$BACKUP_DIR in config.php.");
            }
        }
        $sql = "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n";
        $views = '';
        foreach ($db->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$table, $type]) {
            $name = '`' . str_replace('`', '``', $table) . '`';
            if ($type === 'VIEW') {
                $create = $db->query("SHOW CREATE VIEW $name")->fetch(PDO::FETCH_NUM)[1];
                $views .= "DROP VIEW IF EXISTS $name;\n" . preg_replace('/ DEFINER=\S+/', '', $create) . ";\n";
                continue;
            }
            $sql .= "DROP TABLE IF EXISTS $name;\n" . $db->query("SHOW CREATE TABLE $name")->fetch(PDO::FETCH_NUM)[1] . ";\n";
            // columns the database works out itself (like hours) cannot be inserted
            $cols = [];
            foreach ($db->query("SHOW COLUMNS FROM $name") as $c) {
                if (!preg_match('/(VIRTUAL|STORED) GENERATED/i', $c['Extra'])) $cols[] = '`' . $c['Field'] . '`';
            }
            $list = implode(',', $cols);
            foreach ($db->query("SELECT $list FROM $name", PDO::FETCH_NUM) as $row) {
                $values = array_map(fn($v) => $v === null ? 'NULL' : $db->quote((string)$v), $row);
                $sql .= "INSERT INTO $name ($list) VALUES (" . implode(',', $values) . ");\n";
            }
        }
        // triggers go last, so they do not run while the rows are restored
        foreach ($db->query('SHOW TRIGGERS')->fetchAll() as $t) {
            $name = '`' . str_replace('`', '``', $t['Trigger']) . '`';
            $create = $db->query("SHOW CREATE TRIGGER $name")->fetch(PDO::FETCH_NUM)[2];
            $sql .= "DROP TRIGGER IF EXISTS $name;\nDELIMITER ;;\n" . preg_replace('/ DEFINER=\S+/', '', $create) . ";;\nDELIMITER ;\n";
        }
        $sql .= $views . "SET FOREIGN_KEY_CHECKS=1;\n";
        if (file_put_contents("$file.part", $sql, LOCK_EX) !== strlen($sql) || !rename("$file.part", $file)) {
            throw new Exception("Cannot write $file");
        }
        // keep the newest 30
        $all = glob($dir . DIRECTORY_SEPARATOR . 'money-*.sql');
        rsort($all);
        array_map('unlink', array_slice($all, 30));
        return true;
    } catch (Throwable $e) {
        error_log('Backup failed: ' . $e->getMessage());
        return false;
    }
}
