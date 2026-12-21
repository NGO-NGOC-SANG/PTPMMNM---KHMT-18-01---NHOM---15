<?php
/*
 * Nhập CSV từ dòng lệnh (nhanh hơn tải qua web với tệp lớn).
 *   php scripts/import_csv.php                      -> nhập data/uci/online_retail.csv
 *   php scripts/import_csv.php duong/dan/tep.csv
 */
require __DIR__ . '/../src/bootstrap.php';
ini_set('memory_limit', '1024M');
$path = $argv[1] ?? cfg('uci_csv');
if (!is_file($path)) {
    fwrite(STDERR, "Không thấy tệp $path. Chạy trước: python scripts/convert_uci.py <online+retail.zip>\n");
    exit(1);
}
$t = microtime(true);
try {
    $s = import_file($path, basename($path));
    printf("Đã nhập lần #%d: %d dòng mới, %d dòng lỗi, %d dòng trùng bỏ qua (%.1f giây)\n",
        $s['batch_id'], $s['valid'], $s['errors'], $s['duplicates'], microtime(true) - $t);
} catch (Throwable $e) {
    fwrite(STDERR, 'LỖI: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
