<?php
// Cấu hình chung. Có thể ghi đè bằng tệp .env (chép từ .env.example) hoặc biến môi trường.
$envFile = __DIR__ . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if (getenv($k) === false) putenv("$k=$v");   // biến môi trường thật được ưu tiên
    }
}
$env = function (string $k, $default) {
    $v = getenv($k);
    return $v === false ? $default : $v;
};

return [
    // XAMPP dùng MariaDB, tài khoản mặc định root không mật khẩu
    'db_dsn'         => $env('DB_DSN', 'mysql:host=127.0.0.1;port=3306;dbname=revenue_forecast;charset=utf8mb4'),
    'db_user'        => $env('DB_USER', 'root'),
    'db_pass'        => $env('DB_PASS', ''),
    // Dịch vụ Python (Flask)
    'python_url'     => $env('PYTHON_URL', 'http://127.0.0.1:5000'),
    'python_timeout' => (int)$env('PYTHON_TIMEOUT', 10),
    // Mô hình mặc định và danh sách cho người dùng chọn
    'model'          => $env('FORECAST_MODEL', 'lr-ridge-v3'),
    'models'         => [
        'lr-ridge-v3' => 'Hồi quy tuyến tính Ridge (học từ dữ liệu)',
        'ma4-v1'      => 'Trung bình 4 tuần gần nhất',
        'baseline'    => 'Lấy doanh thu tuần trước',
    ],
    'currency'       => 'GBP',
    // Bộ UCI Online Retail chạy từ thứ Tư 01/12/2010 đến thứ Sáu 09/12/2011:
    // tuần đầu và tuần cuối không đủ ngày nên bị loại khỏi lịch sử dự báo và đánh giá
    'partial_weeks'  => ['2010-11-29', '2011-12-05'],
    // Tập thử theo đề: các tuần sau tập huấn luyện (tháng 10–11/2011)
    'test_from'      => '2011-10-03',
    'test_to'        => '2011-11-28',
    // Các tệp dữ liệu có sẵn trên máy chủ (nhập bằng nút trên trang Nhập dữ liệu)
    'uci_csv'        => __DIR__ . '/data/uci/online_retail.csv',
    'demo_week'      => '2011-12-12',
    'demo_week_csv'  => __DIR__ . '/data/sample/tuan_mau_800.csv',
    'upload_dir'     => __DIR__ . '/data/uploads',
];
