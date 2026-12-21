"""Chạy: python -m pytest  (hoặc python test_model.py)"""
import model as m
from app import app


def test_baseline_and_ma4():
    v = [100, 120, 110, 130]
    assert m.baseline_last_week(v) == 130
    assert m.moving_average(v) == 115


def test_api_demo_week_800():
    client = app.test_client()
    hist = [{"week_start": w, "net_amount": a} for w, a in [
        ("2011-08-08", 900), ("2011-08-15", 1000), ("2011-08-22", 950),
        ("2011-08-29", 1050), ("2011-09-05", 800)]]
    r = client.post("/forecast", json={"target_week": "2011-09-12", "model": "ma4-v1", "history": hist})
    j = r.get_json()
    assert r.status_code == 200 and j["status"] == "done"
    assert j["baseline_amount"] == 800
    assert j["predicted_amount"] == (1000 + 950 + 1050 + 800) / 4


def test_regression_learns_trend():
    # chuỗi tăng đều 100/tuần: hồi quy phải dự báo gần đúng tuần tiếp theo (2.200);
    # Ridge co hệ số lại một chút nên cho phép lệch dưới 100
    v = [1000 + 100 * i for i in range(12)]
    pred, used, n_used, note, info = m.predict(v, "lr-ridge-v3")
    assert used == "lr-ridge-v3" and abs(pred - 2200) < 100
    assert info["train_samples"] == 8 and len(info["a"]) == 4


def test_regression_needs_enough_weeks():
    pred, used, n_used, note, info = m.predict([1000.0] * 6, "lr-ridge-v3")
    assert used == "ma4-v1" and "12" in note and info is None


def test_regression_formula_matches_prediction():
    # công thức hiển thị trên web phải cho đúng số dự báo
    v = [100, 130, 90, 160, 120, 170, 150, 200, 180, 220, 210, 260, 240, 0, 230, 280]
    pred, used, n_used, note, info = m.predict(v, "lr-ridge-v3")
    lags = [v[-1], v[-2], v[-3], v[-4]]
    manual = sum(a * x for a, x in zip(info["a"], lags)) + info["b_trend_per_week"] * len(v) + info["c_intercept"]
    assert abs(manual - pred) < 1


def test_unknown_model_rejected():
    r = app.test_client().post("/forecast", json={"target_week": "2011-09-12", "model": "xyz", "history": []})
    assert r.status_code == 400


def test_rejects_future_week():
    client = app.test_client()
    r = client.post("/forecast", json={"target_week": "2011-09-12",
                                       "history": [{"week_start": "2011-09-12", "net_amount": 1}]})
    assert r.status_code == 422


def test_insufficient():
    client = app.test_client()
    r = client.post("/forecast", json={"target_week": "2011-09-12",
                                       "history": [{"week_start": "2011-09-05", "net_amount": 1}]})
    assert r.get_json()["status"] == "insufficient"


if __name__ == "__main__":
    for name, fn in list(globals().items()):
        if name.startswith("test_"):
            fn()
            print("PASS", name)
