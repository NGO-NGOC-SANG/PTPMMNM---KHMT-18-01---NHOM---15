<?php
/*
 * Tạo CSDL rỗng và các bảng.
 *   php setup_db.php          -> tạo nếu chưa có
 *   php setup_db.php --reset  -> xóa sạch dữ liệu rồi tạo lại
 */
declare(strict_types=1);
$c = require __DIR__ . '/config.php';
$reset = in_array('--reset', $argv ?? [], true);

try {
    if (str_starts_with($c['db_dsn'], 'sqlite:')) {
        $pdo = new PDO($c['db_dsn'], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($reset) {
            foreach (['forecast', 'import_error', 'transaction_line', 'import_batch'] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
        }
        $pdo->exec(file_get_contents(__DIR__ . '/db/schema.sqlite.sql'));
    } else {
        if (!preg_match('/dbname=([A-Za-z0-9_]+)/', $c['db_dsn'], $m)) {
            throw new RuntimeException('db_dsn thiếu dbname');
        }
        $dbName = $m[1];
        $serverDsn = preg_replace('/dbname=[A-Za-z0-9_]+;?/', '', $c['db_dsn']);
        $pdo = new PDO($serverDsn, $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        if ($reset) $pdo->exec("DROP DATABASE IF EXISTS `$dbName`");
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `$dbName`");
        foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/db/schema.mysql.sql')))) as $stmt) {
            $stmt = trim(preg_replace('/^--.*$/m', '', $stmt));
            if ($stmt !== '') $pdo->exec($stmt);
        }
    }
    // Nâng cấp CSDL cũ: thêm cột nếu chưa có (đã có thì bỏ qua lỗi)
    foreach (['ALTER TABLE forecast ADD COLUMN model_info TEXT NULL',
              'ALTER TABLE forecast ADD COLUMN created_by INT NULL',
              'ALTER TABLE import_batch ADD COLUMN created_by INT NULL'] as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) { }
    }
    // Tài khoản quản lý mặc định khi chưa có ai: bắt buộc đổi mật khẩu ở lần đăng nhập đầu
    if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $pdo->prepare('INSERT INTO users (username, full_name, password_hash, role, must_change_password) VALUES (?,?,?,?,1)')
            ->execute(['admin', 'Quản lý cửa hàng', password_hash('Admin12345', PASSWORD_DEFAULT), 'admin']);
        echo "Đã tạo tài khoản quản lý mặc định: admin / Admin12345 (phải đổi mật khẩu khi đăng nhập lần đầu)" . PHP_EOL;
    }
    echo "OK: CSDL đã sẵn sàng" . ($reset ? ' (đã xóa dữ liệu cũ)' : '') . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'LỖI: ' . $e->getMessage() . PHP_EOL);
    fwrite(STDERR, 'Kiểm tra: đã bật MySQL trong XAMPP Control Panel chưa?' . PHP_EOL);
    exit(1);
}
