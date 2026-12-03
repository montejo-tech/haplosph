<?php
declare(strict_types=1);

/**
 * Renders a full page. $area: 'customer' | 'tech' | 'admin' | 'bare'.
 */
function render(string $title, callable $body, string $area = 'customer', array $opts = []): void
{
    $u = current_user();
    $flash = flash();
    $unread = $u ? (int)val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']]) : 0;
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $active = fn(string $prefix, bool $exact = false) => ($exact ? $path === $prefix : str_starts_with($path, $prefix)) ? ' class="on"' : '';
    $app = config('app_name');
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf" content="<?= h(csrf_token()) ?>">
<title><?= h($title) ?> · <?= h($app) ?></title>
<link rel="icon" href="/assets/logo.svg">
<link rel="stylesheet" href="/assets/app.css?v=2">
</head>
<body class="area-<?= h($area) ?>">
<?php if ($area === 'admin'): ?>
<div class="admin-shell">
  <aside class="admin-side">
    <a class="brand" href="/admin"><img src="/assets/logo.svg" alt=""><span><?= h($app) ?> <small>Admin</small></span></a>
    <nav>
      <a href="/admin"<?= $active('/admin', true) ?>>Dashboard</a>
      <a href="/admin/technicians"<?= $active('/admin/technician') ?>>Technicians</a>
      <a href="/admin/customers"<?= $active('/admin/customer') ?>>Customers</a>
      <a href="/admin/bookings"<?= $active('/admin/booking') ?>>Bookings</a>
      <a href="/admin/reports"<?= $active('/admin/reports') ?>>Reports</a>
      <a href="/admin/settlements"<?= $active('/admin/settlements') ?>>Settlements</a>
      <a href="/admin/services"<?= $active('/admin/services') ?>>Services &amp; prices</a>
      <a href="/admin/areas"<?= $active('/admin/areas') ?>>Service areas</a>
      <a href="/admin/settings"<?= $active('/admin/settings') ?>>Settings &amp; staff</a>
      <a href="/admin/log"<?= $active('/admin/log') ?>>Activity log</a>
    </nav>
    <div class="side-foot"><?= h($u['full_name'] ?? '') ?><br><a href="/">View site</a> · <form method="post" action="/logout" class="inline"><?= csrf_field() ?><button class="link">Log out</button></form></div>
  </aside>
  <main class="admin-main">
<?php else: ?>
<header class="topbar">
  <a class="brand" href="<?= $area === 'tech' ? '/tech' : '/' ?>"><img src="/assets/logo.svg" alt=""><span><?= h($app) ?><?= $area === 'tech' ? ' <small>Technician</small>' : '' ?></span></a>
  <?php if ($area === 'customer'): ?>
  <nav class="topnav">
    <a href="/"<?= $active('/', true) ?>>Explore</a>
    <a href="/activity"<?= $active('/activity') ?>>Activity</a>
    <a href="/favorites"<?= $active('/favorites') ?>>Favorites</a>
    <a href="/account"<?= $active('/account') ?>>Account</a>
  </nav>
  <?php elseif ($area === 'tech'): ?>
  <nav class="topnav">
    <a href="/tech"<?= $active('/tech', true) ?>>Dashboard</a>
    <a href="/tech/jobs"<?= $active('/tech/job') ?>>Jobs</a>
    <a href="/tech/earnings"<?= $active('/tech/earnings') ?>>Earnings</a>
    <a href="/tech/profile"<?= $active('/tech/profile') ?>>Profile</a>
  </nav>
  <?php endif; ?>
  <div class="top-actions">
    <?php if ($u): ?>
      <a class="bell" href="/notifications" title="Notifications" aria-label="Notifications<?= $unread ? ", $unread unread" : '' ?>">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>
        <?php if ($unread): ?><span class="dot" data-unread><?= $unread ?></span><?php endif; ?>
      </a>
      <?php if ($u['role'] === 'admin'): ?><a class="chip" href="/admin">Admin</a><?php endif; ?>
    <?php else: ?>
      <a class="chip" href="/login">Log in</a>
    <?php endif; ?>
  </div>
</header>
<main class="page<?= !empty($opts['wide']) ? ' wide' : '' ?>">
<?php endif; ?>
<?php if ($flash): ?><div class="flash <?= h($flash['type']) ?>" role="status"><?= h($flash['msg']) ?></div><?php endif; ?>
<?php $body(); ?>
<?php if ($area === 'admin'): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php if ($area === 'customer'): ?>
<nav class="tabbar">
  <a href="/"<?= $active('/', true) ?>><svg viewBox="0 0 24 24"><path d="M4 10.5 12 4l8 6.5V20H4z"/></svg>Explore</a>
  <a href="/activity"<?= $active('/activity') ?>><svg viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 9h8M8 13h5"/></svg>Activity</a>
  <a href="/favorites"<?= $active('/favorites') ?>><svg viewBox="0 0 24 24"><path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.5-7 10-7 10z"/></svg>Favorites</a>
  <a href="/account"<?= $active('/account') ?>><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 4.5-5 8-5s6.5 1 8 5"/></svg>Account</a>
</nav>
<?php elseif ($area === 'tech'): ?>
<nav class="tabbar">
  <a href="/tech"<?= $active('/tech', true) ?>><svg viewBox="0 0 24 24"><path d="M4 10.5 12 4l8 6.5V20H4z"/></svg>Home</a>
  <a href="/tech/jobs"<?= $active('/tech/job') ?>><svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="15" rx="3"/><path d="M4 10h16M9 3v4M15 3v4"/></svg>Jobs</a>
  <a href="/tech/earnings"<?= $active('/tech/earnings') ?>><svg viewBox="0 0 24 24"><path d="M4 18h16M7 15V9M12 15V6M17 15v-4"/></svg>Earnings</a>
  <a href="/tech/profile"<?= $active('/tech/profile') ?>><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 4.5-5 8-5s6.5 1 8 5"/></svg>Profile</a>
</nav>
<?php endif; ?>
<footer class="foot">This system is owned and operated by Montejo Technology Inc. · <a href="/terms">Terms &amp; policies</a> · <a href="/about">About us</a></footer>
<?php endif; ?>
<script src="/assets/app.js?v=2"></script>
</body>
</html>
<?php
}

/** plural(1, 'job') = "1 job", plural(3, 'job') = "3 jobs" */
function plural(int $n, string $word): string
{
    return $n . ' ' . $word . ($n === 1 ? '' : 's');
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
    return '<span class="badge ' . $tone . '">' . h($labels[$status] ?? ucfirst($status)) . '</span>';
}

function pager(int $page, int $total, int $per): string
{
    $pages = (int)ceil($total / $per);
    if ($pages <= 1) return '';
    $qs = $_GET;
    $link = function (int $p) use ($qs) { $qs['page'] = $p; return '?' . http_build_query($qs); };
    $out = '<nav class="pager">';
    if ($page > 1) $out .= '<a href="' . h($link($page - 1)) . '">‹ Prev</a>';
    $out .= '<span>Page ' . $page . ' of ' . $pages . '</span>';
    if ($page < $pages) $out .= '<a href="' . h($link($page + 1)) . '">Next ›</a>';
    return $out . '</nav>';
}
