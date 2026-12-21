<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

try { require_login(); } catch (Throwable $e) { db_error_page($e); }
verify_csrf();

$dir = cfg('upload_dir');
if (!is_dir($dir)) mkdir($dir, 0775, true);
$preview = null;
$staged = null;
$action = $_POST['action'] ?? '';

try {
    if ($action === 'upload' || $action === 'uci' || $action === 'demo') {
        @set_time_limit(0);
        ini_set('memory_limit', '1024M');
        if ($action === 'uci' || $action === 'demo') {
            $src = cfg($action === 'uci' ? 'uci_csv' : 'demo_week_csv');
            if (!is_file($src)) throw new RuntimeException('Chưa có tệp ' . basename($src) . '. Xem README mục Dữ liệu để tải và chuyển đổi bộ UCI.');
            $name = basename($src);
        } else {
            $f = $_FILES['csv'] ?? null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Chưa chọn tệp hoặc tải lên lỗi.');
            if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'csv') throw new RuntimeException('Chỉ nhận tệp .csv');
            $src = $f['tmp_name'];
            $name = basename($f['name']);
        }
        $sha = hash_file('sha256', $src);
        if ($b = batch_by_sha($sha)) {
            throw new RuntimeException("Tệp này đã được nhập lúc {$b['created_at']} (lần nhập #{$b['id']}). Web không nhập lại để tránh trùng giao dịch.");
        }
        $dest = "$dir/$sha.csv";
        if (!is_file($dest)) {
            $action === 'upload' ? move_uploaded_file($src, $dest) : copy($src, $dest);
        }
        $preview = preview_file($dest);
        $staged = ['sha' => $sha, 'name' => $name];
    } elseif ($action === 'confirm') {
        $sha = (string)($_POST['sha'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $sha) || !is_file("$dir/$sha.csv")) throw new RuntimeException('Không tìm thấy tệp đã xem trước, hãy tải lên lại.');
        $s = import_file("$dir/$sha.csv", (string)($_POST['name'] ?? 'upload.csv'));
        @unlink("$dir/$sha.csv");   // đã nằm trong CSDL, không cần giữ bản sao
        $f = fn($n) => number_format($n, 0, ',', '.');
        flash("Đã nhập lần #{$s['batch_id']}: {$f($s['valid'])} dòng mới, {$f($s['errors'])} dòng lỗi, {$f($s['duplicates'])} dòng trùng đã bỏ qua.");
        redirect('index.php');
    }
} catch (Throwable $e) {
    flash($e->getMessage(), 'err');
    redirect('import.php');
}

$batches = db()->query('SELECT * FROM import_batch ORDER BY id DESC LIMIT 10')->fetchAll();
$nf = fn($n) => number_format((int)$n, 0, ',', '.');
page_header('Nhập dữ liệu bán và trả hàng', 'import',
    'Mỗi lần nhập, web cho xem trước số dòng hợp lệ, dòng lỗi và dòng trùng. Chỉ khi bạn xác nhận, dữ liệu mới được lưu.');
?>

<?php if ($preview): ?>
<section class="panel" aria-labelledby="h-prev">
  <h2 id="h-prev">Xem trước: <?= h($staged['name']) ?></h2>
  <p class="sub"><?= $nf($preview['invoices']) ?> hóa đơn, <?= $nf($preview['sale_lines']) ?> dòng bán, <?= $nf($preview['return_lines']) ?> dòng trả,
    <?= count($preview['weeks']) ?> tuần<?php if ($preview['weeks']): ?> từ <?= h(vn_date($preview['weeks'][0])) ?> đến <?= h(vn_date(end($preview['weeks']))) ?><?php endif; ?>.</p>
  <div class="counts">
    <div class="ok"><b><?= $nf($preview['valid']) ?></b><span>dòng hợp lệ sẽ được lưu</span></div>
    <div class="err"><b><?= $nf($preview['error_count']) ?></b><span>dòng lỗi bị bỏ, có lý do bên dưới</span></div>
    <div class="dup"><b><?= $nf($preview['dup_in_file']) ?></b><span>dòng trùng trong tệp bị bỏ qua</span></div>
  </div>
  <form method="post" class="toolbar" data-busy="Đang lưu…">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="confirm">
    <input type="hidden" name="sha" value="<?= h($staged['sha']) ?>">
    <input type="hidden" name="name" value="<?= h($staged['name']) ?>">
    <button class="primary" type="submit">Lưu <?= $nf($preview['valid']) ?> dòng hợp lệ</button>
    <a class="btn" href="import.php">Hủy</a>
    <p class="busy-msg" hidden>Đang ghi vào cơ sở dữ liệu. Với bộ UCI, bước này có thể mất vài phút.</p>
  </form>
  <?php if ($preview['errors']): ?>
  <h3 style="font-size:15px;margin:22px 0 8px">Dòng lỗi (tối đa 50 dòng đầu)</h3>
  <div class="tbl-wrap" style="max-height:320px;border:1px solid var(--rule);border-radius:8px">
    <table>
      <thead><tr><th scope="col">Dòng</th><th scope="col">Lý do</th><th scope="col">Nội dung gốc</th></tr></thead>
      <tbody>
      <?php foreach ($preview['errors'] as $er): ?>
        <tr><td class="n"><?= (int)$er['line'] ?></td><td><span class="tag bad"><?= h($er['reason']) ?></span></td><td class="small muted"><?= h(mb_strimwidth($er['raw'], 0, 90, '…')) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php else: ?>
