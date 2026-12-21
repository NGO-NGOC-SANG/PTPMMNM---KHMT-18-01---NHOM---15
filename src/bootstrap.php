<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_name('sodoanhthu');
    session_start();
}

function cfg(?string $key = null)
{
    if (!isset($GLOBALS['__cfg'])) {
        $GLOBALS['__cfg'] = require __DIR__ . '/../config.php';
    }
    return $key === null ? $GLOBALS['__cfg'] : $GLOBALS['__cfg'][$key];
}

/** Ghi đè cấu hình lúc chạy (dùng trong test) */
function cfg_set(string $key, $value): void
{
    cfg();
    $GLOBALS['__cfg'][$key] = $value;
}

function db(): PDO
{
    static $pdo;
    if ($pdo === null) {
        $pdo = new PDO(cfg('db_dsn'), cfg('db_user'), cfg('db_pass'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function is_sqlite(): bool
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function money($n): string
{
    return number_format((float)$n, 2, ',', '.');
}

function flash(?string $msg = null, string $type = 'ok')
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Ngày hợp lệ dạng Y-m-d */
function valid_date(?string $s): bool
{
    if (!$s || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return false;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $s);
    return $d && $d->format('Y-m-d') === $s;
}

/** Thứ Hai của tuần ISO chứa ngày $d */
function week_start(DateTimeInterface $d): string
{
    $m = DateTime::createFromInterface($d);
    $dow = (int)$m->format('N'); // 1 = thứ Hai
    if ($dow > 1) {
        $m->modify('-' . ($dow - 1) . ' days');
    }
    return $m->format('Y-m-d');
}

/** Hiển thị ngày kiểu Việt Nam: 2011-10-10 -> 10/10/2011 */
function vn_date(?string $d): string
{
    if (!$d || !preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m)) return (string)$d;
    return "$m[3]/$m[2]/$m[1]";
}

function add_weeks(string $week, int $n): string
{
    $d = new DateTime($week);
    $d->modify(($n >= 0 ? '+' : '') . ($n * 7) . ' days');
    return $d->format('Y-m-d');
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/importer.php';
require_once __DIR__ . '/reports.php';
require_once __DIR__ . '/forecast.php';
