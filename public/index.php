<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

try { require_login(); } catch (Throwable $e) { db_error_page($e); }

try { [$minW, $maxW] = week_range(); } catch (Throwable $e) { db_error_page($e); }

$from = valid_date($_GET['from'] ?? null) ? $_GET['from'] : $minW;
$to = valid_date($_GET['to'] ?? null) ? $_GET['to'] : $maxW;
$rows = $minW ? weekly_revenue($from, $to) : [];
$q = http_build_query(['from' => $from, 'to' => $to]);

$fc = isset($_GET['fid']) ? get_forecast((int)$_GET['fid']) : null;
$defaultTarget = $fc['target_week'] ?? ($to ? add_weeks($to, 1) : null);
$targets = [];
if ($minW) {
    for ($w = add_weeks($minW, 1); $w <= add_weeks($maxW, 1); $w = add_weeks($w, 1)) $targets[] = $w;
}
$models = cfg('models');
$selModel = isset($models[$_GET['model'] ?? '']) ? $_GET['model'] : cfg('model');
$info = $fc && $fc['model_info'] ? json_decode($fc['model_info'], true) : null;
$actual = $fc ? weekly_net($fc['target_week']) : null;

$tot = ['s' => 0, 'r' => 0, 'n' => 0, 'c' => 0];
foreach ($rows as $r) { $tot['s'] += $r['sales_amount']; $tot['r'] += $r['return_amount']; $tot['n'] += $r['net_amount']; $tot['c'] += $r['line_count']; }
$cur = cfg('currency');

page_header('Báo cáo và dự báo', 'report',
    'Doanh thu thuần của mỗi tuần bằng tiền bán trừ tiền hàng trả. Tuần tính từ thứ Hai, đơn vị bảng Anh.');

if (!$minW): ?>
  <div class="empty">
    <p>Chưa có giao dịch nào để lập báo cáo.</p>
    <a class="btn primary" href="import.php">Nhập dữ liệu</a>
  </div>
<?php page_footer(); exit; endif; ?>

<form class="toolbar panel" method="get" aria-label="Chọn kỳ báo cáo">
  <label class="field">Từ tuần <input type="date" name="from" value="<?= h($from) ?>"></label>
  <label class="field">Đến tuần <input type="date" name="to" value="<?= h($to) ?>"></label>
  <button type="submit">Xem kỳ này</button>
  <a class="btn" href="export.php?type=weekly&amp;<?= h($q) ?>" style="margin-left:auto">Xuất CSV doanh thu tuần</a>
</form>

<dl class="ledger" aria-label="Tổng của kỳ <?= h(vn_date($from)) ?> đến <?= h(vn_date($to)) ?>">
  <div><dt><span class="key sale"></span>Doanh số bán</dt><dd class="c-sale"><?= money($tot['s']) ?></dd></div>
  <div><dt><span class="key return"></span>Giá trị trả hàng</dt><dd class="c-return"><?= money($tot['r']) ?></dd></div>
  <div><dt><span class="key net"></span>Doanh thu thuần</dt><dd class="c-net"><?= money($tot['n']) ?></dd></div>
  <div><dt>Tỷ lệ trả hàng</dt><dd><?= $tot['s'] > 0 ? number_format($tot['r'] / $tot['s'] * 100, 1, ',', '.') : '0' ?>%
    <small><?= count($rows) ?> tuần</small></dd></div>
</dl>

<?php if (count($rows) > 1): ?>
<section class="panel" aria-labelledby="h-chart">
  <div class="panel-head">
    <h2 id="h-chart">Doanh thu từng tuần</h2>
    <div class="legend">
      <span><i class="key sale"></i>Bán</span>
      <span><i class="key return"></i>Trả (dưới trục 0)</span>
      <span><i class="line"></i>Doanh thu thuần</span>
      <?php if ($fc && $fc['status'] === 'done'): ?><span><i class="ring"></i>Dự báo tuần <?= h(vn_date($fc['target_week'])) ?></span><?php endif; ?>
    </div>
  </div>
  <?= weekly_chart($rows, $fc && $fc['status'] === 'done' && $fc['target_week'] >= $from && $fc['target_week'] <= add_weeks($to, 1)
      ? ['week' => $fc['target_week'], 'value' => (float)$fc['predicted_amount']] : null) ?>
