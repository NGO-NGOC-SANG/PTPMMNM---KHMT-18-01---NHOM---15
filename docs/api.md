# API dịch vụ dự báo (Python ↔ PHP)

Python không đọc CSDL. PHP tính doanh thu thuần theo tuần rồi gửi sang; Python trả số dự báo.

## GET /health

```json
{"status": "ok", "models": ["lr-ridge-v3", "ma4-v1", "baseline"], "min_weeks": 4, "lr_min_weeks": 12}
```

## POST /forecast

Yêu cầu:

```json
{
  "request_key": "5f2c…e9",
  "target_week": "2011-09-12",
  "currency": "GBP",
  "model": "ma4-v1",
  "history": [
    {"week_start": "2011-08-08", "net_amount": 1000.0},
    {"week_start": "2011-08-15", "net_amount": 1000.0},
    {"week_start": "2011-08-22", "net_amount": 1000.0},
    {"week_start": "2011-08-29", "net_amount": 1000.0},
    {"week_start": "2011-09-05", "net_amount": 800.0}
  ]
}
```

`model`: `"lr-ridge-v3"` (mặc định), `"ma4-v1"` hoặc `"baseline"`.

Phản hồi thành công (200):

```json
{
  "request_key": "5f2c…e9",
  "target_week": "2011-09-12",
  "status": "done",
  "predicted_amount": 950.0,
  "baseline_amount": 800.0,
  "history_from": "2011-08-15",
  "history_to": "2011-09-05",
  "weeks_given": 5,
  "model_version": "ma4-v1",
  "note": null
}
```

`history_from` → `history_to` là các tuần mô hình thực sự dùng (ma4 dùng 4 tuần cuối).

Với `"model": "lr-ridge-v3"` (cần ≥ 12 tuần, nếu ít hơn sẽ tạm dùng ma4 và ghi lý do vào `note`), phản hồi có thêm hệ số mô hình đã học (ví dụ khi dự báo tuần 2011-11-14 trên dữ liệu UCI):

```json
"model_version": "lr-ridge-v3",
"model_info": {
  "formula": "du_bao = a1×T-1 + a2×T-2 + a3×T-3 + a4×T-4 + b×tuan + c",
  "a": [0.2826, 0.118, -0.0423, 0.1986],
  "b_trend_per_week": 1498.09,
  "c_intercept": 42285.67,
  "train_samples": 45,
  "week_index": 49
}
```

Model không thuộc danh sách → 400.

| Trường hợp | Python trả | PHP làm gì |
| --- | --- | --- |
| Ít hơn 4 tuần lịch sử | 200, `"status": "insufficient"`, `"min_weeks": 4` | Lưu trạng thái, báo "chưa đủ dữ liệu" |
| `history` có tuần ≥ `target_week` | 422, `"error": "future_week_in_history: …"` | Lưu `failed` |
| JSON sai | 400, `"error"` mô tả trường sai | Lưu `failed` |
| Python tắt / quá 10 giây | không phản hồi | Lưu `failed`, hiện nút Thử lại và "Dùng doanh thu tuần trước" |

Chống trùng khi thử lại: `request_key = sha256(target_week | model | history_to)`, cột UNIQUE trong bảng `forecast`; PHP dùng `INSERT … ON DUPLICATE KEY UPDATE`.
