<?php
/*
 * Nhập giao dịch từ CSV theo định dạng UCI Online Retail:
 * InvoiceNo, StockCode, Description, Quantity, InvoiceDate, UnitPrice, CustomerID, Country
 *
 * Quy tắc (ghi trong README):
 *  - Dòng bán: Quantity > 0 và InvoiceNo không bắt đầu bằng "C"
 *  - Dòng trả: InvoiceNo bắt đầu bằng "C" hoặc Quantity < 0  -> amount = |Quantity| * UnitPrice
 *  - Đơn giá <= 0, thiếu ngày, số sai định dạng -> dòng lỗi
 *  - StockCode "B" (điều chỉnh nợ xấu) -> loại
 *  - Trùng mã hóa đơn + mã hàng + thời điểm + số lượng + đơn giá -> bỏ qua
 *  - Không lưu CustomerID
 */

const REQUIRED_COLS = ['invoiceno', 'stockcode', 'quantity', 'invoicedate', 'unitprice'];

function parse_invoice_date(string $s): ?DateTime
{
    $s = trim($s);
    $formats = ['!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d', '!n/j/Y G:i', '!n/j/Y H:i', '!m/d/Y H:i', '!n/j/Y G:i:s'];
    foreach ($formats as $f) {
        $d = DateTime::createFromFormat($f, $s);
        $errors = DateTime::getLastErrors();
        if ($d && (!$errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $d;
        }
    }
    return null;
}

/** Trả về ['ok'=>true,'row'=>[...]] hoặc ['ok'=>false,'reason'=>'...'] */
function parse_line(array $rec): array
{
    $inv   = trim((string)($rec['invoiceno'] ?? ''));
    $stock = trim((string)($rec['stockcode'] ?? ''));
    $qtyS  = trim((string)($rec['quantity'] ?? ''));
    $priceS = str_replace(',', '.', trim((string)($rec['unitprice'] ?? '')));
    $dateS = (string)($rec['invoicedate'] ?? '');

    if ($inv === '') return ['ok' => false, 'reason' => 'Thiếu mã hóa đơn'];
    if ($stock === '') return ['ok' => false, 'reason' => 'Thiếu mã hàng'];
    if (strtoupper($stock) === 'B') return ['ok' => false, 'reason' => 'Dòng điều chỉnh kế toán (StockCode B), không tính'];
    if (!preg_match('/^-?\d+$/', $qtyS) || (int)$qtyS === 0) return ['ok' => false, 'reason' => 'Số lượng không hợp lệ'];
    if (!is_numeric($priceS)) return ['ok' => false, 'reason' => 'Đơn giá sai định dạng'];
    $price = round((float)$priceS, 2);
    if ($price <= 0) return ['ok' => false, 'reason' => 'Đơn giá ≤ 0'];
    $d = parse_invoice_date($dateS);
    if (!$d) return ['ok' => false, 'reason' => 'Ngày không đọc được'];

    $qty = (int)$qtyS;
    $isReturn = stripos($inv, 'C') === 0 || $qty < 0;
    $at = $d->format('Y-m-d H:i:s');
    $priceStr = number_format($price, 2, '.', '');

    return ['ok' => true, 'row' => [
        'invoice_no'  => $inv,
        'stock_code'  => $stock,
        'description' => mb_substr(trim((string)($rec['description'] ?? '')), 0, 255),
        'quantity'    => $qty,
        'unit_price'  => $priceStr,
        'invoiced_at' => $at,
        'week_start'  => week_start($d),
        'line_type'   => $isReturn ? 'return' : 'sale',
        'amount'      => number_format(abs($qty) * $price, 2, '.', ''),
        'row_hash'    => hash('sha256', implode('|', [$inv, $stock, $at, $qty, $priceStr])),
    ]];
}

/**
 * Đọc CSV từng dòng, gọi $onLine($lineNo, $result, $raw) cho mỗi dòng dữ liệu.
 * Ném Exception nếu thiếu cột bắt buộc.
 */
function walk_csv(string $path, callable $onLine): void
{
    $fh = fopen($path, 'r');
    if (!$fh) throw new RuntimeException('Không mở được tệp');
    $header = fgetcsv($fh, 0, ',', '"', '');
    if (!$header) throw new RuntimeException('Tệp rỗng');
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$header[0]); // bỏ BOM
    $cols = array_map(fn($c) => strtolower(trim((string)$c)), $header);
    $missing = array_diff(REQUIRED_COLS, $cols);
    if ($missing) {
        fclose($fh);
        throw new RuntimeException('Thiếu cột: ' . implode(', ', $missing));
    }
    $lineNo = 1;
    while (($vals = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $lineNo++;
        if ($vals === [null] || (count($vals) === 1 && trim((string)$vals[0]) === '')) continue;
        $rec = [];
        foreach ($cols as $i => $c) $rec[$c] = $vals[$i] ?? '';
        $onLine($lineNo, parse_line($rec), implode(',', $vals));
    }
    fclose($fh);
}

/** Xem trước: đếm dòng hợp lệ, lỗi, trùng trong tệp, số hóa đơn */
function preview_file(string $path): array
{
    @set_time_limit(0);
    $p = ['total' => 0, 'valid' => 0, 'errors' => [], 'error_count' => 0, 'dup_in_file' => 0,
          'invoices' => 0, 'sale_lines' => 0, 'return_lines' => 0, 'weeks' => []];
    $seen = [];
    $inv = [];
    walk_csv($path, function ($no, $r, $raw) use (&$p, &$seen, &$inv) {
        $p['total']++;
        if (!$r['ok']) {
            $p['error_count']++;
            if (count($p['errors']) < 50) $p['errors'][] = ['line' => $no, 'reason' => $r['reason'], 'raw' => $raw];
            return;
        }
        $row = $r['row'];
        $k = substr($row['row_hash'], 0, 20);
        if (isset($seen[$k])) { $p['dup_in_file']++; return; }
        $seen[$k] = true;
        $p['valid']++;
        $inv[$row['invoice_no']] = true;
        $p[$row['line_type'] === 'sale' ? 'sale_lines' : 'return_lines']++;
        $p['weeks'][$row['week_start']] = true;
    });
    $p['invoices'] = count($inv);
    ksort($p['weeks']);
    $p['weeks'] = array_keys($p['weeks']);
    return $p;
}

function batch_by_sha(string $sha): ?array
{
    $st = db()->prepare('SELECT * FROM import_batch WHERE file_sha256 = ?');
    $st->execute([$sha]);
    return $st->fetch() ?: null;
}

/** Nhập thật vào CSDL. Trả về thống kê. Nhập lại cùng tệp sẽ bị từ chối. */
function import_file(string $path, string $fileName): array
{
    $sha = hash_file('sha256', $path);
    if ($b = batch_by_sha($sha)) {
        throw new RuntimeException('Tệp này đã được nhập lúc ' . $b['created_at'] . ' (lần nhập #' . $b['id'] . ').');
    }
    @set_time_limit(0);               // bộ UCI hơn 540 nghìn dòng
    $pdo = db();
    $ignore = is_sqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO import_batch (file_name, file_sha256, status, created_by) VALUES (?, ?, ?, ?)')
            ->execute([$fileName, $sha, 'confirmed', $_SESSION['uid'] ?? null]);
        $batchId = (int)$pdo->lastInsertId();
        // Ghi theo lô 500 dòng một câu INSERT cho nhanh (nhập 540 nghìn dòng trong khoảng 1 phút)
        $cols = '(batch_id, invoice_no, stock_code, description, quantity, unit_price, invoiced_at, week_start, line_type, amount, row_hash)';
        $buf = [];
        $s = ['total' => 0, 'valid' => 0, 'errors' => 0, 'duplicates' => 0];
        $flush = function () use (&$buf, &$s, $pdo, $ignore, $cols) {
            if (!$buf) return;
            $ph = implode(',', array_fill(0, count($buf), '(?,?,?,?,?,?,?,?,?,?,?)'));
            $st = $pdo->prepare("$ignore INTO transaction_line $cols VALUES $ph");
            $st->execute(array_merge(...$buf));
            $s['valid'] += $st->rowCount();
            $s['duplicates'] += count($buf) - $st->rowCount();
            $buf = [];
        };
        $err = $pdo->prepare('INSERT INTO import_error (batch_id, line_no, raw_line, reason) VALUES (?,?,?,?)');
        walk_csv($path, function ($no, $r, $raw) use (&$s, &$buf, $flush, $err, $batchId) {
            $s['total']++;
            if (!$r['ok']) {
                $s['errors']++;
                $err->execute([$batchId, $no, mb_substr($raw, 0, 1000), $r['reason']]);
                return;
            }
            $x = $r['row'];
            $buf[] = [$batchId, $x['invoice_no'], $x['stock_code'], $x['description'], $x['quantity'],
                $x['unit_price'], $x['invoiced_at'], $x['week_start'], $x['line_type'], $x['amount'], $x['row_hash']];
            if (count($buf) >= 500) $flush();
        });
        $flush();
        $pdo->prepare('UPDATE import_batch SET total_rows=?, valid_rows=?, error_rows=?, duplicate_rows=? WHERE id=?')
            ->execute([$s['total'], $s['valid'], $s['errors'], $s['duplicates'], $batchId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    $s['batch_id'] = $batchId;
    return $s;
}