</section>
<?php endif; ?>

<section class="panel" id="forecast" aria-labelledby="h-fc">
  <h2 id="h-fc">Dự báo tuần tiếp theo</h2>
  <p class="sub">Mô hình chỉ được xem các tuần trước tuần được chọn. Nếu tuần đó đã có số thực, web so ngay dự báo với thực tế.</p>
  <div class="forecast">
    <form method="post" action="forecast.php" data-busy="Đang dự báo…" style="display:grid;gap:14px;align-content:start">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= h($q) ?>">
      <label class="field">Tuần cần dự báo
        <select name="target_week">
          <?php foreach ($targets as $t): ?>
            <option value="<?= h($t) ?>"<?= $t === $defaultTarget ? ' selected' : '' ?>>Tuần <?= h(vn_date($t)) ?><?= $t > $maxW ? ' (chưa có số thực)' : '' ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">Mô hình
        <select name="model">
          <?php foreach ($models as $k => $label): ?>
            <option value="<?= h($k) ?>"<?= $k === $selModel ? ' selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button class="primary" type="submit" name="action" value="run">Dự báo</button>
      <p class="busy-msg" hidden>Đang gửi lịch sử doanh thu sang dịch vụ dự báo…</p>
    </form>

    <div aria-live="polite">
    <?php if (!$fc): ?>
      <div class="empty">Chọn một tuần và một mô hình rồi bấm Dự báo. Kết quả hiện ở đây.</div>
    <?php elseif ($fc['status'] === 'done'):
        $pred = (float)$fc['predicted_amount']; $base = (float)$fc['baseline_amount'];
        $dm = $actual === null ? null : $pred - $actual; $db = $actual === null ? null : $base - $actual; ?>
      <div class="slip">
        <div>
          <div class="lbl">Dự báo tuần <?= h(vn_date($fc['target_week'])) ?></div>
          <div class="val c-sale"><?= money($pred) ?></div>
          <div class="note muted"><?= h($models[$fc['model_version']] ?? $fc['model_version']) ?></div>
        </div>
        <div>
          <div class="lbl">Lấy doanh thu tuần trước</div>
          <div class="val"><?= money($base) ?></div>
          <?php if ($db !== null): ?><div class="note muted">lệch <?= ($db > 0 ? '+' : '') . money($db) ?></div><?php endif; ?>
        </div>
        <div>
          <div class="lbl">Thực tế</div>
          <?php if ($actual === null): ?>
            <div class="val muted">chưa có</div><div class="note muted">Tuần này chưa có giao dịch</div>
          <?php else: ?>
            <div class="val c-net"><?= money($actual) ?></div>
            <div class="note delta <?= abs($dm) <= abs($db) ? 'better' : 'worse' ?>">
              mô hình lệch <?= ($dm > 0 ? '+' : '') . money($dm) ?>,
              <?= abs($dm) <= abs($db) ? 'sát hơn' : 'kém hơn' ?> cách lấy tuần trước
            </div>
          <?php endif; ?>
        </div>
      </div>
      <p class="small muted" style="margin:10px 0 0">Căn cứ: các tuần từ <?= h(vn_date($fc['history_from'])) ?> đến <?= h(vn_date($fc['history_to'])) ?>.
        <?php if ($fc['error_message']): ?> <?= h($fc['error_message']) ?><?php endif; ?></p>
      <?php if ($info): $k = fn($x) => h(number_format(abs($x), 3, ',', '.')); $sg = fn($x) => $x < 0 ? '−' : '+'; ?>
      <div class="formula">
        <div class="small muted">Công thức mô hình tự học từ <?= (int)$info['train_samples'] ?> tuần trước đó. Hệ số càng lớn, tuần đó càng ảnh hưởng tới dự báo.</div>
        <div class="expr">dự báo = <b><?= ($info['a'][0] < 0 ? '−' : '') . $k($info['a'][0]) ?></b> × tuần T−1
          <?php foreach ([1, 2, 3] as $j): ?><?= $sg($info['a'][$j]) ?> <b><?= $k($info['a'][$j]) ?></b> × T−<?= $j + 1 ?> <?php endforeach; ?>
          <?= $sg($info['b_trend_per_week']) ?> <b><?= money(abs($info['b_trend_per_week'])) ?></b> × thứ tự tuần
          <?= $sg($info['c_intercept']) ?> <b><?= money(abs($info['c_intercept'])) ?></b></div>
        <div class="small muted">T−1 là tuần ngay trước tuần <?= h(vn_date($fc['target_week'])) ?>. Hệ số của thứ tự tuần là mức tăng (+) hay giảm (−) đều mỗi tuần.</div>
      </div>
      <?php endif; ?>
    <?php elseif ($fc['status'] === 'insufficient'): ?>
      <p class="notice warn">Chưa đủ dữ liệu để dự báo tuần <?= h(vn_date($fc['target_week'])) ?>. <?= h($fc['error_message']) ?></p>
    <?php else: ?>
      <p class="notice bad"><?= h($fc['error_message']) ?></p>
      <form method="post" action="forecast.php" class="toolbar" data-busy="Đang thử lại…">
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= h($q) ?>">
        <input type="hidden" name="target_week" value="<?= h($fc['target_week']) ?>">
        <input type="hidden" name="model" value="<?= h($fc['model_version']) ?>">
        <button class="primary" type="submit" name="action" value="run">Thử lại</button>
        <button type="submit" name="action" value="manual">Dùng doanh thu tuần trước</button>
      </form>
    <?php endif; ?>
    </div>
  </div>
