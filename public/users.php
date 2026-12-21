<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

try { $me = require_admin(); } catch (Throwable $e) { db_error_page($e); }

/** Mật khẩu tạm 10 ký tự, có chữ và số, bỏ các ký tự dễ nhầm (0/O, 1/l) */
function temp_password(): string
{
    $letters = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
    $digits = '23456789';
    $all = $letters . $digits;
    $p = $letters[random_int(0, strlen($letters) - 1)] . $digits[random_int(0, 7)];
    for ($i = 0; $i < 8; $i++) $p .= $all[random_int(0, strlen($all) - 1)];
    return str_shuffle($p);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($action === 'create') {
            $pw = temp_password();
            create_user((string)$_POST['username'], (string)$_POST['full_name'], $pw, (string)($_POST['role'] ?? 'staff'));
            $_SESSION['reveal'] = ['user' => strtolower(trim((string)$_POST['username'])), 'pw' => $pw, 'why' => 'Tài khoản mới'];
        } elseif ($action === 'reset' && $id) {
            $st = db()->prepare('SELECT username FROM users WHERE id = ?'); $st->execute([$id]);
            if (!$name = $st->fetchColumn()) throw new RuntimeException('Không tìm thấy tài khoản.');
            $pw = temp_password();
            set_password($id, $pw, true);
            $_SESSION['reveal'] = ['user' => $name, 'pw' => $pw, 'why' => 'Mật khẩu đặt lại'];
        } elseif ($action === 'toggle' && $id) {
            if ($id === (int)$me['id']) throw new RuntimeException('Không thể tự khóa tài khoản của chính mình.');
            db()->prepare('UPDATE users SET is_active = 1 - is_active, failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$id]);
            flash('Đã cập nhật trạng thái tài khoản.');
        }
    } catch (Throwable $e) {
        flash($e->getMessage(), 'err');
    }
    redirect('users.php');
}

$reveal = $_SESSION['reveal'] ?? null;
unset($_SESSION['reveal']);
$users = db()->query('SELECT id, username, full_name, role, is_active, must_change_password, locked_until, last_login_at, created_at FROM users ORDER BY role, username')->fetchAll();

page_header('Quản lý nhân viên', 'users',
    'Tạo tài khoản cho nhân viên, đặt lại mật khẩu khi họ quên, khóa tài khoản của người đã nghỉ. Mật khẩu tạm chỉ hiện một lần.');
?>
<?php if ($reveal): ?>
<div class="notice good reveal" role="status">
  <b><?= h($reveal['why']) ?> cho <?= h($reveal['user']) ?></b>
  <p style="margin:6px 0">Mật khẩu tạm: <code class="pw"><?= h($reveal['pw']) ?></code></p>
  <p class="small" style="margin:0">Gửi mật khẩu này cho nhân viên. Họ sẽ phải đặt mật khẩu riêng ngay khi đăng nhập. Mật khẩu tạm sẽ không hiện lại.</p>
</div>
<?php endif; ?>

<section class="panel" aria-labelledby="h-new">
  <h2 id="h-new">Thêm nhân viên</h2>
  <form method="post" class="toolbar" data-busy="Đang tạo…">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <label class="field">Họ tên <input type="text" name="full_name" maxlength="100" required></label>
    <label class="field">Tên đăng nhập <input type="text" name="username" pattern="[a-z0-9_.]{3,30}" title="3–30 ký tự: chữ thường không dấu, số, dấu chấm, gạch dưới" autocapitalize="none" required></label>
    <label class="field">Vai trò
      <select name="role"><option value="staff">Nhân viên</option><option value="admin">Quản lý</option></select>
    </label>
    <button class="primary" type="submit">Tạo tài khoản</button>
  </form>
</section>

<section class="panel flush" aria-labelledby="h-users">
  <div class="panel-head" style="padding:16px 20px 0"><h2 id="h-users">Danh sách tài khoản</h2></div>
  <div class="tbl-wrap">
  <table>
    <thead><tr><th scope="col">Họ tên</th><th scope="col">Tên đăng nhập</th><th scope="col">Vai trò</th><th scope="col">Trạng thái</th><th scope="col">Đăng nhập gần nhất</th><th scope="col">Thao tác</th></tr></thead>
    <tbody>
    <?php foreach ($users as $x):
        $locked = $x['locked_until'] && strtotime($x['locked_until']) > time(); ?>
      <tr>
        <td><?= h($x['full_name']) ?><?= (int)$x['id'] === (int)$me['id'] ? ' <span class="tag neutral">bạn</span>' : '' ?></td>
        <td><?= h($x['username']) ?></td>
        <td><?= $x['role'] === 'admin' ? 'Quản lý' : 'Nhân viên' ?></td>
        <td><?php if (!(int)$x['is_active']): ?><span class="tag bad">đã khóa</span>
            <?php elseif ($locked): ?><span class="tag return">tạm khóa do sai mật khẩu</span>
            <?php elseif ((int)$x['must_change_password']): ?><span class="tag neutral">chờ đổi mật khẩu</span>
            <?php else: ?><span class="tag good">đang dùng</span><?php endif; ?></td>
        <td class="small muted"><?= $x['last_login_at'] ? h(vn_date($x['last_login_at']) . ' ' . substr($x['last_login_at'], 11, 5)) : 'chưa đăng nhập' ?></td>
        <td>
          <form method="post" style="display:inline" data-busy="…">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
            <button type="submit" name="action" value="reset" class="btn-sm">Đặt lại mật khẩu</button>
            <?php if ((int)$x['id'] !== (int)$me['id']): ?>
              <button type="submit" name="action" value="toggle" class="btn-sm"><?= (int)$x['is_active'] ? 'Khóa' : 'Mở khóa' ?></button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php page_footer();
