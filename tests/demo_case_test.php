<?php
/*
 * Test tự động ca demo của đề (chạy qua PHP -> Python):
 *   tuần mẫu bán 10 món giá 100, trả 2 món cùng giá -> doanh thu thuần 800,
 *   dự báo tuần tiếp theo phải có baseline = 800, nhập lại không tạo trùng,
 *   bấm dự báo lại không tạo bản ghi mới.
 *
 * Chạy:  php tests/demo_case_test.php      (cần dịch vụ Python đang chạy ở cổng 5000)
 * Test dùng CSDL SQLite tạm, không đụng dữ liệu MySQL thật.
 */
declare(strict_types=1);

if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "Cần bật extension pdo_sqlite trong php.ini (bỏ dấu ; trước extension=pdo_sqlite)\n");
    exit(2);
}
$dbFile = sys_get_temp_dir() . '/rf_test_' . getmypid() . '.sqlite';
putenv("DB_DSN=sqlite:$dbFile");
require __DIR__ . '/../src/bootstrap.php';
db()->exec(file_get_contents(__DIR__ . '/../db/schema.sqlite.sql'));

$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void {
    global $fail;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($detail ? "  ($detail)" : '') . PHP_EOL;
    if (!$ok) $fail++;
}

// 4 tuần trước + tuần mẫu 2011-09-05
$csv = "InvoiceNo,StockCode,Description,Quantity,InvoiceDate,UnitPrice,CustomerID,Country\n";
foreach (['8/8/2011', '8/15/2011', '8/22/2011', '8/29/2011'] as $i => $d) {
    $csv .= "55000$i,90002,OTHER ITEM,10,$d 10:00,100.00,,UK\n";            // mỗi tuần 1000
}
$csv .= "560001,90001,DEMO ITEM,10,9/6/2011 10:00,100.00,,UK\n";          // bán 10 x 100
$csv .= "C560002,90001,DEMO ITEM,-2,9/8/2011 15:30,100.00,,UK\n";         // trả 2 x 100
$csv .= "560003,90001,LOI,1,9/7/2011 9:00,0,,UK\n";                        // dòng lỗi
$csvFile = sys_get_temp_dir() . '/rf_test_' . getmypid() . '.csv';
file_put_contents($csvFile, $csv);

$p = preview_file($csvFile);
check('Xem trước: 6 dòng hợp lệ, 1 dòng lỗi', $p['valid'] === 6 && $p['error_count'] === 1, "valid={$p['valid']} err={$p['error_count']}");

$s = import_file($csvFile, 'test.csv');
check('Nhập: 6 dòng mới', $s['valid'] === 6, "valid={$s['valid']}");

$w = weekly_revenue('2011-09-05', '2011-09-05')[0] ?? null;
check('Tuần mẫu: bán 1000', $w && (float)$w['sales_amount'] === 1000.0, (string)($w['sales_amount'] ?? ''));
check('Tuần mẫu: trả 200', $w && (float)$w['return_amount'] === 200.0, (string)($w['return_amount'] ?? ''));
check('Tuần mẫu: doanh thu thuần = 800', $w && (float)$w['net_amount'] === 800.0, (string)($w['net_amount'] ?? ''));

try { import_file($csvFile, 'test.csv'); $again = false; } catch (RuntimeException $e) { $again = true; }
$cnt = (int)db()->query('SELECT COUNT(*) FROM transaction_line')->fetchColumn();
check('Nhập lại cùng tệp bị từ chối, không tăng số dòng', $again && $cnt === 6, "count=$cnt");

$hist = history_before('2011-09-12');
check('Lịch sử gửi Python chỉ gồm tuần trước 2011-09-12', end($hist)['week_start'] === '2011-09-05' && count($hist) === 5);

if (!python_health()) {
    check('Dịch vụ Python đang chạy ở ' . cfg('python_url'), false, 'hãy chạy: python python/app.py');
} else {
    $id1 = run_forecast('2011-09-12', 'ma4-v1');
    $f = get_forecast($id1);
    check('Dự báo tuần 2011-09-12 thành công qua Python', $f['status'] === 'done', (string)$f['error_message']);
    check('Baseline (doanh thu tuần trước) = 800', (float)$f['baseline_amount'] === 800.0, (string)$f['baseline_amount']);
    check('ma4 = (1000+1000+1000+800)/4 = 950', (float)$f['predicted_amount'] === 950.0, (string)$f['predicted_amount']);
    $id2 = run_forecast('2011-09-12', 'ma4-v1');
    $n = (int)db()->query("SELECT COUNT(*) FROM forecast WHERE target_week = '2011-09-12'")->fetchColumn();
    check('Bấm dự báo lại không tạo bản ghi trùng', $id1 === $id2 && $n === 1, "rows=$n");
    $lr = get_forecast(run_forecast('2011-09-12', 'lr-ridge-v3'));
    check('Hồi quy khi chưa đủ 12 tuần: tạm dùng ma4 và ghi chú rõ', $lr['status'] === 'done' && $lr['model_version'] === 'ma4-v1' && str_contains((string)$lr['error_message'], 'hồi quy'), (string)$lr['error_message']);
}

// Python lỗi hoặc không chạy: phải lưu trạng thái failed, thử lại không tạo trùng, có phương án thủ công
cfg_set('python_url', 'http://127.0.0.1:1');
$a = run_forecast('2011-09-12', 'lr-ridge-v3');
$b = run_forecast('2011-09-12', 'lr-ridge-v3');
$fa = get_forecast($a);
check('Python lỗi: lưu trạng thái failed, thử lại vẫn 1 bản ghi', $fa['status'] === 'failed' && $a === $b, (string)$fa['error_message']);
$m = get_forecast(manual_forecast('2011-09-12'));
check('Phương án thủ công: dự báo = tuần trước = 800', $m['status'] === 'done' && (float)$m['predicted_amount'] === 800.0);

unlink($csvFile);
@unlink($dbFile);
echo $fail ? "\n$fail kiểm tra THẤT BẠI\n" : "\nTẤT CẢ ĐẠT\n";
exit($fail ? 1 : 0);
