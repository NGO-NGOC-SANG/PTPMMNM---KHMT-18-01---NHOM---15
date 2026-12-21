<?php
/** Khoảng tuần có dữ liệu: [tuần đầu, tuần cuối] hoặc [null, null] */
function week_range(): array
{
    $r = db()->query('SELECT MIN(week_start) AS a, MAX(week_start) AS b FROM transaction_line')->fetch();
    return [$r['a'] ?? null, $r['b'] ?? null];
}

/** Doanh thu theo tuần trong [from, to], lấy từ view v_weekly_revenue */
function weekly_revenue(?string $from, ?string $to): array
{
    $sql = 'SELECT week_start, sales_amount, return_amount, net_amount, line_count FROM v_weekly_revenue WHERE 1=1';
    $args = [];
    if ($from) { $sql .= ' AND week_start >= ?'; $args[] = $from; }
    if ($to)   { $sql .= ' AND week_start <= ?'; $args[] = $to; }
    $st = db()->prepare($sql . ' ORDER BY week_start');
    $st->execute($args);
    return $st->fetchAll();
}

function weekly_net(string $week): ?float
{
    $st = db()->prepare('SELECT net_amount FROM v_weekly_revenue WHERE week_start = ?');
    $st->execute([$week]);
    $v = $st->fetchColumn();
    return $v === false ? null : (float)$v;
}

/**
 * Chuỗi doanh thu thuần các tuần TRƯỚC $target (không bao giờ gồm tuần $target trở đi).
 * Tuần không có giao dịch (ví dụ nghỉ lễ) được điền 0 để giữ đúng thứ tự thời gian.
 */
function history_before(string $target): array
{
    $st = db()->prepare('SELECT week_start, net_amount FROM v_weekly_revenue WHERE week_start < ? ORDER BY week_start');
    $st->execute([$target]);
    $skip = array_flip(cfg('partial_weeks') ?? []);   // tuần không đủ ngày: bỏ hẳn, không điền 0
    $rows = array_values(array_filter($st->fetchAll(), fn($r) => !isset($skip[$r['week_start']])));
    if (!$rows) return [];
    $map = [];
    foreach ($rows as $r) $map[$r['week_start']] = round((float)$r['net_amount'], 2);
    $out = [];
    for ($w = $rows[0]['week_start']; $w < $target; $w = add_weeks($w, 1)) {
        if (isset($skip[$w])) continue;
        $out[] = ['week_start' => $w, 'net_amount' => $map[$w] ?? 0.0];
    }
    return $out;
}

function transactions(array $f, int $limit = 1000): array
{
    $sql = 'SELECT invoice_no, stock_code, description, quantity, unit_price, invoiced_at, week_start, line_type, amount
            FROM transaction_line WHERE 1=1';
    $args = [];
    if (!empty($f['week'])) { $sql .= ' AND week_start = ?'; $args[] = $f['week']; }
    if (!empty($f['date_from'])) { $sql .= ' AND invoiced_at >= ?'; $args[] = $f['date_from'] . ' 00:00:00'; }
    if (!empty($f['date_to'])) { $sql .= ' AND invoiced_at <= ?'; $args[] = $f['date_to'] . ' 23:59:59'; }
    if (!empty($f['type']) && in_array($f['type'], ['sale', 'return'], true)) { $sql .= ' AND line_type = ?'; $args[] = $f['type']; }
    $sql .= ' ORDER BY invoiced_at, invoice_no, stock_code LIMIT ' . (int)$limit;
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}
