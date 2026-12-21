<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

try { require_login(); } catch (Throwable $e) { db_error_page($e); }

try { $rows = forecasts_with_actual(); } catch (Throwable $e) { db_error_page($e); }

$models = cfg('models');
$from = valid_date($_GET['from'] ?? null) ? $_GET['from'] : cfg('test_from');
$to = valid_date($_GET['to'] ?? null) ? $_GET['to'] : cfg('test_to');
// MAE theo từng mô hình trên các tuần của tập thử, so với cách lấy tuần trước trên CÙNG các tuần đó
$sum = [];
foreach ($rows as $r) {
    if ($r['status'] !== 'done' || $r['actual_amount'] === null || $r['model_version'] === 'manual-baseline') continue;
    if ($r['target_week'] < $from || $r['target_week'] > $to) continue;
    $m = $r['model_version'];
    $sum[$m] ??= ['n' => 0, 'ae' => 0.0, 'aeBase' => 0.0];
    $sum[$m]['n']++;
    $sum[$m]['ae'] += abs($r['predicted_amount'] - $r['actual_amount']);
    $sum[$m]['aeBase'] += abs($r['baseline_amount'] - $r['actual_amount']);
}
$bars = [];
foreach (array_keys($models) as $m) {
    if (!isset($sum[$m])) continue;
    $bars[] = ['label' => $models[$m], 'value' => $sum[$m]['ae'] / $sum[$m]['n'],
               'kind' => $m === 'baseline' ? 'baseline' : ($m === 'ma4-v1' ? 'ma4' : 'model')];
}
if ($bars) { $best = min(array_column($bars, 'value')); foreach ($bars as &$b) $b['best'] = $b['value'] == $best; unset($b); }
$status = ['done' => ['Xong', 'good'], 'failed' => ['Lỗi', 'bad'], 'insufficient' => ['Thiếu dữ liệu', 'neutral'], 'pending' => ['Đang chờ', 'neutral']];

page_header('Đối chiếu sai số', 'compare',
    'So số dự báo với số thực của cùng tuần. Sai số tính bằng bảng Anh; càng gần 0 càng tốt.');
?>
<form class="toolbar panel" method="post" action="forecast.php" data-busy="Đang đánh giá…">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="batch">
  <label class="field">Tập thử từ tuần <input type="date" name="from" value="<?= h($from) ?>" required></label>
  <label class="field">đến tuần <input type="date" name="to" value="<?= h($to) ?>" required></label>
  <button class="primary" type="submit">Đánh giá cả 3 mô hình</button>
  <p class="busy-msg" hidden>Đang dự báo lần lượt từng tuần bằng cả 3 mô hình, mỗi tuần chỉ dùng các tuần trước nó. Có thể mất khoảng nửa phút.</p>
</form>

<section class="panel" aria-labelledby="h-mae">
  <h2 id="h-mae">Sai số trung bình mỗi tuần (MAE), tập thử <?= h(vn_date($from)) ?> đến <?= h(vn_date($to)) ?></h2>
  <p class="sub">Thanh càng ngắn, mô hình càng đoán sát. MAE là trung bình độ lệch giữa dự báo và thực tế, bỏ dấu âm.</p>
  <?php if ($bars): ?>
    <?= mae_bars($bars) ?>
    <div class="tbl-wrap" style="margin-top:16px;border:1px solid var(--rule);border-radius:8px">
    <table>
      <thead><tr><th scope="col">Mô hình</th><th scope="col" class="n">Số tuần</th><th scope="col" class="n">MAE mô hình</th><th scope="col" class="n">MAE lấy tuần trước</th><th scope="col">So với lấy tuần trước</th></tr></thead>
      <tbody>
      <?php foreach (array_keys($models) as $m): if (!isset($sum[$m])) continue; $s = $sum[$m]; $mae = $s['ae'] / $s['n']; $maeB = $s['aeBase'] / $s['n']; ?>
        <tr><td><?= h($models[$m]) ?></td><td class="n"><?= $s['n'] ?></td><td class="n"><b><?= money($mae) ?></b></td><td class="n"><?= money($maeB) ?></td>
          <td><?= $m === 'baseline' ? '<span class="tag neutral">chính là mốc so sánh</span>'
              : ($mae < $maeB ? '<span class="tag good">sát hơn ' . money($maeB - $mae) . '</span>' : '<span class="tag bad">kém hơn ' . money($mae - $maeB) . '</span>') ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php else: ?>
    <div class="empty">Chưa có dự báo nào trong khoảng này có số thực để so. Bấm "Đánh giá cả 3 mô hình" ở trên.</div>
  <?php endif; ?>
</section>

<section class="panel flush" aria-labelledby="h-all">
  <div class="panel-head" style="padding:16px 20px 0"><h2 id="h-all">Tất cả dự báo đã lưu</h2>
    <span class="small muted">Lệch = dự báo trừ thực tế. Âm là đoán thiếu, dương là đoán thừa.</span></div>
  <div class="tbl-wrap">
  <table>
    <thead><tr><th scope="col">Tuần</th><th scope="col">Mô hình</th><th scope="col">Căn cứ</th><th scope="col" class="n">Dự báo</th><th scope="col" class="n">Lấy tuần trước</th><th scope="col" class="n">Thực tế</th><th scope="col" class="n">Lệch mô hình</th><th scope="col" class="n">Lệch tuần trước</th><th scope="col">Trạng thái</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
        $has = $r['status'] === 'done' && $r['actual_amount'] !== null;
        $dm = $has ? $r['predicted_amount'] - $r['actual_amount'] : null;
        $db = $has ? $r['baseline_amount'] - $r['actual_amount'] : null;
        [$st, $sc] = $status[$r['status']] ?? [$r['status'], 'neutral']; ?>
      <tr>
        <td><?= h(vn_date($r['target_week'])) ?></td>
        <td><?= h($models[$r['model_version']] ?? $r['model_version']) ?></td>
        <td class="small muted"><?= h(vn_date($r['history_from'])) ?> đến <?= h(vn_date($r['history_to'])) ?></td>
        <td class="n sale"><?= $r['predicted_amount'] === null ? '–' : money($r['predicted_amount']) ?></td>
        <td class="n"><?= $r['baseline_amount'] === null ? '–' : money($r['baseline_amount']) ?></td>
        <td class="n net"><?= $r['actual_amount'] === null ? '<span class="muted">chưa có</span>' : money($r['actual_amount']) ?></td>
        <td class="n delta <?= $dm === null || $r['model_version'] === 'baseline' ? '' : (abs($dm) <= abs($db) ? 'better' : 'worse') ?>"><?= $dm === null ? '' : ($dm > 0 ? '+' : '') . money($dm) ?></td>
        <td class="n muted"><?= $db === null ? '' : ($db > 0 ? '+' : '') . money($db) ?></td>
        <td><span class="tag <?= $sc ?>"><?= h($st) ?></span></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="9" class="muted">Chưa có dự báo nào. Vào Báo cáo và dự báo để chạy thử một tuần.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php page_footer();
