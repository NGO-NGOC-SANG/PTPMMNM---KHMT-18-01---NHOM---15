# Danh mục giấy phép bên thứ ba

Mã nguồn của nhóm dùng giấy phép MIT (xem `LICENSE`). Các thành phần dưới đây thuộc tác giả khác và giữ giấy phép riêng.

## Thư viện

| Thành phần | Phiên bản đã thử | Dùng ở đâu | Giấy phép |
| --- | --- | --- | --- |
| PHP | 8.3 (XAMPP 8.3) | Web | PHP License 3.01 |
| MariaDB | bản đi kèm XAMPP | Cơ sở dữ liệu | GPL-2.0 |
| Python | 3.14 (Anaconda) | Dịch vụ dự báo | PSF License |
| Flask | 3.1.3 | `python/app.py` | BSD-3-Clause |
| pandas | 3.x | `scripts/convert_uci.py` (đọc tệp Excel gốc) | BSD-3-Clause |
| openpyxl | 3.x | pandas dùng để đọc `.xlsx` | MIT |
| pytest | 7+ | Kiểm thử Python | MIT |

## Phông chữ

| Thành phần | Nguồn | Giấy phép |
| --- | --- | --- |
| Be Vietnam Pro | Google Fonts | SIL Open Font License 1.1 |

## Mô hình

Không dùng trọng số huấn luyện sẵn. Mô hình Ridge (`python/model.py`) do nhóm tự viết và học lại từ dữ liệu mỗi lần dự báo, nên thuộc giấy phép MIT của nhóm.

## Dữ liệu

| Bộ dữ liệu | Nguồn | Giấy phép | Trích dẫn |
| --- | --- | --- | --- |
| Online Retail | UCI Machine Learning Repository, https://archive.ics.uci.edu/dataset/352/online+retail | CC BY 4.0 | Chen, D. (2015). Online Retail [Dataset]. UCI Machine Learning Repository. https://doi.org/10.24432/C5BW33 |
| Tuần mẫu 800 (`data/sample/tuan_mau_800.csv`) | Nhóm tự tạo theo ca demo của đề | MIT | |

Tệp dữ liệu UCI không đưa lên GitHub vì nặng 45 MB. README ghi cách tải và kiểm tra mã SHA-256.
