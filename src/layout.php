<?php
require_once __DIR__ . '/charts.php';

/** Khung trang: thanh bên trái theo đúng thứ tự công việc của nhân viên */
function page_header(string $title, string $active, string $lead = ''): void
{
    $steps = [
        'import'  => ['import.php', 'Nhập dữ liệu', 'Tải giao dịch bán và trả hàng'],
        'tx'      => ['transactions.php', 'Giao dịch', 'Tra cứu theo ngày hoặc tuần'],
        'report'  => ['index.php', 'Báo cáo và dự báo', 'Doanh thu tuần, dự báo tuần sau'],
        'compare' => ['compare.php', 'Đối chiếu sai số', 'Dự báo so với số thực'],
    ];
    $me = current_user();
    if ($me && $me['role'] === 'admin') $steps['users'] = ['users.php', 'Quản lý nhân viên', 'Tài khoản đăng nhập'];
    $py = python_health();
    ?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> – Sổ doanh thu tuần</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="style.css">
</head>
<body>
<a class="skip" href="#main">Bỏ qua menu</a>
<div class="shell">
  <aside class="rail">
    <a class="brand" href="index.php">
      <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
      <span><b>Sổ doanh thu tuần</b><small>Cửa hàng bán lẻ trực tuyến, Anh</small></span>
    </a>
    <nav aria-label="Các bước làm việc">
      <ol class="steps">
        <?php $i = 0; foreach ($steps as $k => [$url, $label, $hint]): $i++; ?>
        <li><a href="<?= $url ?>"<?= $k === $active ? ' aria-current="page"' : '' ?>>
          <span class="step-no"><?= $k === 'users' ? '•' : $i ?></span>
          <span><span class="step-label"><?= h($label) ?></span><span class="step-hint"><?= h($hint) ?></span></span>
        </a></li>
        <?php endforeach; ?>
      </ol>
    </nav>
    <?php if ($me): ?>
    <div class="who">
      <span class="avatar" aria-hidden="true"><?= h(mb_strtoupper(mb_substr(trim(strrchr(' ' . $me['full_name'], ' ')), 0, 1))) ?></span>
      <span><b><?= h($me['full_name']) ?></b><small><?= $me['role'] === 'admin' ? 'Quản lý' : 'Nhân viên' ?></small></span>
      <span class="who-actions">
        <a href="account.php"<?= $active === 'account' ? ' aria-current="page"' : '' ?>>Tài khoản</a>
        <form method="post" action="logout.php"><?= csrf_field() ?><button type="submit" class="linklike">Đăng xuất</button></form>
      </span>
    </div>
    <?php endif; ?>
    <div class="rail-foot">
      <p class="svc <?= $py ? 'on' : 'off' ?>"><span class="dot" aria-hidden="true"></span>
        Dịch vụ dự báo <?= $py ? 'đang chạy' : 'chưa chạy' ?></p>
      <p>Đơn vị tiền: bảng Anh (<?= h(cfg('currency')) ?>)</p>
      <p>Dữ liệu: UCI Online Retail</p>
    </div>
  </aside>
  <main id="main">
    <header class="page-head">
      <h1><?= h($title) ?></h1>
      <?php if ($lead): ?><p class="lead"><?= $lead ?></p><?php endif; ?>
    </header>
    <?php if ($f = flash()): ?>
      <p class="notice <?= $f['type'] === 'ok' ? 'good' : 'bad' ?>" role="status"><?= h($f['msg']) ?></p>
    <?php endif;
}

function page_footer(): void
{
    ?>
    <footer class="foot">Đề 12, học phần FIT4111. Mã nguồn MIT, dữ liệu Chen (2015), UCI Machine Learning Repository, CC BY 4.0.</footer>
  </main>
</div>
<div class="busy-bar" aria-hidden="true"></div>
<script>
// Thông báo bằng chữ khi đang xử lý: khóa nút, đổi chữ, hiện thanh chạy trên cùng
document.querySelectorAll('form[data-busy]').forEach(function (f) {
  f.addEventListener('submit', function (e) {
    var b = e.submitter || f.querySelector('button[type=submit]');
    if (b && b.name) { var h = document.createElement('input'); h.type = 'hidden'; h.name = b.name; h.value = b.value; f.appendChild(h); }
    f.querySelectorAll('button').forEach(function (x) { x.disabled = true; });
    if (b) { b.dataset.label = b.textContent; b.textContent = b.dataset.busyText || f.dataset.busy; }
    var s = f.querySelector('.busy-msg'); if (s) s.hidden = false;
    document.body.classList.add('is-busy'); f.setAttribute('aria-busy', 'true');
  });
});
window.addEventListener('pageshow', function () {
  document.body.classList.remove('is-busy');
  document.querySelectorAll('button[data-label]').forEach(function (b) { b.textContent = b.dataset.label; b.disabled = false; });
});
</script>
</body>
</html><?php
}

function db_error_page(Throwable $e): void
{
    http_response_code(500);
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="style.css">';
    echo '<main id="main" class="solo"><h1>Không kết nối được cơ sở dữ liệu</h1><p class="notice bad">' . h($e->getMessage()) . '</p>';
    echo '<p>Mở XAMPP Control Panel và bấm <b>Start</b> ở dòng <b>MySQL</b>, rồi tải lại trang.</p></main>';
    exit;
}
