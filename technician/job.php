<?php
// One job, seen by the technician
// Address: /tech/job/ABCD2345  (the booking code is $code)

$t = require_tech(true);
$b = load_booking($code) ?? show_error(404);
if ((int)$b['technician_id'] !== (int)$t['id']) show_error(404);
if (is_post()) {
    check_csrf();
    $act = input('act');
    if ($act === 'review' && $b['status'] === 'completed') {
        if (!get_value("SELECT id FROM reviews WHERE booking_id = ? AND direction = 'tech_to_customer'", [$b['id']])) {
            run_query("INSERT INTO reviews (booking_id, direction, reviewer_id, rating, comment) VALUES (?, 'tech_to_customer', ?, ?, ?)", [$b['id'], $t['user_id'], max(1, min(5, (int)input('rating'))), mb_substr(input('comment'), 0, 500) ?: null]);
            flash('Thanks for rating the customer.');
        }
    } elseif (in_array($act, ['accepted', 'declined', 'on_the_way', 'arrived', 'in_session', 'completed', 'cancelled'], true)) {
        $note = $act === 'cancelled' ? mb_substr(input('reason', 'Cancelled by technician'), 0, 200) : ($act === 'declined' ? 'Technician declined' : '');
        $err = change_status($b, $act, 'technician', (int)$t['user_id'], $note);
        flash($err ?? ['accepted' => 'Booking accepted! The full address is now shown.', 'declined' => 'Booking declined.', 'on_the_way' => 'Customer notified that you are on the way.', 'arrived' => 'Customer notified that you arrived.', 'in_session' => 'Session started. Timer is running.', 'completed' => 'Session complete. Collect the cash payment.', 'cancelled' => 'Booking cancelled.'][$act], $err ? 'err' : 'ok');
    }
    redirect(str_contains($_SERVER['HTTP_REFERER'] ?? '', '/tech/job/') ? '/tech/job/' . $code : (in_array($act, ['accepted'], true) ? '/tech/job/' . $code : '/tech'));
}
$review = get_one("SELECT * FROM reviews WHERE booking_id = ? AND direction = 'tech_to_customer'", [$b['id']]);
$custReview = get_one("SELECT * FROM reviews WHERE booking_id = ? AND direction = 'customer_to_tech'", [$b['id']]);
$custStats = get_one("SELECT COUNT(*) n, AVG(rv.rating) r FROM bookings b2 LEFT JOIN reviews rv ON rv.booking_id = b2.id AND rv.direction = 'tech_to_customer' WHERE b2.customer_id = ? AND b2.status = 'completed'", [$b['customer_id']]);

show_header('Job ' . $code, 'tech');
$show = address_visible_to_tech($b) || $b['status'] === 'completed';
?>
<a class="back" href="/tech/jobs">← Jobs</a>
<div class="head-row"><h1><?= e($b['service_name']) ?> · <?= (int)$b['duration_min'] ?> min</h1><?= status_badge($b['status']) ?></div>
<?php if ($b['status'] === 'pending') request_card(['service' => $b['service_name']] + $b); ?>
<?php if ($b['status'] === 'in_session'): ?>
  <div class="timer card" data-timer-start="<?= strtotime($b['started_at']) ?>" data-timer-minutes="<?= (int)$b['duration_min'] ?>"><span class="muted">Session time</span><b data-timer>0:00</b><span class="small muted">of <?= (int)$b['duration_min'] ?>:00</span></div>
