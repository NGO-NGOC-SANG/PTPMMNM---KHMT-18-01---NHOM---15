<?php
/*
 * Tài khoản nhân viên.
 * - Mật khẩu lưu bằng password_hash (bcrypt), không bao giờ lưu dạng chữ thường.
 * - Sai mật khẩu 5 lần liên tiếp: khóa tài khoản 5 phút.
 * - Mọi biểu mẫu POST có mã chống giả mạo (CSRF).
 * - Vai trò: admin (quản lý: thêm/khóa nhân viên) và staff (nhân viên: dùng các chức năng nghiệp vụ).
 */

const MAX_FAILED_LOGINS = 5;
const LOCK_MINUTES = 5;
const MIN_PASSWORD_LEN = 8;

function current_user(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $id = $_SESSION['uid'] ?? null;
    if (!$id) return $u = null;
    $st = db()->prepare('SELECT id, username, full_name, role, is_active, must_change_password FROM users WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch() ?: null;
    if ($u && !(int)$u['is_active']) {   // bị khóa trong lúc đang đăng nhập
        logout_user();
        $u = null;
    }
    return $u;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

/** Bắt buộc đăng nhập; chưa đăng nhập thì chuyển sang trang đăng nhập rồi quay lại đúng trang này */
function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $next = $_SERVER['REQUEST_METHOD'] === 'GET' ? ($_SERVER['REQUEST_URI'] ?? 'index.php') : 'index.php';
        redirect('login.php?next=' . urlencode($next));
    }
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ((int)$u['must_change_password'] && !in_array($page, ['account.php', 'logout.php'], true)) {
        flash('Bạn cần đổi mật khẩu trước khi tiếp tục.', 'err');
        redirect('account.php');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        flash('Chỉ quản lý mới mở được trang quản lý nhân viên.', 'err');
        redirect('index.php');
    }
    return $u;
}

/** Chỉ cho phép quay lại đường dẫn nội bộ (chống chuyển hướng ra trang lạ) */
function safe_next(?string $next): string
{
    $next = (string)$next;
    if ($next === '' || !preg_match('~^/?[A-Za-z0-9_\-]+\.php(\?[^\s]*)?$~', ltrim($next, '/'))) return 'index.php';
    return ltrim($next, '/');
}

/** Kiểm tra đăng nhập. Trả về [true, user] hoặc [false, thông báo lỗi] */
function attempt_login(string $username, string $password): array
{
    $st = db()->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([trim($username)]);
    $u = $st->fetch();
    $generic = 'Tên đăng nhập hoặc mật khẩu không đúng.';
    if (!$u) {
        password_verify($password, password_hash('khong-ton-tai', PASSWORD_DEFAULT)); // giữ thời gian xử lý như nhau
        return [false, $generic];
    }
    if (!(int)$u['is_active']) return [false, 'Tài khoản đã bị khóa. Liên hệ quản lý.'];
    if ($u['locked_until'] && strtotime($u['locked_until']) > time()) {
        $m = (int)ceil((strtotime($u['locked_until']) - time()) / 60);
        return [false, "Sai mật khẩu quá nhiều lần. Thử lại sau $m phút."];
    }
    if (!password_verify($password, $u['password_hash'])) {
        $fails = (int)$u['failed_logins'] + 1;
        $lock = $fails >= MAX_FAILED_LOGINS ? date('Y-m-d H:i:s', time() + LOCK_MINUTES * 60) : null;
        db()->prepare('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?')
            ->execute([$lock ? 0 : $fails, $lock, $u['id']]);
        return [false, $lock ? 'Sai mật khẩu ' . MAX_FAILED_LOGINS . ' lần. Tài khoản tạm khóa ' . LOCK_MINUTES . ' phút.' : $generic];
    }
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    db()->prepare('UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = ? WHERE id = ?')
        ->execute([date('Y-m-d H:i:s'), $u['id']]);
    if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);   // chống chiếm phiên
    $_SESSION['uid'] = (int)$u['id'];
    return [true, $u];
}

function logout_user(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }
}

function password_problem(string $pw, string $username = ''): ?string
{
    if (mb_strlen($pw) < MIN_PASSWORD_LEN) return 'Mật khẩu cần ít nhất ' . MIN_PASSWORD_LEN . ' ký tự.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Mật khẩu cần có cả chữ và số.';
    if ($username !== '' && stripos($pw, $username) !== false) return 'Mật khẩu không được chứa tên đăng nhập.';
    return null;
}

/** Tạo tài khoản. Trả về id. Ném lỗi nếu dữ liệu không hợp lệ */
function create_user(string $username, string $fullName, string $password, string $role = 'staff', bool $mustChange = true): int
{
    $username = strtolower(trim($username));
    if (!preg_match('/^[a-z0-9_.]{3,30}$/', $username)) throw new RuntimeException('Tên đăng nhập 3–30 ký tự, chỉ gồm chữ thường không dấu, số, dấu chấm, gạch dưới.');
    if (trim($fullName) === '') throw new RuntimeException('Cần nhập họ tên.');
    if (!in_array($role, ['admin', 'staff'], true)) throw new RuntimeException('Vai trò không hợp lệ.');
    if ($p = password_problem($password, $username)) throw new RuntimeException($p);
    $st = db()->prepare('SELECT 1 FROM users WHERE username = ?');
    $st->execute([$username]);
    if ($st->fetchColumn()) throw new RuntimeException("Tên đăng nhập \"$username\" đã có người dùng.");
    db()->prepare('INSERT INTO users (username, full_name, password_hash, role, must_change_password) VALUES (?,?,?,?,?)')
        ->execute([$username, mb_substr(trim($fullName), 0, 100), password_hash($password, PASSWORD_DEFAULT), $role, $mustChange ? 1 : 0]);
    return (int)db()->lastInsertId();
}

function set_password(int $userId, string $password, bool $mustChange): void
{
    db()->prepare('UPDATE users SET password_hash = ?, must_change_password = ?, failed_logins = 0, locked_until = NULL WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $mustChange ? 1 : 0, $userId]);
}

/* ---------- chống giả mạo biểu mẫu (CSRF) ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function verify_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    $t = (string)($_POST['csrf'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        http_response_code(400);
        flash('Phiên làm việc đã hết hạn hoặc biểu mẫu không hợp lệ. Hãy thử lại.', 'err');
        $ref = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''));
        redirect(safe_next(basename($ref['path'] ?? '') . (isset($ref['query']) ? '?' . $ref['query'] : '')));
    }
}
