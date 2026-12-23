<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';
const UPLOAD_DIR = APP_ROOT . '/storage/uploads';

function config(?string $key = null): mixed
{
    static $cfg = null;
    if ($cfg === null) {
        $file = APP_ROOT . '/config/local.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('Missing php/config/local.php. Copy php/config/example.php to local.php and fill it in.');
        }
        $cfg = require $file;
    }
    return $key === null ? $cfg : ($cfg[$key] ?? null);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config('db');
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
    }
    return $pdo;
}

/** Run a query with bound params and return the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function val(string $sql, array $params = []): mixed
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function setting(string $name, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (rows('SELECT name, value FROM settings') as $r) {
            $cache[$r['name']] = $r['value'];
        }
    }
    return $cache[$name] ?? $default;
}

// ---------- Output helpers ----------

function h(mixed $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function peso(mixed $amount): string
{
    return '₱' . number_format((float)$amount, ((float)$amount == floor((float)$amount)) ? 0 : 2);
}

function fmt_dt(?string $dt, string $format = 'M j, Y g:i A'): string
{
    return $dt ? date($format, strtotime($dt)) : '—';
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function json_out(mixed $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function flash(?string $msg = null, string $type = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function abort(int $code, string $msg = ''): never
{
    http_response_code($code);
    $titles = [403 => 'Not allowed', 404 => 'Page not found', 419 => 'Session expired'];
    render('Error', function () use ($code, $msg, $titles) { ?>
        <div class="empty">
            <h1><?= h($titles[$code] ?? 'Something went wrong') ?></h1>
            <p><?= h($msg ?: 'Please go back and try again.') ?></p>
            <a class="btn" href="/">Go home</a>
        </div>
    <?php });
    exit;
}

// ---------- Input helpers ----------

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

/** "jUAN  dela cruz" -> "Juan Dela Cruz" */
function clean_name(string $name): string
{
    $name = preg_replace('/\s+/u', ' ', trim($name));
    return mb_convert_case(mb_strtolower($name), MB_CASE_TITLE, 'UTF-8');
}

/** Removes all spaces and lower-cases an email. */
function clean_email(string $email): string
{
    return mb_strtolower(preg_replace('/\s+/u', '', $email));
}

/** Philippine mobile: accepts 09xxxxxxxxx, 9xxxxxxxxx or +639xxxxxxxxx and returns +639xxxxxxxxx, or '' if invalid. */
function clean_phone(string $phone): string
{
    $d = preg_replace('/\D/', '', $phone);
    if (str_starts_with($d, '63')) $d = substr($d, 2);
    if (str_starts_with($d, '0')) $d = substr($d, 1);
    return preg_match('/^9\d{9}$/', $d) ? '+63' . $d : '';
}

/** True if text looks like it contains a phone number, email, link or social handle. */
function has_contact_info(string $text): bool
{
    return (bool)preg_match('/(\d[\s\-.]?){9,}|@[a-z0-9_.]{3,}|https?:\/\/|www\.|facebook|fb\.com|instagram|tiktok|telegram|viber|whatsapp|wechat|\.com\b/i', $text);
}

// ---------- Session, CSRF, auth ----------

function start_session(): void
{
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']),
    ]);
    session_name('haplosph');
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

function check_csrf(): void
{
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        abort(419, 'Your session expired. Please reload the page and try again.');
    }
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = row('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']]);
            if ($user && $user['status'] === 'suspended') {
                $_SESSION = [];
                $user = null;
                flash('Your account is suspended. Please contact support.', 'err');
            } elseif ($user && (!$user['last_active_at'] || strtotime($user['last_active_at']) < time() - 300)) {
                q('UPDATE users SET last_active_at = NOW() WHERE id = ?', [$user['id']]);
            }
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'];
        flash('Please log in first.', 'err');
        redirect('/login');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') abort(403, 'This page is for HaplosPH staff only.');
    return $u;
}

