<?php
require 'db.php';
// downloads every money entry as a CSV file that opens in Excel
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="money-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['Date', 'Time', 'Type', 'Details', 'Amount'], ',', '"', '');
foreach (ledger() as $r) {
    // stop a spreadsheet from treating typed text as a formula
    if (preg_match('/^[=+\-@]/', (string)$r['note'])) $r['note'] = "'" . $r['note'];
    fputcsv($out, [$r['d'], clock($r['t']), $r['what'], $r['note'], $r['kind'] === 'out' ? -$r['amount'] : $r['amount']], ',', '"', '');
}
