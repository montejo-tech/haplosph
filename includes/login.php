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

// The logged-in user, or null.
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = get_one('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']]);
            if ($user && $user['status'] === 'suspended') {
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
        redirect('/login');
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
    run_query('UPDATE users SET last_active_at = NOW() WHERE id = ?', [$user['id']]);
}

// Password guessing limit per 10 minutes: 8 tries for one account and 30 in total from the same address.
function too_many_logins(string $email, string $ip): bool
{
    $r = get_one('SELECT COUNT(*) AS total, COALESCE(SUM(email = ?), 0) AS same FROM login_attempts WHERE ip = ? AND created_at > NOW() - INTERVAL 10 MINUTE', [$email, $ip]);
    return $r['same'] >= 8 || $r['total'] >= 30;
}
