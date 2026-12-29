<?php
// Who is logged in, who may open a page, and form protection (CSRF).

function start_session()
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

// Put csrf_field() inside every form. It proves the form came from our own website.
function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

// Call this before saving anything from a form.
function check_csrf()
{
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        show_error(419, 'Your session expired. Please reload the page and try again.');
    }
}

// The logged-in user, or null. Changing the password raises session_version, which logs out every other device.
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = get_one('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']]);
            if ($user && (int)$user['session_version'] !== ($_SESSION['session_version'] ?? 0)) {
                $_SESSION = [];
                $user = null;
            } elseif ($user && $user['status'] === 'suspended') {
                $_SESSION = [];
                $user = null;
                flash('Your account is suspended. Please contact support.', 'err');
            } elseif ($user && (!$user['last_active_at'] || strtotime($user['last_active_at']) < time() - 300)) {
                run_query('UPDATE users SET last_active_at = NOW() WHERE id = ?', [$user['id']]);
            }
        }
    }
    return $user;
}

// Put this at the top of a page that needs a login.
function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'];
        flash('Please log in first.', 'err');
        // A Book button adds ?booking=1 so the login page knows to show the technician.
        $path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        redirect(str_starts_with($path, '/book/') ? '/login?booking=1' : '/login');
    }
    return $u;
}

// Put this at the top of every admin page.
function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') show_error(403, 'This page is for HaplosPH staff only.');
    return $u;
}

function my_technician(): ?array
{
    $u = current_user();
    return $u ? get_one('SELECT * FROM technicians WHERE user_id = ?', [$u['id']]) : null;
}

// Put this at the top of every technician page. Use true if only approved technicians may open it.
function require_tech(bool $approvedOnly = false): array
{
    require_login();
    $t = my_technician();
    if (!$t) redirect('/tech/apply');
    if ($approvedOnly && $t['status'] !== 'approved') redirect('/tech/profile');
    return $t;
}

// The start page for each kind of account: admin panel, technician portal or customer site.
function home_for(array $user): string
{
    if ($user['role'] === 'admin') return '/admin';
    if (get_value('SELECT id FROM technicians WHERE user_id = ?', [$user['id']])) return '/tech';
    return '/';
}

// Where to go right after logging in. A page the user was sent away from is used only if it
// belongs to their own area; otherwise they land on their area's start page.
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

function login_user(array $user)
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id'];
    $_SESSION['session_version'] = (int)$user['session_version'];
    run_query('UPDATE users SET last_active_at = NOW() WHERE id = ?', [$user['id']]);
    // Remember this device for 90 days. See is_known_device().
    setcookie('haplosph_device', device_code($user), [
        'expires' => time() + 90 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']),
    ]);
}

// A code that only our server can make for this account. It changes when the password changes.
function device_code(array $user): string
{
    return hash_hmac('sha256', 'device:' . $user['id'], $user['password_hash']);
}

// True if this browser has logged in to this account before.
function is_known_device(?array $user): bool
{
    $code = $_COOKIE['haplosph_device'] ?? '';
    return $user && is_string($code) && hash_equals(device_code($user), $code);
}

// The visitor's internet address. One home or phone can own a whole IPv6 block, so only its first half (/64) is kept.
function visitor_address(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $packed = @inet_pton($ip);
    if ($packed === false || strlen($packed) !== 16) return $ip;
    return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8));
}

// Password guessing limit per 10 minutes:
// 8 tries for one account from the same address, 30 from the same address, 40 for one account from everywhere.
// A known device skips the last limit, so a stranger's wrong guesses can't lock out the real owner.
function too_many_logins(string $email, string $ip, bool $knownDevice): bool
{
    $r = get_one('SELECT COALESCE(SUM(ip = ? AND email = ?), 0) AS same, COALESCE(SUM(ip = ?), 0) AS address, COALESCE(SUM(email = ?), 0) AS account
                  FROM login_attempts WHERE (ip = ? OR email = ?) AND created_at > NOW() - INTERVAL 10 MINUTE', [$ip, $email, $ip, $email, $ip, $email]);
    return $r['same'] >= 8 || $r['address'] >= 30 || ($r['account'] >= 40 && !$knownDevice);
}
