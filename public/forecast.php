<?php
require __DIR__ . '/../src/bootstrap.php';

require_login();
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');

// Đánh giá hàng loạt: dự báo từng tuần trong tập thử bằng mọi mô hình (walk-forward:
// mỗi tuần chỉ dùng các tuần trước nó), rồi sang trang đối chiếu
if (($_POST['action'] ?? '') === 'batch') {
    $from = (string)($_POST['from'] ?? '');
    $to = (string)($_POST['to'] ?? '');
    try {
        if (!valid_date($from) || !valid_date($to) || $from > $to) throw new RuntimeException('Khoảng tuần thử không hợp lệ.');
        $from = week_start(new DateTime($from));
        $n = 0; $failed = 0;
        for ($w = $from; $w <= $to; $w = add_weeks($w, 1)) {
            foreach (array_keys(cfg('models')) as $m) {
                $f = get_forecast(run_forecast($w, $m));
                $n++;
                if ($f['status'] === 'failed') $failed++;
            }
        }
        flash($failed ? "Đã chạy $n dự báo, $failed lỗi (kiểm tra dịch vụ Python)." : "Đã chạy $n dự báo trên các tuần $from → $to.", $failed ? 'err' : 'ok');
    } catch (Throwable $e) {
        flash($e->getMessage(), 'err');
    }
    redirect('compare.php?' . http_build_query(['from' => $from, 'to' => $to]));
}

$target = (string)($_POST['target_week'] ?? '');
parse_str((string)($_POST['back'] ?? ''), $back);
$q = http_build_query(['from' => $back['from'] ?? '', 'to' => $back['to'] ?? '']);

try {
    if (!valid_date($target) || (new DateTime($target))->format('N') !== '1') {
        throw new RuntimeException('Tuần cần dự báo phải là một ngày thứ Hai.');
    }
    $model = (string)($_POST['model'] ?? cfg('model'));
    $id = ($_POST['action'] ?? 'run') === 'manual' ? manual_forecast($target) : run_forecast($target, $model);
    redirect("index.php?$q&fid=$id&model=" . urlencode($model) . "#forecast");
} catch (Throwable $e) {
    flash($e->getMessage(), 'err');
    redirect("index.php?$q#forecast");
}
