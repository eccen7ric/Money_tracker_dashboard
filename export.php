<?php
require 'db.php';
// downloads every money entry as a CSV file that opens in Excel
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="money-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['Date', 'Type', 'Details', 'Amount'], ',', '"', '');
$rows = q("SELECT expense_date AS d, category AS what, description AS note, -amount AS amount FROM expenses
           UNION ALL SELECT received_date, 'Pocket money', '', amount FROM pocket_money
           UNION ALL SELECT received_date, 'Other income', source, amount FROM other_income
           UNION ALL SELECT work_date, 'Job earnings', '', earnings FROM work_logs WHERE earnings > 0
           UNION ALL SELECT salary_month, 'Salary', '', amount FROM salaries
           ORDER BY d DESC");
foreach ($rows as $r) {
    // stop a spreadsheet from treating typed text as a formula
    if (preg_match('/^[=+\-@]/', (string)$r['note'])) $r['note'] = "'" . $r['note'];
    fputcsv($out, array_values($r), ',', '"', '');
}