</section>

<section class="panel flush" aria-labelledby="h-table">
  <div class="panel-head" style="padding:16px 20px 0"><h2 id="h-table">Bảng doanh thu theo tuần</h2>
    <span class="small muted">Bấm số giao dịch để xem các dòng tạo nên con số</span></div>
  <div class="tbl-wrap">
  <table>
    <thead><tr><th scope="col">Tuần bắt đầu</th><th scope="col" class="n">Doanh số bán</th><th scope="col" class="n">Giá trị trả hàng</th><th scope="col" class="n">Doanh thu thuần</th><th scope="col" class="n">Giao dịch</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $demo = $r['week_start'] === cfg('demo_week'); ?>
      <tr<?= $demo ? ' class="is-demo"' : '' ?>>
        <td><?= h(vn_date($r['week_start'])) ?><?= $demo ? ' <span class="tag neutral">tuần mẫu của đề</span>' : '' ?></td>
        <td class="n sale"><?= money($r['sales_amount']) ?></td>
        <td class="n return"><?= (float)$r['return_amount'] > 0 ? money($r['return_amount']) : '<span class="muted">0,00</span>' ?></td>
        <td class="n net"><?= money($r['net_amount']) ?></td>
        <td class="n"><a href="transactions.php?week=<?= h($r['week_start']) ?>&amp;<?= h($q) ?>"><?= number_format((int)$r['line_count'], 0, ',', '.') ?> dòng</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot><tr><td>Tổng kỳ</td><td class="n"><?= money($tot['s']) ?></td><td class="n"><?= money($tot['r']) ?></td><td class="n"><?= money($tot['n']) ?></td><td class="n"><?= number_format($tot['c'], 0, ',', '.') ?></td></tr></tfoot>
  </table>
  </div>
</section>
<?php page_footer();
