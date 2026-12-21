# Dự báo doanh thu hằng tuần (Đề 12 – FIT4111)

Nhân viên nhập giao dịch bán và trả hàng, xem doanh thu thuần theo tuần, yêu cầu dự báo tuần tiếp theo, rồi so dự báo với số thực bằng tiền.

- **Web**: PHP 8 (không framework), chạy bằng PHP của XAMPP
- **CSDL**: MySQL / MariaDB (XAMPP), truy vấn bằng PDO + prepared statement
- **Dịch vụ dự báo**: Python 3 + Flask, gọi qua HTTP/JSON (`docs/api.md`)
- **Dữ liệu**: UCI Online Retail (541.909 dòng, 01/12/2010 → 09/12/2011)
- **Mô hình chính**: `lr-ridge-v3`, hồi quy tuyến tính Ridge (scikit-learn) **học từ dữ liệu**; so với `ma4-v1` (trung bình 4 tuần) và `baseline` (lấy doanh thu tuần trước). Xem mục 6.

## 1. Cài đặt (Windows)

Lấy mã ở bản phát hành đã kiểm tra:

```bash
git clone https://github.com/NGO-NGOC-SANG/PTPMMNM---KHMT-18-01---NHOM---15.git revenue-forecast
cd revenue-forecast
git checkout v1.0.0
```

Nếu máy dùng MySQL có mật khẩu hoặc cổng khác, chép `.env.example` thành `.env` rồi sửa. Với XAMPP mặc định thì bỏ qua bước này.

| Cần cài | Phiên bản đã thử | Ghi chú |
| --- | --- | --- |
| XAMPP | 8.3.37 (PHP 8.3.37, MariaDB) | Cài vào `C:\xampp`. Trong XAMPP Control Panel bấm **Start** ở dòng **MySQL** |
| Python | 3.14 (Anaconda) | Cần `flask`, `scikit-learn`, `pandas`, `openpyxl` (Anaconda có sẵn). Python thường: `python -m pip install -r python/requirements.txt` |
| Git, VS Code | | Để làm nhóm và nộp bài |

Bấm đúp **`check_env.bat`** để kiểm tra máy đã đủ công cụ chưa. Máy đã thử: Windows 11, MSI laptop.

## 2. Lấy dữ liệu (một lần)

Bộ dữ liệu chỉ tải tại nguồn, không đưa vào Git:

1. Mở https://archive.ics.uci.edu/dataset/352/online+retail → **Download** → lưu `online+retail.zip` (23,7 MB).
2. Chuyển sang CSV:
   ```bash
   python scripts/convert_uci.py "C:\Users\<tên>\Downloads\online+retail.zip"
   ```
   Kết quả: `data/uci/online_retail.csv` (541.909 dòng, 48 MB).
   SHA-256 tệp zip đã dùng: `f5385cbb54bbebf7196389109c6b0621faab0c304e3702548165e71c84aede8b`.

Nguồn: Chen, D. (2015). *Online Retail* [Dataset]. UCI Machine Learning Repository. https://doi.org/10.24432/C5BW33 — giấy phép **CC BY 4.0**.

## 3. Chạy

