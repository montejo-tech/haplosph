<?php
// Technician home: new requests and upcoming jobs
// Address: /tech

$t = require_tech();
if ($t['status'] !== 'approved') redirect('/tech/profile');
if (is_post()) {
    check_csrf();
    if (input('act') === 'availability') {
        $to = input('to') === 'ready' ? 'ready' : 'resting';
        run_query('UPDATE technicians SET availability = ?, missed_in_row = 0 WHERE id = ?', [$to, $t['id']]);
        flash($to === 'ready' ? 'You are Ready. New requests will ring here.' : 'You are Resting. You won\'t get new requests.');
    }
    redirect('/tech');
}
$pending = get_all("SELECT b.*, s.name service, a.district FROM bookings b JOIN services s ON s.id = b.service_id JOIN areas a ON a.id = b.area_id WHERE b.technician_id = ? AND b.status = 'pending' ORDER BY b.created_at", [$t['id']]);
$upcoming = get_all("SELECT b.*, s.name service, a.district FROM bookings b JOIN services s ON s.id = b.service_id JOIN areas a ON a.id = b.area_id WHERE b.technician_id = ? AND b.status IN ('accepted','on_the_way','arrived','in_session') ORDER BY b.scheduled_at", [$t['id']]);
$week = get_one("SELECT COUNT(*) n, COALESCE(SUM(technician_earning + tip), 0) earned FROM bookings WHERE technician_id = ? AND status = 'completed' AND completed_at >= CURDATE() - INTERVAL WEEKDAY(CURDATE()) DAY", [$t['id']]);
$month = get_one("SELECT COUNT(*) n, COALESCE(SUM(technician_earning + tip), 0) earned FROM bookings WHERE technician_id = ? AND status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')", [$t['id']]);

show_header('Dashboard', 'tech');
?>
<section class="hello">
  <div><p class="muted">Hello,</p><h1><?= e($t['display_name']) ?></h1></div>
  <form method="post" class="avail"><?= csrf_field() ?><input type="hidden" name="act" value="availability">
    <button name="to" value="<?= $t['availability'] === 'ready' ? 'resting' : 'ready' ?>" class="switch <?= $t['availability'] ?>" aria-pressed="<?= $t['availability'] === 'ready' ? 'true' : 'false' ?>"><span></span><?= $t['availability'] === 'ready' ? 'Ready' : 'Resting' ?></button>
  </form>
</section>
<div class="stats">
  <div class="stat"><span>This week</span><b><?= peso($week['earned']) ?></b><small><?= plural((int)$week['n'], 'job') ?></small></div>
  <div class="stat"><span>This month</span><b><?= peso($month['earned']) ?></b><small><?= plural((int)$month['n'], 'job') ?></small></div>
  <div class="stat"><span>Rating</span><b><?= $t['rating_count'] ? number_format((float)$t['rating_avg'], 1) . ' ★' : 'New' ?></b><small><?= plural((int)$t['rating_count'], 'review') ?></small></div>
</div>
<h2>New requests</h2>
<div data-requests="<?= count($pending) ?>" data-refresh="15">
<?php if (!$pending): ?><p class="muted"><?= $t['availability'] === 'ready' ? 'No requests right now. Keep this page open, it rings when one arrives.' : 'You are Resting. Switch to Ready to get requests.' ?></p><?php endif; ?>
<?php foreach ($pending as $b) request_card($b); ?>
</div>
<h2>Upcoming jobs</h2>
<?php if (!$upcoming): ?><p class="muted">No upcoming jobs.</p><?php endif; ?>
<div class="stack"><?php foreach ($upcoming as $b): ?>
  <a class="card booking-row" href="/tech/job/<?= e($b['code']) ?>"><div><b><?= e($b['service']) ?></b> · <?= (int)$b['duration_min'] ?> min<br><span class="muted small"><?= e(show_date($b['scheduled_at'], 'D, M j · g:i A')) ?> · <?= e($b['district']) ?></span></div><div class="right"><?= status_badge($b['status']) ?><br><b><?= peso($b['technician_earning']) ?></b></div></a>
<?php endforeach; ?></div>
<?php show_footer('tech');
