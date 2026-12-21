<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

try { db(); } catch (Throwable $e) { db_error_page($e); }
$next = safe_next($_GET['next'] ?? $_POST['next'] ?? 'index.php');
if (current_user()) redirect($next);

$error = null;
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = (string)($_POST['username'] ?? '');
    [$ok, $res] = attempt_login($username, (string)($_POST['password'] ?? ''));
    if ($ok) {
        flash('Xin chào ' . $res['full_name'] . '.');
        redirect((int)$res['must_change_password'] ? 'account.php' : $next);
    }
    $error = $res;
}
$f = flash();
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Đăng nhập – Sổ doanh thu tuần</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="style.css">
</head>
<body class="auth-page">
<main class="auth-card" id="main">
  <div class="brand auth-brand">
    <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
    <span><b>Sổ doanh thu tuần</b><small>Dành cho nhân viên cửa hàng</small></span>
  </div>
  <h1>Đăng nhập</h1>
  <?php if ($f): ?><p class="notice <?= $f['type'] === 'ok' ? 'good' : 'bad' ?>" role="status"><?= h($f['msg']) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="notice bad" role="alert"><?= h($error) ?></p><?php endif; ?>
  <form method="post" class="auth-form" data-busy="Đang đăng nhập…">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <label class="field">Tên đăng nhập
      <input type="text" name="username" value="<?= h($username) ?>" autocomplete="username" autocapitalize="none" required autofocus>
    </label>
    <label class="field">Mật khẩu
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button class="primary" type="submit">Đăng nhập</button>
  </form>
  <p class="small muted">Quên mật khẩu? Nhờ quản lý cửa hàng đặt lại trong trang Quản lý nhân viên.</p>
</main>
</body>
</html>
