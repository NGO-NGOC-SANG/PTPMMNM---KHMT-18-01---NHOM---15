# Hướng dẫn đóng góp

Mọi thay đổi đi theo một đường: **issue → nhánh → commit → pull request → review → merge**. Không ai push thẳng lên `main`.

## 1. Mở issue
Mỗi việc là một issue: tiêu đề ngắn, mô tả việc cần làm và cách kiểm tra. Gán (Assignees) cho người làm.

## 2. Tạo nhánh từ `main` mới nhất
```bash
git switch main
git pull --ff-only
git switch -c <loai>/<so-issue>-<ten-ngan>
```
Ví dụ: `feat/3-nhap-du-lieu`, `fix/12-tuan-thieu-ngay`. Loại nhánh: `feat/` (chức năng mới), `fix/` (sửa lỗi), `docs/` (tài liệu), `test/` (kiểm thử).

## 3. Commit
Mỗi commit làm một việc, viết tiếng Việt, mở đầu bằng loại:
```
feat: nhận diện dòng trả hàng theo mã C và số lượng âm
fix: bỏ tuần thiếu ngày khỏi lịch sử dự báo
test: thêm ca tuần mẫu doanh thu thuần 800
docs: ghi quy tắc tổng hợp vào README
```
Không commit dữ liệu lớn (`data/uci/*.csv`), tệp `.env`, thư mục `logs/`.

## 4. Pull request
- Push nhánh: `git push -u origin <ten-nhanh>`, rồi mở pull request vào `main`.
- Mô tả: làm gì, cách thử, và ghi `Closes #<số issue>` để issue tự đóng khi merge.
- Chạy test trước khi mở: `run_tests.bat` (Windows) hoặc `php tests/demo_case_test.php` và `python -m pytest python`.

## 5. Review
Ít nhất **một thành viên khác** đọc và bấm *Approve* (hoặc để lại nhận xét cần sửa). Người mở PR sửa theo nhận xét, rồi mới merge.

## 6. Phát hành
Khi `main` đã chạy thử trên máy khác: gắn tag và tạo Release trên GitHub.
```bash
git switch main
git pull --ff-only
git tag -a v1.0.0 -m "FIT4111 final submission"
git push origin v1.0.0
```
Sau mỗi lần merge, mọi người chạy `git switch main` và `git pull --ff-only` trước khi làm việc tiếp.