<?php endif; ?>
<section class="card">
  <dl class="dl">
    <dt>Customer</dt><dd><?= e(explode(' ', $b['customer_name'])[0]) ?> <span class="muted small"><?= (int)$custStats['n'] ?> completed bookings<?= $custStats['r'] ? ' · ' . number_format((float)$custStats['r'], 1) . '★ from technicians' : '' ?></span></dd>
    <dt>When</dt><dd><?= e(show_date($b['scheduled_at'], 'l, M j · g:i A')) ?></dd>
    <dt>Where</dt><dd><?php if ($show): ?><?= e($b['address']) ?><br><?php endif; ?><span class="muted"><?= e($b['district'] . ', ' . $b['province']) ?> · <?= e($b['distance_km']) ?> km</span>
      <?php if ($show && $b['status'] !== 'completed'): ?><br><a class="small" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($b['address'] . ', ' . $b['district'] . ', ' . $b['province']) ?>">Open in Google Maps</a><?php endif; ?></dd>
    <?php if ($b['notes'] && address_visible_to_tech($b)): ?><dt>Notes</dt><dd><?= e($b['notes']) ?></dd><?php endif; ?>
    <dt>Collect in cash</dt><dd><b><?= peso($b['total']) ?></b><?= $b['tip'] > 0 ? ' + ' . peso($b['tip']) . ' tip' : '' ?></dd>
    <dt>You earn</dt><dd><?= peso($b['technician_earning'] + $b['tip']) ?> <span class="muted small">(service <?= peso($b['service_price']) ?> − <?= e((float)$b['commission_rate']) ?>% commission <?= peso($b['commission']) ?> + travel <?= peso($b['travel_fee']) ?><?= $b['tip'] > 0 ? ' + tip' : '' ?>)</span></dd>
    <?php if ($b['discount'] > 0): ?><dt>Discount</dt><dd><?= peso($b['discount']) ?> <span class="muted small">paid by HaplosPH, deducted from what you owe us</span></dd><?php endif; ?>
  </dl>
  <form method="post" class="actions"><?= csrf_field() ?>
    <?php if ($b['status'] === 'accepted'): ?><button class="btn big" name="act" value="on_the_way">I'm on the way</button>
      <button class="btn ghost danger" name="act" value="cancelled" data-confirm="Cancel this confirmed booking? Frequent cancellations lead to violations.">Cancel</button>
    <?php elseif ($b['status'] === 'on_the_way'): ?><button class="btn big" name="act" value="arrived">I've arrived</button>
    <?php elseif ($b['status'] === 'arrived'): ?><button class="btn big" name="act" value="in_session">Start session</button>
    <?php elseif ($b['status'] === 'in_session'): ?><button class="btn big" name="act" value="completed" data-confirm="Mark the session as complete and confirm you collected <?= e(peso($b['total'])) ?> in cash?">Complete session</button><?php endif; ?>
  </form>
</section>
<?php if (in_array($b['status'], ['on_the_way', 'arrived', 'in_session'], true)): ?><a class="sos" href="/report?booking=<?= e($b['code']) ?>&sos=1">SOS · I need help</a><?php endif; ?>
<?php if ($b['status'] === 'completed'): ?>
  <?php if ($custReview): ?><section class="card"><h3>Customer's rating</h3><?= stars((float)$custReview['rating']) ?><?php if ($custReview['comment']): ?><p><?= e($custReview['comment']) ?></p><?php endif; ?></section><?php endif; ?>
  <?php if (!$review): ?>
    <form method="post" class="card form"><?= csrf_field() ?><input type="hidden" name="act" value="review">
      <h2>Rate the customer</h2><p class="small muted">Only HaplosPH and other technicians see this. It helps keep everyone safe.</p>
      <div class="rate"><?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="r<?= $i ?>" name="rating" value="<?= $i ?>" required><label for="r<?= $i ?>">★</label><?php endfor; ?></div>
      <label>Comment <span class="muted">(optional)</span><textarea name="comment" maxlength="500"></textarea></label>
      <button class="btn">Submit</button>
    </form>
  <?php endif; ?>
<?php endif; ?>
<?php if ($b['status'] !== 'pending') chat_box($b, (int)$t['user_id'], in_array($b['status'], ACTIVE_STATUSES, true)); ?>
<section class="card"><h3>Timeline</h3><?php show_timeline($b); ?></section>
<?php show_footer('tech');
