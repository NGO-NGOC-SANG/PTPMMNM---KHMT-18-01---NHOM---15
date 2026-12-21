<?php
require __DIR__ . '/../src/bootstrap.php';

require_login();

$type = $_GET['type'] ?? 'weekly';
$cur = cfg('currency');

header('Content-Type: text/csv; charset=utf-8');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM để Excel đọc đúng tiếng Việt

if ($type === 'transactions') {
    $week = valid_date($_GET['week'] ?? null) ? $_GET['week'] : null;
    header('Content-Disposition: attachment; filename="giao_dich_' . ($week ?: 'tat_ca') . '.csv"');
    fputcsv($out, ['invoiced_at', 'invoice_no', 'stock_code', 'description', 'quantity', 'unit_price', 'line_type', 'amount_' . $cur], ',', '"', '');
    foreach (transactions(['week' => $week], 1000000) as $r) {
        fputcsv($out, [$r['invoiced_at'], $r['invoice_no'], $r['stock_code'], $r['description'], $r['quantity'],
            $r['unit_price'], $r['line_type'], $r['amount']], ',', '"', '');
    }
} else {
    $from = valid_date($_GET['from'] ?? null) ? $_GET['from'] : null;
    $to = valid_date($_GET['to'] ?? null) ? $_GET['to'] : null;
    header('Content-Disposition: attachment; filename="doanh_thu_theo_tuan.csv"');
    fputcsv($out, ['week_start', 'currency', 'sales_amount', 'return_amount', 'net_amount', 'line_count'], ',', '"', '');
    foreach (weekly_revenue($from, $to) as $r) {
        fputcsv($out, [$r['week_start'], $cur, number_format((float)$r['sales_amount'], 2, '.', ''),
            number_format((float)$r['return_amount'], 2, '.', ''), number_format((float)$r['net_amount'], 2, '.', ''),
            $r['line_count']], ',', '"', '');
    }
}
fclose($out);
