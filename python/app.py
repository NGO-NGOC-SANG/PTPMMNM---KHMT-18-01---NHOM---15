"""Dịch vụ dự báo doanh thu tuần. Chạy: python app.py  (cổng 5000)

GET  /health    -> {"status": "ok", ...}
POST /forecast  -> xem docs/api.md
"""
from datetime import date

from flask import Flask, jsonify, request

import model as m

app = Flask(__name__)
try:
    app.json.ensure_ascii = False          # Flask >= 2.3
except AttributeError:
    app.config["JSON_AS_ASCII"] = False    # Flask cũ hơn


def bad(code, msg):
    return jsonify({"status": "error", "error": msg}), code


def parse_date(s):
    try:
        return date.fromisoformat(str(s))
    except ValueError:
        return None


@app.get("/health")
def health():
    return jsonify({"status": "ok", "models": m.MODELS, "min_weeks": m.MIN_WEEKS, "lr_min_weeks": m.LR_MIN_WEEKS})


@app.post("/forecast")
def forecast():
    body = request.get_json(silent=True)
    if not isinstance(body, dict):
        return bad(400, "Body phải là JSON object")

    target = parse_date(body.get("target_week"))
    if target is None:
        return bad(400, "target_week phải có dạng YYYY-MM-DD")

    model_name = body.get("model", "lr-ridge-v3")
    if model_name not in m.MODELS:
        return bad(400, f"model phải là một trong {m.MODELS}")

    history = body.get("history")
    if not isinstance(history, list):
        return bad(400, "history phải là mảng")

    weeks, values = [], []
    for i, h in enumerate(history):
        if not isinstance(h, dict):
            return bad(400, f"history[{i}] phải là object")
        w = parse_date(h.get("week_start"))
        v = h.get("net_amount")
        if w is None or not isinstance(v, (int, float)):
            return bad(400, f"history[{i}] thiếu week_start hoặc net_amount")
        if w >= target:
            # Luật vàng: không được dùng tuần cần dự báo hoặc tuần tương lai
            return bad(422, f"future_week_in_history: {w} >= {target}")
        weeks.append(w)
        values.append(float(v))

    order = sorted(range(len(weeks)), key=lambda i: weeks[i])
    weeks = [weeks[i] for i in order]
    values = [values[i] for i in order]

    resp = {
        "request_key": body.get("request_key"),
        "target_week": target.isoformat(),
        "history_from": weeks[0].isoformat() if weeks else None,
        "history_to": weeks[-1].isoformat() if weeks else None,
    }

    if len(values) < m.MIN_WEEKS:
        resp.update(status="insufficient", min_weeks=m.MIN_WEEKS, weeks_given=len(values))
        return jsonify(resp)

    predicted, used, n_used, note, info = m.predict(values, model_name)
    resp.update(
        history_from=weeks[-n_used].isoformat(),   # khoảng dữ liệu mô hình thực sự dùng
        history_to=weeks[-1].isoformat(),
        status="done",
        weeks_given=len(values),
        predicted_amount=round(predicted, 2),
        baseline_amount=round(m.baseline_last_week(values), 2),
        model_version=used,
        note=note,
        model_info=info,
    )
    return jsonify(resp)


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=5000, debug=False)
