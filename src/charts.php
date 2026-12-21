<?php
/*
 * Biểu đồ SVG vẽ ngay trên máy chủ (không cần Internet, không cần thư viện JS).
 * Màu theo nghĩa, dùng chung toàn web: bán = --sale, trả = --return, thuần = --net.
 */

function short_money(float $v): string
{
    $a = abs($v);
    $s = $a >= 1e6 ? number_format($a / 1e6, 1, ',', '.') . ' tr'
       : ($a >= 1e3 ? number_format($a / 1e3, 0, ',', '.') . 'k' : number_format($a, 0, ',', '.'));
    return ($v < 0 ? '−' : '') . $s;
}

function nice_step(float $range, int $ticks = 4): float
{
    if ($range <= 0) return 1;
    $raw = $range / $ticks;
    $p = 10 ** floor(log10($raw));
    foreach ([1, 2, 2.5, 5, 10] as $m) if ($raw <= $m * $p) return $m * $p;
    return 10 * $p;
}

/**
 * Cột bán (lên), cột trả (xuống dưới trục 0), đường doanh thu thuần.
 * $mark = ['week' => 'Y-m-d', 'value' => float] : điểm dự báo (vòng tròn rỗng).
 */
function weekly_chart(array $rows, ?array $mark = null): string
{
    $n = count($rows);
    if ($n < 2) return '';
    $W = 1000; $H = 320; $L = 64; $R = 16; $T = 20; $B = 44;
    $maxUp = 0; $maxDown = 0;
    foreach ($rows as $r) {
        $maxUp = max($maxUp, (float)$r['sales_amount'], (float)$r['net_amount']);
        $maxDown = max($maxDown, (float)$r['return_amount'], -(float)$r['net_amount']);
    }
    if ($mark) $maxUp = max($maxUp, (float)$mark['value']);
    $step = nice_step($maxUp + $maxDown);
    $top = ceil($maxUp / $step) * $step;
    $bot = -ceil($maxDown / $step) * $step;
    if ($top == $bot) $top = $bot + $step;
    $slots = $n + ($mark && !in_array($mark['week'], array_column($rows, 'week_start'), true) ? 1 : 0);
    $cw = ($W - $L - $R) / $slots;
    $x = fn($i) => $L + $cw * ($i + 0.5);
    $y = fn($v) => $T + ($top - $v) / ($top - $bot) * ($H - $T - $B);
    $bw = max(2, $cw * 0.62);

    $o = '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-labelledby="ct cd" preserveAspectRatio="none">';
    $o .= '<title id="ct">Doanh thu theo tuần</title><desc id="cd">Cột xanh lam là tiền bán, cột cam dưới trục là hàng trả, đường xanh ngọc là doanh thu thuần, '
        . $n . ' tuần từ ' . h($rows[0]['week_start']) . ' đến ' . h(end($rows)['week_start']) . '.</desc>';
    // lưới và nhãn trục tung
    for ($v = $bot; $v <= $top + 1e-6; $v += $step) {
        $yy = round($y($v), 1);
        $o .= '<line class="' . ($v == 0 ? 'axis0' : 'grid') . '" x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $yy . '" y2="' . $yy . '"/>';
        $o .= '<text class="tick" x="' . ($L - 8) . '" y="' . ($yy + 4) . '" text-anchor="end">' . short_money($v) . '</text>';
    }
    $every = max(1, (int)ceil($n / 12));
    $pts = [];
    foreach ($rows as $i => $r) {
        $cx = $x($i);
        $s = (float)$r['sales_amount']; $ret = (float)$r['return_amount']; $net = (float)$r['net_amount'];
        $o .= '<g class="wk"><title>Tuần ' . h($r['week_start']) . ': bán ' . money($s) . ', trả ' . money($ret) . ', thuần ' . money($net) . '</title>';
        $o .= '<rect class="bar-sale" x="' . round($cx - $bw / 2, 1) . '" y="' . round($y($s), 1) . '" width="' . round($bw, 1) . '" height="' . round(max(0, $y(0) - $y($s)), 1) . '"/>';
        if ($ret > 0) $o .= '<rect class="bar-return" x="' . round($cx - $bw / 2, 1) . '" y="' . round($y(0), 1) . '" width="' . round($bw, 1) . '" height="' . round(max(1, $y(-$ret) - $y(0)), 1) . '"/>';
        $o .= '<rect class="hit" x="' . round($cx - $cw / 2, 1) . '" y="' . $T . '" width="' . round($cw, 1) . '" height="' . ($H - $T - $B) . '"/></g>';
        $pts[] = round($cx, 1) . ',' . round($y($net), 1);
        if ($i % $every === 0) {
            $o .= '<text class="tick" x="' . round($cx, 1) . '" y="' . ($H - $B + 18) . '" text-anchor="middle">' . substr($r['week_start'], 8, 2) . '/' . substr($r['week_start'], 5, 2) . '</text>';
        }
    }
    $o .= '<polyline class="line-net" points="' . implode(' ', $pts) . '"/>';
    if ($mark) {
        $idx = array_search($mark['week'], array_column($rows, 'week_start'), true);
        $mx = $x($idx === false ? $n : $idx);
        $my = $y((float)$mark['value']);
        $o .= '<line class="mark-line" x1="' . round($mx, 1) . '" x2="' . round($mx, 1) . '" y1="' . $T . '" y2="' . ($H - $B) . '"/>';
        $o .= '<circle class="mark-dot" cx="' . round($mx, 1) . '" cy="' . round($my, 1) . '" r="7"><title>Dự báo tuần ' . h($mark['week']) . ': ' . money($mark['value']) . '</title></circle>';
    }
    $o .= '<text class="tick" x="' . $L . '" y="' . ($H - 6) . '">Năm ' . substr($rows[0]['week_start'], 0, 4)
        . ($rows[0]['week_start'][3] !== end($rows)['week_start'][3] ? '–' . substr(end($rows)['week_start'], 0, 4) : '') . ', nhãn là ngày/tháng của thứ Hai đầu tuần</text>';
    return $o . '</svg>';
}

/** Thanh ngang so sánh MAE giữa các mô hình (thanh ngắn hơn = sai ít hơn). */
function mae_bars(array $items): string
{
    if (!$items) return '';
    $max = max(array_column($items, 'value')) ?: 1;
    $o = '<div class="mae-bars" role="list">';
    foreach ($items as $it) {
        $pct = max(2, round($it['value'] / $max * 100, 1));
        $o .= '<div class="mae-row' . (!empty($it['best']) ? ' is-best' : '') . '" role="listitem">'
            . '<span class="mae-name">' . h($it['label']) . '</span>'
            . '<span class="mae-track"><span class="mae-fill ' . h($it['kind']) . '" style="width:' . $pct . '%"></span></span>'
            . '<span class="mae-val num">' . money($it['value']) . '</span></div>';
    }
    return $o . '</div>';
}