<div class="sources">
  <section class="source" aria-labelledby="h-uci">
    <h3 id="h-uci">Bộ dữ liệu UCI Online Retail</h3>
    <p>541.909 dòng giao dịch từ 01/12/2010 đến 09/12/2011 của một cửa hàng bán lẻ trực tuyến ở Anh. Tệp đã chuyển sẵn sang CSV.</p>
    <form method="post" data-busy="Đang đọc tệp…">
      <?= csrf_field() ?>
      <button class="primary" type="submit" name="action" value="uci"<?= is_file(cfg('uci_csv')) ? '' : ' disabled' ?>>Xem trước bộ UCI</button>
      <p class="busy-msg" hidden>Đang kiểm tra từng dòng, khoảng 10 đến 30 giây.</p>
    </form>
    <?php if (!is_file(cfg('uci_csv'))): ?><p class="small" style="color:var(--bad)">Chưa có tệp data/uci/online_retail.csv. Xem README mục Lấy dữ liệu.</p><?php endif; ?>
  </section>
  <section class="source" aria-labelledby="h-demo">
    <h3 id="h-demo">Tuần mẫu của đề</h3>
    <p>Tuần 12/12/2011: bán 10 món giá 100, trả lại 2 món cùng giá. Doanh thu thuần phải ra 800.</p>
    <form method="post" data-busy="Đang đọc tệp…">
      <?= csrf_field() ?>
      <button type="submit" name="action" value="demo">Xem trước tuần mẫu</button>
    </form>
  </section>
  <section class="source" aria-labelledby="h-up">
    <h3 id="h-up">Tệp CSV của bạn</h3>
    <p>Cần các cột InvoiceNo, StockCode, Quantity, InvoiceDate, UnitPrice (Description, CustomerID, Country không bắt buộc).</p>
    <form method="post" enctype="multipart/form-data" data-busy="Đang tải lên…" style="display:grid;gap:10px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload">
      <label class="field">Chọn tệp .csv <input type="file" name="csv" accept=".csv" required></label>
      <button type="submit">Tải lên và xem trước</button>
    </form>
  </section>
</div>

<section class="panel" style="margin-top:20px" aria-labelledby="h-rules">
  <h2 id="h-rules">Quy tắc khi đọc dữ liệu</h2>
  <ul class="rules">
    <li><span class="tag return">trả</span> Hóa đơn bắt đầu bằng chữ C, hoặc số lượng âm, được tính là hàng trả và trừ vào tuần của ngày trả.</li>
    <li><span class="tag bad">lỗi</span> Đơn giá bằng 0 hoặc âm, ngày không đọc được, số sai định dạng, dòng điều chỉnh kế toán (mã hàng B).</li>
    <li><span class="tag neutral">trùng</span> Cùng hóa đơn, mã hàng, thời điểm, số lượng và đơn giá với một dòng đã có. Nhập lại cùng một tệp bị từ chối.</li>
    <li>Không lưu mã khách hàng (CustomerID).</li>
  </ul>
</section>
<?php endif; ?>

<section class="panel flush" aria-labelledby="h-hist">
  <div class="panel-head" style="padding:16px 20px 0"><h2 id="h-hist">Các lần đã nhập</h2></div>
  <div class="tbl-wrap">
  <table>
    <thead><tr><th scope="col">Lần</th><th scope="col">Tệp</th><th scope="col">Thời gian</th><th scope="col" class="n">Tổng dòng</th><th scope="col" class="n">Đã lưu</th><th scope="col" class="n">Lỗi</th><th scope="col" class="n">Trùng</th></tr></thead>
    <tbody>
    <?php foreach ($batches as $b): ?>
      <tr><td>#<?= (int)$b['id'] ?></td><td><?= h($b['file_name']) ?></td><td><?= h($b['created_at']) ?></td>
        <td class="n"><?= $nf($b['total_rows']) ?></td><td class="n"><?= $nf($b['valid_rows']) ?></td><td class="n"><?= $nf($b['error_rows']) ?></td><td class="n"><?= $nf($b['duplicate_rows']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$batches): ?><tr><td colspan="7" class="muted">Chưa nhập lần nào. Bắt đầu với bộ UCI ở trên.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</section>
<?php page_footer();
