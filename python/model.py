"""Các cách dự báo doanh thu thuần tuần tiếp theo.

Mọi hàm chỉ nhận chuỗi doanh thu các tuần TRƯỚC tuần cần dự báo,
xếp theo thời gian tăng dần (tuần đóng cửa không có giao dịch = 0).

Ba mô hình:
  lr-ridge-v3  Hồi quy tuyến tính Ridge (scikit-learn) – MÔ HÌNH CHÍNH, học từ dữ liệu:
                 dự báo = a1×T-1 + a2×T-2 + a3×T-3 + a4×T-4 + b×(thứ tự tuần) + c
               T-1..T-4: doanh thu 4 tuần trước; b: xu hướng tăng/giảm mỗi tuần.
               Ridge phạt hệ số quá lớn nên ổn định hơn hồi quy thường khi chỉ có ~40 tuần.
               Được chọn vì có sai số nhỏ nhất trên giai đoạn kiểm định 07–09/2011
               (xem README mục "Mô hình và kết quả").
  ma4-v1       Trung bình 4 tuần gần nhất (mốc so sánh, không học).
  baseline     Doanh thu tuần trước (mốc so sánh bắt buộc của đề).
"""

MIN_WEEKS = 4          # tối thiểu để dự báo bất kỳ
LAGS = 4               # số tuần trước dùng làm đặc trưng
LR_MIN_WEEKS = 12      # tối thiểu để hồi quy có đủ mẫu huấn luyện (≥ 8 mẫu)
RIDGE_ALPHA = 5.0      # độ mạnh điều chuẩn (trên đặc trưng đã chuẩn hóa)

MODELS = ["lr-ridge-v3", "ma4-v1", "baseline"]


def baseline_last_week(values):
    """Baseline bắt buộc của đề: tuần sau = tuần trước."""
    return float(values[-1])


def moving_average(values, k=4):
    """ma4-v1: trung bình k tuần gần nhất."""
    window = values[-k:]
    return float(sum(window)) / len(window)


def _features(values, i):
    """Đặc trưng để dự báo tuần thứ i (đếm từ 0): doanh thu 4 tuần trước và thứ tự tuần."""
    return [values[i - j] for j in range(1, LAGS + 1)] + [float(i)]


def ridge_regression(values):
    """Huấn luyện trên mọi tuần i có đủ 4 tuần trước trong lịch sử, rồi dự báo tuần kế tiếp.
    Trả về (dự báo, thông tin mô hình để hiển thị)."""
    import numpy as np
    from sklearn.linear_model import Ridge

    X = np.array([_features(values, i) for i in range(LAGS, len(values))], dtype=float)
    y = np.array(values[LAGS:], dtype=float)
    mu, sd = X.mean(axis=0), X.std(axis=0)
    sd[sd == 0] = 1.0
    model = Ridge(alpha=RIDGE_ALPHA).fit((X - mu) / sd, y)

    x_next = np.array(_features(values, len(values)), dtype=float)
    pred = float(model.predict(((x_next - mu) / sd).reshape(1, -1))[0])

    # đổi hệ số về thang gốc để giải thích: dự báo = Σ a_j × T-j + b × tuần + c
    coef = model.coef_ / sd
    intercept = float(model.intercept_ - (coef * mu).sum())
    info = {
        "formula": "du_bao = a1×T-1 + a2×T-2 + a3×T-3 + a4×T-4 + b×tuan + c",
        "a": [round(float(c), 4) for c in coef[:LAGS]],
        "b_trend_per_week": round(float(coef[LAGS]), 2),
        "c_intercept": round(intercept, 2),
        "train_samples": int(len(y)),
        "week_index": len(values),
    }
    return pred, info


def predict(values, model="lr-ridge-v3"):
    """Trả về (số dự báo, model thực dùng, số tuần cuối làm căn cứ, ghi chú, thông tin mô hình)."""
    if model == "lr-ridge-v3":
        if len(values) >= LR_MIN_WEEKS:
            try:
                pred, info = ridge_regression(values)
                return pred, "lr-ridge-v3", len(values), None, info
            except ImportError:
                note = "chưa cài scikit-learn, dùng ma4"
        else:
            note = f"hồi quy cần ít nhất {LR_MIN_WEEKS} tuần, hiện có {len(values)}; tạm dùng ma4"
        return moving_average(values), "ma4-v1", 4, note, None
    if model == "baseline":
        return baseline_last_week(values), "baseline", 1, None, None
    return moving_average(values), "ma4-v1", 4, None, None