function my_technician(): ?array
{
    $u = current_user();
    return $u ? row('SELECT * FROM technicians WHERE user_id = ?', [$u['id']]) : null;
}

/** The start page for each kind of account: admin panel, technician portal or customer site. */
function home_for(array $user): string
{
    if ($user['role'] === 'admin') return '/admin';
    if (val('SELECT id FROM technicians WHERE user_id = ?', [$user['id']])) return '/tech';
    return '/';
}

/**
 * Where to go right after logging in. A page the user was sent away from is used only if it
 * belongs to their own area; otherwise they land on their area's start page.
 */
function after_login_path(array $user): string
{
    $home = home_for($user);
    $next = $_SESSION['after_login'] ?? '';
    unset($_SESSION['after_login']);
    if (!is_string($next) || !str_starts_with($next, '/') || str_starts_with($next, '//')) return $home;
    $path = parse_url($next, PHP_URL_PATH) ?: '/';
    $area = str_starts_with($path, '/admin') ? '/admin' : (preg_match('#^/tech(/|$)#', $path) ? '/tech' : '/');
    if ($area !== $home) return $home;
    return $path === '/' ? $home : $next;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id'];
    q('UPDATE users SET last_active_at = NOW() WHERE id = ?', [$user['id']]);
}

function new_code(int $len = 8): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < $len; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
    return $s;
}

function notify(int $userId, string $title, string $body = '', string $link = ''): void
{
    q('INSERT INTO notifications (user_id, title, body, link) VALUES (?,?,?,?)', [$userId, $title, $body ?: null, $link ?: null]);
}

function admin_log(string $action, string $target = '', string $note = ''): void
{
    $u = current_user();
    if ($u) q('INSERT INTO admin_log (admin_id, action, target, note) VALUES (?,?,?,?)', [$u['id'], $action, $target ?: null, $note ?: null]);
}

// ---------- Uploads ----------

/**
 * Saves one uploaded image from $_FILES[$field] (or a multi-file entry) and returns its relative path.
 * Throws RuntimeException with a user-facing message on bad input.
 */
function save_image(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The upload failed. Please try again.');
    }
    if ($file['size'] > 6 * 1024 * 1024) {
        throw new RuntimeException('Each photo must be 6 MB or smaller.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($file['tmp_name'])) {
        throw new RuntimeException('Please upload a JPG, PNG or WebP photo.');
    }
    $dir = date('Y/m');
    if (!is_dir(UPLOAD_DIR . '/' . $dir)) mkdir(UPLOAD_DIR . '/' . $dir, 0775, true);
    $name = $dir . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException('Could not save the photo.');
    }
    return $name;
}

/** Normalises $_FILES['x'] (single or multiple) into a list of file arrays. */
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f) return [];
    if (!is_array($f['name'])) return $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
    $out = [];
    foreach ($f['name'] as $i => $_) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $out[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

function file_url(?array $file): string
{
    return $file ? '/file/' . (int)$file['id'] : '/assets/avatar.svg';
}

// ---------- Geography ----------

function distance_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/** The customer's chosen location: ['lat','lng','label','area_id'] or null. */
function my_location(): ?array
{
    return $_SESSION['loc'] ?? null;
}

function areas_by_province(): array
{
    $out = [];
    foreach (rows('SELECT * FROM areas WHERE active = 1 ORDER BY province, district') as $a) {
        $out[$a['province']][] = $a;
    }
    return $out;
}

function area_select(string $name, ?int $selected, bool $required = true): string
{
    $html = '<select name="' . h($name) . '"' . ($required ? ' required' : '') . '><option value="">Choose city / municipality</option>';
    foreach (areas_by_province() as $prov => $list) {
        $html .= '<optgroup label="' . h($prov) . '">';
        foreach ($list as $a) {
            $html .= '<option value="' . (int)$a['id'] . '"' . ((int)$a['id'] === $selected ? ' selected' : '') . '>' . h($a['district']) . ', ' . h($prov) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html . '</select>';
}
