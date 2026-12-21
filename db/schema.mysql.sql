-- Schema cho MySQL 8 / MariaDB 10.4+ (XAMPP)
CREATE TABLE IF NOT EXISTS users (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  username             VARCHAR(30) NOT NULL UNIQUE,
  full_name            VARCHAR(100) NOT NULL,
  password_hash        VARCHAR(255) NOT NULL,
  role                 ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  is_active            TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  failed_logins        INT NOT NULL DEFAULT 0,
  locked_until         DATETIME NULL,
  last_login_at        DATETIME NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS import_batch (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  file_name      VARCHAR(255) NOT NULL,
  file_sha256    CHAR(64) NOT NULL UNIQUE,
  total_rows     INT NOT NULL DEFAULT 0,
  valid_rows     INT NOT NULL DEFAULT 0,
  error_rows     INT NOT NULL DEFAULT 0,
  duplicate_rows INT NOT NULL DEFAULT 0,
  status         ENUM('preview','confirmed') NOT NULL DEFAULT 'preview',
  created_by     INT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS transaction_line (
  id           BIGINT AUTO_INCREMENT PRIMARY KEY,
  batch_id     INT NULL,
  invoice_no   VARCHAR(20) NOT NULL,
  stock_code   VARCHAR(20) NOT NULL,
  description  VARCHAR(255),
  quantity     INT NOT NULL,
  unit_price   DECIMAL(10,2) NOT NULL,
  invoiced_at  DATETIME NOT NULL,
  week_start   DATE NOT NULL,
  line_type    ENUM('sale','return') NOT NULL,
  amount       DECIMAL(12,2) NOT NULL,
  row_hash     CHAR(64) NOT NULL UNIQUE,
  INDEX idx_week (week_start),
  INDEX idx_time (invoiced_at),
  FOREIGN KEY (batch_id) REFERENCES import_batch(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS import_error (
  id        BIGINT AUTO_INCREMENT PRIMARY KEY,
  batch_id  INT NOT NULL,
  line_no   INT NOT NULL,
  raw_line  TEXT,
  reason    VARCHAR(255) NOT NULL,
  FOREIGN KEY (batch_id) REFERENCES import_batch(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS forecast (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  request_key      CHAR(64) NOT NULL UNIQUE,
  target_week      DATE NOT NULL,
  history_from     DATE NULL,
  history_to       DATE NULL,
  model_version    VARCHAR(50) NOT NULL,
  predicted_amount DECIMAL(12,2) NULL,
  baseline_amount  DECIMAL(12,2) NULL,
  status           ENUM('pending','done','failed','insufficient') NOT NULL,
  error_message    VARCHAR(255) NULL,
  model_info       TEXT NULL,
  created_by       INT NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE OR REPLACE VIEW v_weekly_revenue AS
SELECT week_start,
       SUM(CASE WHEN line_type = 'sale'   THEN amount ELSE 0 END) AS sales_amount,
       SUM(CASE WHEN line_type = 'return' THEN amount ELSE 0 END) AS return_amount,
       SUM(CASE WHEN line_type = 'sale'   THEN amount ELSE -amount END) AS net_amount,
       COUNT(*) AS line_count
FROM transaction_line
GROUP BY week_start;
