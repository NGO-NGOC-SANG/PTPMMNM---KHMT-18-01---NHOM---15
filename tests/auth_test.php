<?php
/*
 * Test tài khoản: tạo nhân viên, mật khẩu được mã hóa, đăng nhập đúng/sai,
 * khóa sau 5 lần sai, tài khoản bị khóa không đăng nhập được.
 * Chạy: php tests/auth_test.php   (dùng SQLite tạm, không đụng MySQL)
 */
declare(strict_types=1);
$dbFile = sys_get_temp_dir() . '/rf_auth_' . getmypid() . '.sqlite';
putenv("DB_DSN=sqlite:$dbFile");
require __DIR__ . '/../src/bootstrap.php';
db()->exec(file_get_contents(__DIR__ . '/../db/schema.sqlite.sql'));
$fail = 0;
function check(string $name, bool $ok, string $d = ''): void { global $fail; echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($d ? "  ($d)" : '') . PHP_EOL; if (!$ok) $fail++; }

$id = create_user('lan.nv', 'Nguyễn Văn Lan', 'MatKhau123', 'staff');
$hash = db()->query("SELECT password_hash FROM users WHERE id = $id")->fetchColumn();
check('Mật khẩu lưu dạng mã hóa, không lưu chữ thường', $hash !== 'MatKhau123' && password_verify('MatKhau123', $hash));
check('Đăng nhập đúng mật khẩu', attempt_login('lan.nv', 'MatKhau123')[0] === true);
check('Sai mật khẩu bị từ chối', attempt_login('lan.nv', 'sai')[0] === false);
check('Tên không tồn tại bị từ chối, cùng thông báo', attempt_login('khongco', 'x')[1] === attempt_login('lan.nv', 'sai')[1]);
for ($i = 0; $i < 5; $i++) [$ok, $msg] = attempt_login('lan.nv', 'sai');
check('Sai 5 lần: tạm khóa, kể cả khi sau đó nhập đúng', attempt_login('lan.nv', 'MatKhau123')[0] === false, $msg);
db()->exec("UPDATE users SET locked_until = NULL, is_active = 0 WHERE id = $id");
check('Tài khoản bị quản lý khóa không đăng nhập được', attempt_login('lan.nv', 'MatKhau123')[0] === false);
try { create_user('lan.nv', 'Trùng', 'MatKhau123'); $dup = false; } catch (RuntimeException $e) { $dup = true; }
check('Không tạo được tên đăng nhập trùng', $dup);
check('Mật khẩu yếu bị từ chối', password_problem('12345678') !== null && password_problem('abcdefgh') !== null && password_problem('Abc12345') === null);
check('Chỉ cho quay lại trang nội bộ', safe_next('https://evil.example/x') === 'index.php' && safe_next('compare.php?from=2011-10-03') === 'compare.php?from=2011-10-03');
@unlink($dbFile);
echo $fail ? "\n$fail kiểm tra THẤT BẠI\n" : "\nTẤT CẢ ĐẠT\n";
exit($fail ? 1 : 0);
