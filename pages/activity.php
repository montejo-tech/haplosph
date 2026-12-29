<?php
// The customer's own bookings
// Address: /activity

$u = require_login();
$tab = input('tab', 'upcoming');
$cond = $tab === 'past' ? "b.status NOT IN ('pending','accepted','on_the_way','arrived','in_session')" : "b.status IN ('pending','accepted','on_the_way','arrived','in_session')";
$list = get_all("SELECT b.*, s.name service, t.display_name tech FROM bookings b JOIN services s ON s.id = b.service_id JOIN technicians t ON t.id = b.technician_id
              WHERE b.customer_id = ? AND $cond ORDER BY b.scheduled_at " . ($tab === 'past' ? 'DESC' : 'ASC') . ' LIMIT 100', [$u['id']]);

show_header('Activity');
?>
<div class="head-row"><h1>Activity history</h1><a class="chip" href="/report">Report a problem</a></div>
<nav class="tabs"><a href="?tab=upcoming"<?= $tab !== 'past' ? ' class="on"' : '' ?>>Upcoming</a><a href="?tab=past"<?= $tab === 'past' ? ' class="on"' : '' ?>>Past</a></nav>
<?php if (!$list): ?><div class="empty"><p>You don't have any <?= $tab === 'past' ? 'past' : 'upcoming' ?> bookings.</p><a class="btn" href="/">Book a service</a></div><?php endif; ?>
<div class="stack">
<?php foreach ($list as $b): ?>
  <a class="card booking-row" href="/booking/<?= e($b['code']) ?>">
    <div><b><?= e($b['service']) ?></b> with <?= e($b['tech']) ?><br><span class="muted small"><?= e(show_date($b['scheduled_at'], 'D, M j · g:i A')) ?> · <?= (int)$b['duration_min'] ?> min</span></div>
    <div class="right"><?= status_badge($b['status']) ?><br><b><?= peso($b['total'] + $b['tip']) ?></b></div>
  </a>
<?php endforeach; ?>
</div>
<?php show_footer();
