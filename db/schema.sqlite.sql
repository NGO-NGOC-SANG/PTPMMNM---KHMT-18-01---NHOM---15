-- Schema SQLite: chỉ dùng cho test tự động khi không có MySQL
CREATE TABLE IF NOT EXISTS users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  username TEXT NOT NULL UNIQUE,
  full_name TEXT NOT NULL,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'staff',
  is_active INTEGER NOT NULL DEFAULT 1,
  must_change_password INTEGER NOT NULL DEFAULT 1,
  failed_logins INTEGER NOT NULL DEFAULT 0,
  locked_until TEXT,
  last_login_at TEXT,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS import_batch (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  file_name TEXT NOT NULL,
  file_sha256 TEXT NOT NULL UNIQUE,
  total_rows INTEGER NOT NULL DEFAULT 0,
  valid_rows INTEGER NOT NULL DEFAULT 0,
  error_rows INTEGER NOT NULL DEFAULT 0,
  duplicate_rows INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'preview',
  created_by INTEGER,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS transaction_line (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  batch_id INTEGER,
  invoice_no TEXT NOT NULL,
  stock_code TEXT NOT NULL,
  description TEXT,
  quantity INTEGER NOT NULL,
  unit_price NUMERIC NOT NULL,
  invoiced_at TEXT NOT NULL,
  week_start TEXT NOT NULL,
  line_type TEXT NOT NULL,
  amount NUMERIC NOT NULL,
  row_hash TEXT NOT NULL UNIQUE
);
CREATE INDEX IF NOT EXISTS idx_week ON transaction_line(week_start);
CREATE TABLE IF NOT EXISTS import_error (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  batch_id INTEGER NOT NULL,
  line_no INTEGER NOT NULL,
  raw_line TEXT,
  reason TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS forecast (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  request_key TEXT NOT NULL UNIQUE,
  target_week TEXT NOT NULL,
  history_from TEXT,
  history_to TEXT,
  model_version TEXT NOT NULL,
  predicted_amount NUMERIC,
  baseline_amount NUMERIC,
  status TEXT NOT NULL,
  error_message TEXT,
  model_info TEXT,
  created_by INTEGER,
  created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
DROP VIEW IF EXISTS v_weekly_revenue;
CREATE VIEW v_weekly_revenue AS
SELECT week_start,
       ROUND(SUM(CASE WHEN line_type = 'sale'   THEN amount ELSE 0 END), 2) AS sales_amount,
       ROUND(SUM(CASE WHEN line_type = 'return' THEN amount ELSE 0 END), 2) AS return_amount,
       ROUND(SUM(CASE WHEN line_type = 'sale'   THEN amount ELSE -amount END), 2) AS net_amount,
       COUNT(*) AS line_count
FROM transaction_line
GROUP BY week_start;
