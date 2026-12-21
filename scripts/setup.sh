#!/usr/bin/env bash
# Dựng lại trên Linux (Ubuntu): cài gói, tạo CSDL rỗng, chạy 2 dịch vụ.
set -euo pipefail
cd "$(dirname "$0")/.."
sudo apt-get install -y php-cli php-mysql php-curl php-mbstring php-sqlite3 mariadb-server python3-venv
python3 -m venv .venv && . .venv/bin/activate && pip install -r python/requirements.txt
# MariaDB: tạo tài khoản theo config.php (mặc định root, không mật khẩu) hoặc đặt DB_USER/DB_PASS
php setup_db.php
(cd python && python app.py &) 
php -S 0.0.0.0:8000 -t public
