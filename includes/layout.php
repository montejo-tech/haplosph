<?php
// The top and bottom of every page: logo, menus and footer.

// Highlights the menu link of the page that is open now.
// true as the second value means the address must match exactly.
function menu_on($address, $exact = false)
{
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $is_open = $exact ? $path === $address : str_starts_with($path, $address);
    return $is_open ? ' class="on"' : '';
}

// Each page calls show_header('Title'), writes its own HTML, then calls show_footer().
// $area picks the menu: 'customer', 'tech' (technician), 'admin', or 'bare' (no menu). Use the same one in both.
// $body_class adds an extra class to <body>, for pages that need their own styles (the home page uses 'is-home').
function show_header($title, $area = 'customer', $body_class = '')
{
    $u = current_user();
    $flash = flash();
    $unread = $u ? (int)get_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']]) : 0;
    $app = config('app_name');
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> · <?= e($app) ?></title>
<link rel="icon" type="image/png" href="/assets/logo-leaf.png">
<link rel="stylesheet" href="/assets/app.css?v=21">
</head>
<body class="area-<?= e($area) ?><?= $body_class ? ' ' . e($body_class) : '' ?>">
<?php if ($area === 'admin'): ?>
<div class="admin-shell">
  <aside class="admin-side">
    <a class="brand" href="/admin"><img src="/assets/logo-leaf.png" alt=""><span><?= e($app) ?> <small>Admin</small></span></a>
    <nav>
      <a href="/admin"<?= menu_on('/admin', true) ?>>Dashboard</a>
      <a href="/admin/technicians"<?= menu_on('/admin/technician') ?>>Technicians</a>
      <a href="/admin/customers"<?= menu_on('/admin/customer') ?>>Customers</a>
      <a href="/admin/bookings"<?= menu_on('/admin/booking') ?>>Bookings</a>
      <a href="/admin/reports"<?= menu_on('/admin/reports') ?>>Reports</a>
      <a href="/admin/settlements"<?= menu_on('/admin/settlements') ?>>Settlements</a>
      <a href="/admin/services"<?= menu_on('/admin/services') ?>>Services &amp; prices</a>
      <a href="/admin/areas"<?= menu_on('/admin/areas') ?>>Service areas</a>
      <a href="/admin/settings"<?= menu_on('/admin/settings') ?>>Settings &amp; staff</a>
      <a href="/admin/log"<?= menu_on('/admin/log') ?>>Activity log</a>
    </nav>
    <div class="side-foot"><?= e($u['full_name'] ?? '') ?><br><a href="/">View site</a> · <form method="post" action="/logout" class="inline"><?= csrf_field() ?><button class="link">Log out</button></form></div>
  </aside>
  <main class="admin-main">
<?php else: ?>
<header class="topbar">
  <?php if ($body_class === 'is-login'): ?><a class="back-home" href="/" aria-label="Back to home"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg></a><?php endif; ?>
  <a class="brand" href="<?= $area === 'tech' ? '/tech' : '/' ?>"><img src="/assets/logo-leaf.png" alt=""><span><?= e($app) ?><?= $area === 'tech' ? ' <small>Technician</small>' : '' ?></span></a>
  <?php if ($area === 'customer'): ?>
  <nav class="topnav">
    <a href="/"<?= menu_on('/', true) ?>>Explore</a>
    <a href="/activity"<?= menu_on('/activity') ?>>Activity</a>
    <a href="/favorites"<?= menu_on('/favorites') ?>>Favorites</a>
    <a href="/account"<?= menu_on('/account') ?>>Account</a>
  </nav>
  <?php elseif ($area === 'tech'): ?>
  <nav class="topnav">
    <a href="/tech"<?= menu_on('/tech', true) ?>>Dashboard</a>
    <a href="/tech/jobs"<?= menu_on('/tech/job') ?>>Jobs</a>
    <a href="/tech/earnings"<?= menu_on('/tech/earnings') ?>>Earnings</a>
    <a href="/tech/profile"<?= menu_on('/tech/profile') ?>>Profile</a>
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
      <?php if ($area === 'customer'): ?><a class="host-link" href="/register?as=technician">Become a technician</a><?php endif; ?>
      <?php if ($body_class !== 'is-login'): ?><a class="chip" href="/login">Log in</a><?php endif; ?>
    <?php endif; ?>
  </div>
</header>
<main class="page">
<?php endif; ?>
<?php if ($flash): ?><div class="flash <?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div><?php endif; ?>
<?php
}

function show_footer($area = 'customer')
{
?>
<?php if ($area === 'admin'): ?>
  </main>
</div>
<?php else: ?>
</main>
<?php if ($area === 'customer'): ?>
<nav class="tabbar">
  <a href="/"<?= menu_on('/', true) ?>><svg viewBox="0 0 24 24"><path d="M4 10.5 12 4l8 6.5V20H4z"/></svg>Explore</a>
  <a href="/activity"<?= menu_on('/activity') ?>><svg viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 9h8M8 13h5"/></svg>Activity</a>
  <a href="/favorites"<?= menu_on('/favorites') ?>><svg viewBox="0 0 24 24"><path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.5-7 10-7 10z"/></svg>Favorites</a>
  <a href="/account"<?= menu_on('/account') ?>><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 4.5-5 8-5s6.5 1 8 5"/></svg>Account</a>
</nav>
<?php elseif ($area === 'tech'): ?>
<nav class="tabbar">
  <a href="/tech"<?= menu_on('/tech', true) ?>><svg viewBox="0 0 24 24"><path d="M4 10.5 12 4l8 6.5V20H4z"/></svg>Home</a>
  <a href="/tech/jobs"<?= menu_on('/tech/job') ?>><svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="15" rx="3"/><path d="M4 10h16M9 3v4M15 3v4"/></svg>Jobs</a>
  <a href="/tech/earnings"<?= menu_on('/tech/earnings') ?>><svg viewBox="0 0 24 24"><path d="M4 18h16M7 15V9M12 15V6M17 15v-4"/></svg>Earnings</a>
  <a href="/tech/profile"<?= menu_on('/tech/profile') ?>><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 20c1.5-4 4.5-5 8-5s6.5 1 8 5"/></svg>Profile</a>
</nav>
<?php endif; ?>
<footer class="foot"><span>This system is owned and operated by Montejo Technology Inc.</span><nav class="foot-links" aria-label="Footer"><a href="/terms">Terms &amp; policies</a><a href="/about">About us</a></nav></footer>
<?php endif; ?>
<script src="/assets/app.js?v=9"></script>
</body>
</html>
<?php
}

// Shows an error page and stops. Example: show_error(404);
function show_error($code, $message = '')
{
    http_response_code($code);
    $titles = [403 => 'Not allowed', 404 => 'Page not found', 419 => 'Session expired'];
    show_header('Error');
?>
    <div class="empty">
        <h1><?= e($titles[$code] ?? 'Something went wrong') ?></h1>
        <p><?= e($message ?: 'Please go back and try again.') ?></p>
        <a class="btn" href="/">Go home</a>
    </div>
<?php
    show_footer();
    exit;
}
