<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

try { require_login(); } catch (Throwable $e) { db_error_page($e); }

$f = [
    'week'      => valid_date($_GET['week'] ?? null) ? $_GET['week'] : null,
    'date_from' => valid_date($_GET['date_from'] ?? null) ? $_GET['date_from'] : null,
    'date_to'   => valid_date($_GET['date_to'] ?? null) ? $_GET['date_to'] : null,
    'type'      => in_array($_GET['type'] ?? '', ['sale', 'return'], true) ? $_GET['type'] : null,
];
// kỳ báo cáo để quay lại đúng chỗ
$back = http_build_query(['from' => $_GET['from'] ?? '', 'to' => $_GET['to'] ?? '']);

try { $rows = transactions($f); } catch (Throwable $e) { db_error_page($e); }
$sum = ['sale' => 0, 'return' => 0];
foreach ($rows as $r) $sum[$r['line_type']] += $r['amount'];

$title = $f['week'] ? 'Giao dịch tuần ' . vn_date($f['week']) : 'Tra cứu giao dịch';
page_header($title, 'tx', $f['week']
    ? 'Các dòng bán và trả tạo nên doanh thu của tuần bắt đầu ' . h(vn_date($f['week'])) . '.'
    : 'Lọc giao dịch theo khoảng ngày và loại. Hiển thị tối đa 1.000 dòng.');
?>
<?php if ($f['week']): ?>
<div class="toolbar" style="margin-bottom:16px">
  <a class="btn" href="index.php?<?= h($back) ?>#h-table">Quay lại báo cáo</a>
  <a class="btn" href="export.php?type=transactions&amp;week=<?= h($f['week']) ?>">Xuất CSV tuần này</a>
</div>
<?php endif; ?>

<form class="toolbar panel" method="get" aria-label="Lọc giao dịch">
  <label class="field">Từ ngày <input type="date" name="date_from" value="<?= h($f['date_from']) ?>"></label>
  <label class="field">Đến ngày <input type="date" name="date_to" value="<?= h($f['date_to']) ?>"></label>
  <label class="field">Loại
    <select name="type"><option value="">Bán và trả</option>
      <option value="sale"<?= $f['type'] === 'sale' ? ' selected' : '' ?>>Chỉ bán</option>
      <option value="return"<?= $f['type'] === 'return' ? ' selected' : '' ?>>Chỉ trả</option></select>
  </label>
  <button type="submit">Lọc</button>
</form>

<dl class="ledger" aria-label="Tổng của các dòng đang hiển thị">
  <div><dt><span class="key sale"></span>Bán</dt><dd class="c-sale"><?= money($sum['sale']) ?></dd></div>
  <div><dt><span class="key return"></span>Trả</dt><dd class="c-return"><?= money($sum['return']) ?></dd></div>
  <div><dt><span class="key net"></span>Thuần</dt><dd class="c-net"><?= money($sum['sale'] - $sum['return']) ?></dd></div>
  <div><dt>Số dòng</dt><dd><?= number_format(count($rows), 0, ',', '.') ?><?php if (count($rows) >= 1000): ?> <small>tối đa 1.000</small><?php endif; ?></dd></div>
</dl>

<section class="panel flush">
  <div class="tbl-wrap">
  <table>
    <thead><tr><th scope="col">Thời điểm</th><th scope="col">Hóa đơn</th><th scope="col">Mã hàng</th><th scope="col">Mô tả</th><th scope="col" class="n">Số lượng</th><th scope="col" class="n">Đơn giá</th><th scope="col">Loại</th><th scope="col" class="n">Thành tiền</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $ret = $r['line_type'] === 'return'; ?>
      <tr><td><?= h(vn_date($r['invoiced_at'])) ?> <span class="muted"><?= h(substr($r['invoiced_at'], 11, 5)) ?></span></td>
        <td><?= h($r['invoice_no']) ?></td><td><?= h($r['stock_code']) ?></td>
        <td style="white-space:normal;min-width:220px"><?= h($r['description']) ?></td>
        <td class="n"><?= (int)$r['quantity'] ?></td><td class="n"><?= money($r['unit_price']) ?></td>
        <td><span class="tag <?= $ret ? 'return' : 'sale' ?>"><?= $ret ? 'Trả' : 'Bán' ?></span></td>
        <td class="n <?= $ret ? 'return' : '' ?>"><?= $ret ? '−' : '' ?><?= money($r['amount']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="8" class="muted">Không có giao dịch khớp bộ lọc. Thử mở rộng khoảng ngày.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php page_footer();