1. Bật **MySQL** trong XAMPP Control Panel.
2. Bấm đúp **`reset_db.bat`** (tạo CSDL rỗng `revenue_forecast`, xóa dữ liệu cũ nếu có).
3. Bấm đúp **`start_demo.bat`**: kiểm tra môi trường, bật dịch vụ Python (cổng 5000) và web (http://localhost:8000), chạy test, mở trình duyệt. Giữ mở hai cửa sổ đen.
4. Đăng nhập bằng tài khoản quản lý mặc định **`admin` / `Admin12345`**. Lần đầu web bắt đổi mật khẩu. Sau đó vào **Quản lý nhân viên** để tạo tài khoản cho từng nhân viên.

### Tài khoản

| Vai trò | Được làm gì |
| --- | --- |
| Nhân viên | Nhập dữ liệu, xem giao dịch, báo cáo, dự báo, đối chiếu, xuất CSV, đổi mật khẩu của mình |
| Quản lý | Mọi việc của nhân viên, thêm tài khoản, đặt lại mật khẩu (web tạo mật khẩu tạm, hiện một lần), khóa và mở khóa tài khoản |

- Mật khẩu lưu bằng `password_hash` (bcrypt), không lưu dạng chữ thường. Cần ít nhất 8 ký tự, có cả chữ và số.
- Sai mật khẩu 5 lần liên tiếp: tài khoản tạm khóa 5 phút. Thông báo lỗi như nhau dù sai tên hay sai mật khẩu.
- Tài khoản mới hoặc vừa đặt lại mật khẩu phải tự đổi mật khẩu ở lần đăng nhập đầu.
- Mọi biểu mẫu gửi đi có mã chống giả mạo (CSRF); đăng xuất chỉ bằng nút, không bằng đường link. Cookie phiên đặt `HttpOnly`, `SameSite=Lax`.
- Web ghi lại ai đã nhập dữ liệu và ai đã chạy dự báo (`created_by`).

Lệnh tương đương (Windows hoặc Linux):

```bash
php setup_db.php --reset              # CSDL rỗng
php scripts/import_csv.php            # nhập data/uci/online_retail.csv (~10–60 giây)
python python/app.py                  # dịch vụ dự báo
php -d memory_limit=1024M -S localhost:8000 -t public
php tests/demo_case_test.php          # test ca 800 qua PHP – Python
php tests/auth_test.php               # test tài khoản, mật khẩu, khóa khi sai nhiều lần
python python/test_model.py           # test mô hình
```

Cấu hình (mật khẩu MySQL, cổng Python, mô hình mặc định, tuần thử) trong `config.php`.

## 4. Kịch bản demo

1. **Nhập dữ liệu** → **Nhập bộ UCI Online Retail** → xem trước: 534.122 dòng hợp lệ, 2.522 dòng lỗi (đơn giá ≤ 0, StockCode B), 5.265 dòng trùng → **Xác nhận**.
2. Bấm lại **Nhập bộ UCI Online Retail** → web từ chối vì tệp đã nhập (chống nhập trùng).
3. **Thêm tuần mẫu của đề** → xác nhận. Tuần **2011-12-12**: bán 10 × 100 = 1.000, trả 2 × 100 = 200, **thuần 800**. Bấm "Xem 2 dòng" → "Quay lại" vẫn giữ kỳ đang xem.
4. **Báo cáo và dự báo** → chọn tuần **2011-10-10**, mô hình **Ridge** → **Dự báo**: 219.953 GBP, thực tế 207.346 (lệch +12.608; lấy tuần trước lệch +94.220). Web hiện công thức hệ số mô hình đã học.
5. Chọn tuần **2011-12-19** (ngay sau tuần mẫu) → baseline = **800** (doanh thu tuần trước). Đây là ca "che tuần tiếp theo" của đề.
6. Tắt cửa sổ Python → **Dự báo** → web báo lỗi, có **Thử lại** và **Dùng doanh thu tuần trước**. Bật lại Python, bấm Thử lại → không tạo bản ghi trùng.
7. **Đối chiếu sai số** → **Đánh giá cả 3 mô hình trên tập thử** (2011-10-03 → 2011-11-28) → bảng MAE.
8. **Xuất CSV doanh thu tuần** → mở bằng Excel, số khớp màn hình.

## 5. Quy tắc xử lý dữ liệu

| Tình huống | Nhận biết | Xử lý |
| --- | --- | --- |
| Dòng bán | `Quantity > 0`, `InvoiceNo` không bắt đầu bằng `C` | Cộng `Quantity × UnitPrice` vào tiền bán |
| Đơn hủy / trả hàng | `InvoiceNo` bắt đầu bằng `C` hoặc `Quantity < 0` | Cộng `|Quantity| × UnitPrice` vào tiền trả, tính vào tuần của ngày trả |
| Đơn giá ≤ 0, ngày sai, số sai | Không parse được | Dòng lỗi, ghi lý do và số dòng |
| Điều chỉnh kế toán | `StockCode = B` | Loại |
| Dòng trùng | Trùng hóa đơn, mã hàng, thời điểm, số lượng, đơn giá | Bỏ qua (khóa `row_hash` UNIQUE) |
| Nhập lại cùng tệp | Trùng SHA-256 của tệp | Từ chối |

- Doanh thu thuần = tiền bán − tiền trả, đơn vị **GBP**; đơn giá làm tròn 2 chữ số.
- Tuần = tuần ISO, bắt đầu thứ Hai.
- **Tuần không đủ ngày bị loại** khỏi lịch sử dự báo và đánh giá: 2010-11-29 (dữ liệu bắt đầu thứ Tư 01/12) và 2011-12-05 (dữ liệu dừng thứ Sáu 09/12). Tuần cửa hàng đóng cửa dịp Giáng sinh (2010-12-27) có doanh thu 0.
- Khi dự báo tuần T, PHP chỉ gửi các tuần trước T. Python từ chối (HTTP 422) nếu có tuần ≥ T.
- Không lưu `CustomerID`.
- Tuần mẫu của đề nằm riêng ở `data/sample/tuan_mau_800.csv` (tuần 2011-12-12, sau toàn bộ dữ liệu UCI) để không làm sai số liệu thật.

## 6. Mô hình và kết quả

| Mô hình | Cách tính | Học từ dữ liệu? |
| --- | --- | --- |
| `lr-ridge-v3` (chính) | `dự báo = a1×T−1 + a2×T−2 + a3×T−3 + a4×T−4 + b×(thứ tự tuần) + c`; hệ số học bằng `Ridge` trên mọi tuần **trước** tuần cần dự báo | Có |
| `ma4-v1` | Trung bình 4 tuần gần nhất | Không |
| `baseline` | Doanh thu tuần trước (mốc bắt buộc của đề) | Không |

**Cách chọn mô hình.** Chia theo thời gian, đánh giá walk-forward (mỗi tuần chỉ dùng các tuần trước nó):

- Kiểm định: 13 tuần 2011-07-04 → 2011-09-26, dùng để **chọn** mô hình. Đã thử hồi quy thường, Huber, Ridge với 1, 2, 4, 6 tuần trễ, có và không có xu hướng; Ridge 4 tuần trễ + xu hướng có sai số kiểm định thấp và ổn định.
- Tập thử: 9 tuần 2011-10-03 → 2011-11-28 (tháng 10–11 theo đề), chỉ dùng để **báo cáo**.

| Mô hình | MAE kiểm định 07–09/2011 (GBP) | MAE tập thử 10–11/2011 (GBP) |
| --- | --- | --- |
| `lr-ridge-v3` | **28.029** | 55.050 |
| `ma4-v1` | 32.817 | **41.623** |
| `baseline` | 40.469 | 55.123 |

**Nhận xét trung thực:** mô hình học máy tốt nhất trên giai đoạn kiểm định, nhưng trên tập thử mùa lễ chỉ ngang cách lấy tuần trước và **kém trung bình 4 tuần**. Doanh thu tháng 10–11/2011 tăng vọt (lên tới 379 nghìn/tuần) cao hơn mọi tuần trong dữ liệu huấn luyện, nên mô hình học từ các tháng bình thường dự báo thấp. Với chỉ khoảng 45 tuần lịch sử, mô hình chưa thấy mùa lễ năm trước để học quy luật này.

**Trường hợp dự báo sai:** tuần **2011-10-03**, thực tế 301.565 GBP, Ridge dự báo 146.048 (lệch −155.517). Tuần trước đó (2011-09-26) giảm mạnh từ đỉnh 325.679 xuống 206.569, mô hình tưởng xu hướng giảm tiếp, trong khi thực tế lại tăng. Hướng cải thiện: thêm đặc trưng mùa vụ (tuần trong năm) khi có từ 2 năm dữ liệu trở lên.

## 7. Cấu trúc

```text
config.php            cấu hình CSDL, URL Python, mô hình, tuần thử, tuần loại
setup_db.php          tạo CSDL rỗng
db/                   schema MySQL (và SQLite cho test)
src/                  importer, báo cáo, gọi Python, layout
public/               các trang web (index, import, transactions, compare, export)
python/               app.py (Flask), model.py, test_model.py
tests/                test ca demo 800 qua PHP – Python, test tài khoản
scripts/              convert_uci.py (Excel → CSV), import_csv.php (nhập từ dòng lệnh), setup.sh (Linux)
data/uci/             online_retail.csv (tải theo mục 2, không đưa vào Git)
data/sample/          tuan_mau_800.csv (tuần mẫu của đề)
docs/api.md           cấu trúc yêu cầu / phản hồi
```

## 8. Giấy phép

Mã nguồn: MIT (xem `LICENSE`). Thư viện, phông chữ và dữ liệu của bên thứ ba có giấy phép riêng, liệt kê trong `docs/THIRD_PARTY_LICENSES.md`. Dữ liệu UCI Online Retail: CC BY 4.0 (Chen, 2015).

## 9. Cấu hình

Mặc định chạy được ngay với XAMPP (MySQL root, không mật khẩu). Nếu máy khác, chép `.env.example` thành `.env` rồi sửa. Biến môi trường thật được ưu tiên hơn `.env`.

## 10. Đóng góp và phân công

Quy trình issue → nhánh → pull request → review: xem `CONTRIBUTING.md`.

| Thành viên | Phần phụ trách | Thư mục, tệp chính |
| --- | --- | --- |
| Thành viên 1 | Nền tảng, CSDL, tài khoản đăng nhập | `config.php`, `src/bootstrap.php`, `src/auth.php`, `src/layout.php`, `db/`, `public/login.php`, `public/users.php` |
| Thành viên 2 | Nhập dữ liệu bán và trả hàng, tra giao dịch | `src/importer.php`, `public/import.php`, `public/transactions.php`, `scripts/` |
| Thành viên 3 | Mô hình Python và lập dự báo | `python/`, `src/forecast.php`, `public/forecast.php`, `docs/api.md` |
| Thành viên 4 | Báo cáo, đối chiếu sai số, xuất tệp, kiểm thử, phát hành | `src/reports.php`, `src/charts.php`, `public/index.php`, `public/compare.php`, `public/export.php`, `tests/demo_case_test.php`, `docs/THIRD_PARTY_LICENSES.md` |
