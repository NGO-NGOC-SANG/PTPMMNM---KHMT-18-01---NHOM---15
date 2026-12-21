<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

try { $u = require_login(); } catch (Throwable $e) { db_error_page($e); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$u['id']]);
    $old = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? ''); $again = (string)($_POST['again'] ?? '');
    if (!password_verify($old, (string)$st->fetchColumn())) {
        flash('Mật khẩu hiện tại không đúng.', 'err');
    } elseif ($new !== $again) {
        flash('Hai lần nhập mật khẩu mới không giống nhau.', 'err');
    } elseif ($new === $old) {
        flash('Mật khẩu mới phải khác mật khẩu hiện tại.', 'err');
    } elseif ($p = password_problem($new, $u['username'])) {
        flash($p, 'err');
    } else {
        set_password((int)$u['id'], $new, false);
        session_regenerate_id(true);
        flash('Đã đổi mật khẩu.');
        redirect('index.php');
    }
    redirect('account.php');
}

page_header('Tài khoản của bạn', 'account', (int)$u['must_change_password']
    ? 'Đây là lần đăng nhập đầu hoặc mật khẩu vừa được đặt lại. Hãy đặt mật khẩu riêng của bạn để tiếp tục.'
    : 'Đổi mật khẩu đăng nhập. Mật khẩu cần ít nhất 8 ký tự, có cả chữ và số.');
?>
<section class="panel" style="max-width:520px">
  <dl class="kv">
    <div><dt>Họ tên</dt><dd><?= h($u['full_name']) ?></dd></div>
    <div><dt>Tên đăng nhập</dt><dd><?= h($u['username']) ?></dd></div>
    <div><dt>Vai trò</dt><dd><?= $u['role'] === 'admin' ? 'Quản lý' : 'Nhân viên' ?></dd></div>
  </dl>
  <h2 style="margin-top:20px">Đổi mật khẩu</h2>
  <form method="post" class="auth-form" data-busy="Đang lưu…">
    <?= csrf_field() ?>
    <label class="field">Mật khẩu hiện tại <input type="password" name="current" autocomplete="current-password" required></label>
    <label class="field">Mật khẩu mới <input type="password" name="new" autocomplete="new-password" minlength="8" required></label>
    <label class="field">Nhập lại mật khẩu mới <input type="password" name="again" autocomplete="new-password" minlength="8" required></label>
    <button class="primary" type="submit">Lưu mật khẩu mới</button>
  </form>
</section>
<?php page_footer();
