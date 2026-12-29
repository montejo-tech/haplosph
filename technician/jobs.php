<?php
// List of jobs
// Address: /tech/jobs

$t = require_tech(true);
$tab = input('tab', 'active');
$cond = match ($tab) {
    'done' => "b.status = 'completed'",
    'other' => "b.status IN ('declined','expired','cancelled')",
    default => "b.status IN ('pending','accepted','on_the_way','arrived','in_session')",
};
$list = get_all("SELECT b.*, s.name service, a.district FROM bookings b JOIN services s ON s.id = b.service_id JOIN areas a ON a.id = b.area_id WHERE b.technician_id = ? AND $cond ORDER BY b.scheduled_at " . ($tab === 'active' ? 'ASC' : 'DESC') . ' LIMIT 200', [$t['id']]);

show_header('Jobs', 'tech');
?>
<h1>Jobs</h1>
<nav class="tabs"><?php foreach (['active' => 'Active', 'done' => 'Completed', 'other' => 'Cancelled / missed'] as $k => $l): ?><a href="?tab=<?= $k ?>"<?= $tab === $k ? ' class="on"' : '' ?>><?= $l ?></a><?php endforeach; ?></nav>
<?php if (!$list): ?><div class="empty"><p>Nothing here yet.</p></div><?php endif; ?>
<div class="stack"><?php foreach ($list as $b): ?>
  <a class="card booking-row" href="/tech/job/<?= e($b['code']) ?>"><div><b><?= e($b['service']) ?></b> · <?= (int)$b['duration_min'] ?> min<br><span class="muted small"><?= e(show_date($b['scheduled_at'], 'D, M j · g:i A')) ?> · <?= e($b['district']) ?> · <?= e($b['code']) ?></span></div><div class="right"><?= status_badge($b['status']) ?><br><b><?= peso($b['technician_earning'] + $b['tip']) ?></b></div></a>
<?php endforeach; ?></div>
<?php show_footer('tech');
