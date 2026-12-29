<?php
// Small helpers used by every page.

// Makes text safe to show in HTML. Use it on everything that came from a person: e($name)
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// 850 -> ₱850
function peso($amount): string
{
    return '₱' . number_format((float)$amount, ((float)$amount == floor((float)$amount)) ? 0 : 2);
}

// 2026-12-29 14:00:00 -> Dec 29, 2026 2:00 PM
function show_date(?string $dt, string $format = 'M j, Y g:i A'): string
{
    return $dt ? date($format, strtotime($dt)) : '—';
}

// plural(1, 'job') = "1 job", plural(3, 'job') = "3 jobs"
function plural(int $n, string $word): string
{
    return $n . ' ' . $word . ($n === 1 ? '' : 's');
}

// Sends the visitor to another page and stops.
function redirect(string $path)
{
    header('Location: ' . $path);
    exit;
}

// Sends data to JavaScript and stops.
function json_out($data, int $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// flash('Saved.') shows a message on the next page. Use 'err' as the second value for errors.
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

// A value from a form or from the address, with the spaces around it removed.
function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

// True when a form was submitted.
function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

// "jUAN  dela cruz" -> "Juan Dela Cruz"
function clean_name(string $name): string
{
    $name = preg_replace('/\s+/u', ' ', trim($name));
    return mb_convert_case(mb_strtolower($name), MB_CASE_TITLE, 'UTF-8');
}

// Removes all spaces and lower-cases an email.
function clean_email(string $email): string
{
    return mb_strtolower(preg_replace('/\s+/u', '', $email));
}

// Philippine mobile: accepts 09xxxxxxxxx, 9xxxxxxxxx or +639xxxxxxxxx and returns +639xxxxxxxxx, or '' if invalid.
function clean_phone(string $phone): string
{
    $d = preg_replace('/\D/', '', $phone);
    if (str_starts_with($d, '63')) $d = substr($d, 2);
    if (str_starts_with($d, '0')) $d = substr($d, 1);
    return preg_match('/^9\d{9}$/', $d) ? '+63' . $d : '';
}

// True if text looks like it contains a phone number, email, link or social handle.
function has_contact_info(string $text): bool
{
    return (bool)preg_match('/(\d[\s\-.]?){9,}|@[a-z0-9_.]{3,}|https?:\/\/|www\.|facebook|fb\.com|instagram|tiktok|telegram|viber|whatsapp|wechat|\.com\b/i', $text);
}

function new_code(int $len = 8): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    for ($i = 0; $i < $len; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
    return $s;
}

// Adds a notification for one user.
function notify(int $userId, string $title, string $body = '', string $link = '')
{
    run_query('INSERT INTO notifications (user_id, title, body, link) VALUES (?,?,?,?)', [$userId, $title, $body ?: null, $link ?: null]);
}

// Remembers what an admin did (Admin > Activity log).
function admin_log(string $action, string $target = '', string $note = '')
{
    $u = current_user();
    if ($u) run_query('INSERT INTO admin_log (admin_id, action, target, note) VALUES (?,?,?,?)', [$u['id'], $action, $target ?: null, $note ?: null]);
}

// Distance between two places on the map, in kilometers.
function distance_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

// The customer's chosen location: ['lat','lng','label','area_id'] or null.
function my_location(): ?array
{
    return $_SESSION['loc'] ?? null;
}

function areas_by_province(): array
{
    $out = [];
    foreach (get_all('SELECT * FROM areas WHERE active = 1 ORDER BY province, district') as $a) {
        $out[$a['province']][] = $a;
    }
    return $out;
}

function area_select(string $name, ?int $selected, bool $required = true): string
{
    $html = '<select name="' . e($name) . '"' . ($required ? ' required' : '') . '><option value="">Choose city / municipality</option>';
    foreach (areas_by_province() as $prov => $list) {
        $html .= '<optgroup label="' . e($prov) . '">';
        foreach ($list as $a) {
            $html .= '<option value="' . (int)$a['id'] . '"' . ((int)$a['id'] === $selected ? ' selected' : '') . '>' . e($a['district']) . ', ' . e($prov) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html . '</select>';
}

function stars(float $rating, int $count = -1): string
{
    $s = '<span class="stars"><svg viewBox="0 0 24 24" width="16" height="16"><path fill="#F29D0C" d="m12 3 2.8 5.8 6.2.9-4.5 4.4 1 6.3L12 17.5 6.5 20.4l1-6.3L3 9.7l6.2-.9z"/></svg><b>' . ($rating > 0 ? number_format($rating, 1) : 'New') . '</b>';
    if ($count > 0) $s .= ' <span class="muted">(' . $count . ' review' . ($count === 1 ? '' : 's') . ')</span>';
    return $s . '</span>';
}

function status_badge(string $status): string
{
    $labels = [
        'pending' => 'Waiting for technician', 'accepted' => 'Confirmed', 'on_the_way' => 'On the way',
        'arrived' => 'Arrived', 'in_session' => 'In session', 'completed' => 'Completed',
        'declined' => 'Declined', 'expired' => 'Not accepted', 'cancelled' => 'Cancelled',
        'draft' => 'Draft', 'changes_requested' => 'Changes requested', 'approved' => 'Approved',
        'rejected' => 'Rejected', 'suspended' => 'Suspended', 'active' => 'Active', 'open' => 'Open',
        'resolved' => 'Resolved', 'paid' => 'Paid', 'unpaid' => 'Unpaid', 'refunded' => 'Refunded',
        'ready' => 'Ready', 'resting' => 'Resting',
    ];
    $tone = match ($status) {
        'completed', 'approved', 'active', 'paid', 'resolved', 'ready' => 'good',
        'declined', 'expired', 'cancelled', 'rejected', 'suspended', 'refunded' => 'bad',
        'pending', 'changes_requested', 'draft', 'open', 'unpaid', 'resting' => 'wait',
        default => 'info',
    };
    return '<span class="badge ' . $tone . '">' . e($labels[$status] ?? ucfirst($status)) . '</span>';
}

function pager(int $page, int $total, int $per): string
{
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) return '';
    $qs = $_GET;
    $link = function (int $p) use ($qs) { $qs['page'] = $p; return '?' . http_build_query($qs); };
    $out = '<nav class="pager">';
    if ($page > 1) $out .= '<a href="' . e($link($page - 1)) . '">‹ Prev</a>';
    $out .= '<span>Page ' . $page . ' of ' . $pages . '</span>';
    if ($page < $pages) $out .= '<a href="' . e($link($page + 1)) . '">Next ›</a>';
    return $out . '</nav>';
}
