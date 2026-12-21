<?php
/*
 * Gọi dịch vụ Python để dự báo doanh thu thuần của tuần $target.
 * - Chỉ gửi các tuần trước $target.
 * - Mỗi yêu cầu có request_key = sha256(target|model|tuần cuối của lịch sử):
 *   bấm thử lại nhiều lần chỉ cập nhật đúng một bản ghi.
 */

function forecast_request_key(string $target, string $model, ?string $historyTo): string
{
    return hash('sha256', $target . '|' . $model . '|' . ($historyTo ?? ''));
}

/** Ghi (hoặc cập nhật) một bản ghi dự báo theo request_key */
function save_forecast(array $f): int
{
    $f['created_by'] = $f['created_by'] ?? ($_SESSION['uid'] ?? null);   // ai bấm dự báo
    $cols = ['request_key', 'target_week', 'history_from', 'history_to', 'model_version',
             'predicted_amount', 'baseline_amount', 'status', 'error_message', 'model_info', 'created_by'];
    $vals = array_map(fn($c) => $f[$c] ?? null, $cols);
    $ph = implode(',', array_fill(0, count($cols), '?'));
    $upd = array_slice($cols, 1);
    if (is_sqlite()) {
        $set = implode(', ', array_map(fn($c) => "$c = excluded.$c", $upd));
        $sql = 'INSERT INTO forecast (' . implode(',', $cols) . ") VALUES ($ph) ON CONFLICT(request_key) DO UPDATE SET $set, created_at = CURRENT_TIMESTAMP";
    } else {
        $set = implode(', ', array_map(fn($c) => "$c = VALUES($c)", $upd));
        $sql = 'INSERT INTO forecast (' . implode(',', $cols) . ") VALUES ($ph) ON DUPLICATE KEY UPDATE $set, created_at = CURRENT_TIMESTAMP";
    }
    db()->prepare($sql)->execute($vals);
    $st = db()->prepare('SELECT id FROM forecast WHERE request_key = ?');
    $st->execute([$f['request_key']]);
    return (int)$st->fetchColumn();
}

/** Gửi JSON sang Python. Trả về [httpCode|0, mảng phản hồi|null, lỗi|null] */
function call_python(string $path, ?array $payload = null): array
{
    $ch = curl_init(rtrim(cfg('python_url'), '/') . $path);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => cfg('python_timeout'),
    ];
    if ($payload !== null) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = $body === false ? curl_error($ch) : null;
    curl_close($ch);
    if ($body === false) return [0, null, $err];
    $json = json_decode((string)$body, true);
    if (!is_array($json)) return [$code, null, 'Phản hồi không phải JSON'];
    return [$code, $json, null];
}

function python_health(): ?array
{
    [$code, $json] = call_python('/health');
    return $code === 200 ? $json : null;
}

/** Chạy dự báo cho tuần $target, lưu kết quả, trả về id bản ghi forecast */
function run_forecast(string $target, ?string $model = null): int
{
    $model = $model ?: cfg('model');
    if (!isset(cfg('models')[$model])) throw new RuntimeException('Mô hình không hợp lệ.');
    $history = history_before($target);
    $from = $history[0]['week_start'] ?? null;
    $to = $history ? end($history)['week_start'] : null;
    $base = [
        'request_key'  => forecast_request_key($target, $model, $to),
        'target_week'  => $target,
        'history_from' => $from,
        'history_to'   => $to,
        'model_version' => $model,
        'baseline_amount' => $history ? end($history)['net_amount'] : null,
    ];

    [$code, $json, $err] = call_python('/forecast', [
        'request_key' => $base['request_key'],
        'target_week' => $target,
        'currency'    => cfg('currency'),
        'model'       => $model,
        'history'     => $history,
    ]);

    if ($code === 0) {
        return save_forecast(array_merge($base, ['status' => 'failed',
            'error_message' => 'Dịch vụ dự báo không phản hồi (' . mb_substr((string)$err, 0, 150) . ')']));
    }
    if ($code !== 200 || !$json) {
        return save_forecast(array_merge($base, ['status' => 'failed',
            'error_message' => 'Python trả lỗi ' . $code . ': ' . mb_substr((string)($json['error'] ?? $err), 0, 150)]));
    }
    if (($json['status'] ?? '') === 'insufficient') {
        return save_forecast(array_merge($base, ['status' => 'insufficient',
            'error_message' => 'Cần ít nhất ' . ($json['min_weeks'] ?? 4) . ' tuần trước tuần này, hiện có ' . count($history) . '.']));
    }
    return save_forecast(array_merge($base, [
        'history_from'     => $json['history_from'] ?? $from,  // các tuần mô hình thực sự dùng
        'history_to'       => $json['history_to'] ?? $to,
        'predicted_amount' => $json['predicted_amount'],
        'baseline_amount'  => $json['baseline_amount'],
        'status'           => 'done',
        'model_info'       => empty($json['model_info']) ? null : json_encode($json['model_info'], JSON_UNESCAPED_UNICODE),
        'error_message'    => ($json['model_version'] ?? $model) !== $model
            ? 'Mô hình thực dùng: ' . $json['model_version'] . ' (' . ($json['note'] ?? '') . ')' : null,
        // model_version ghi model THỰC dùng để trang đối chiếu tính MAE đúng theo mô hình
        'model_version'    => $json['model_version'] ?? $model,
    ]));
}

/** Phương án thủ công khi Python lỗi: dùng doanh thu tuần trước làm dự báo */
function manual_forecast(string $target): int
{
    $history = history_before($target);
    if (!$history) throw new RuntimeException('Chưa có tuần nào trước tuần này.');
    $last = end($history);
    return save_forecast([
        'request_key'  => forecast_request_key($target, 'manual-baseline', $last['week_start']),
        'target_week'  => $target,
        'history_from' => $last['week_start'],
        'history_to'   => $last['week_start'],
        'model_version' => 'manual-baseline',
        'predicted_amount' => $last['net_amount'],
        'baseline_amount'  => $last['net_amount'],
        'status' => 'done',
        'error_message' => 'Nhập thủ công: lấy doanh thu tuần trước vì dịch vụ dự báo lỗi',
    ]);
}

function get_forecast(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM forecast WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Danh sách dự báo kèm số thực (nếu tuần đó đã có giao dịch) */
function forecasts_with_actual(): array
{
    return db()->query('SELECT f.*, v.net_amount AS actual_amount, u.full_name AS created_by_name
        FROM forecast f LEFT JOIN v_weekly_revenue v ON v.week_start = f.target_week
        LEFT JOIN users u ON u.id = f.created_by
        ORDER BY f.target_week DESC, f.created_at DESC')->fetchAll();
}
