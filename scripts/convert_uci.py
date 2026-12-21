"""Chuyển bộ UCI Online Retail (Excel) sang CSV UTF-8 để web nhập được.

Nguồn: https://archive.ics.uci.edu/dataset/352/online+retail
       Chen, D. (2015). Online Retail [Dataset]. UCI Machine Learning Repository.
       https://doi.org/10.24432/C5BW33  — giấy phép CC BY 4.0

Cách dùng (cần pandas + openpyxl, Anaconda có sẵn):
    python scripts/convert_uci.py  "<đường dẫn>/online+retail.zip"
    python scripts/convert_uci.py  "<đường dẫn>/Online Retail.xlsx"
Kết quả: data/uci/online_retail.csv  (giữ nguyên các cột gốc, ngày dạng YYYY-MM-DD HH:MM:SS)
"""
import hashlib
import io
import sys
import zipfile
from pathlib import Path

import pandas as pd

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "data" / "uci" / "online_retail.csv"


def load(src: Path) -> pd.DataFrame:
    if src.suffix.lower() == ".zip":
        with zipfile.ZipFile(src) as z:
            name = next(n for n in z.namelist() if n.lower().endswith(".xlsx"))
            return pd.read_excel(io.BytesIO(z.read(name)), dtype={"InvoiceNo": str, "StockCode": str})
    return pd.read_excel(src, dtype={"InvoiceNo": str, "StockCode": str})


def main():
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    src = Path(sys.argv[1])
    print("Nguồn:", src, "| SHA-256:", hashlib.sha256(src.read_bytes()).hexdigest())
    df = load(src)
    df["InvoiceDate"] = pd.to_datetime(df["InvoiceDate"]).dt.strftime("%Y-%m-%d %H:%M:%S")
    OUT.parent.mkdir(parents=True, exist_ok=True)
    df.to_csv(OUT, index=False, encoding="utf-8")
    print(f"Đã ghi {len(df):,} dòng -> {OUT}")
    print("Khoảng thời gian:", df["InvoiceDate"].min(), "->", df["InvoiceDate"].max())


if __name__ == "__main__":
    main()
