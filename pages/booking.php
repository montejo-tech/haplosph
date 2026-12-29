<?php
// One booking, seen by the customer
// Address: /booking/ABCD2345  (the booking code is $code)

$u = require_login();
$b = load_booking($code) ?? show_error(404);
if ((int)$b['customer_id'] !== (int)$u['id']) show_error(404);
if (is_post()) {
    check_csrf();
    $act = input('act');
    if ($act === 'cancel') {
        $err = change_status($b, 'cancelled', 'customer', (int)$u['id'], mb_substr(input('reason', 'Cancelled by customer'), 0, 200));
        flash($err ?? 'Booking cancelled.', $err ? 'err' : 'ok');
    } elseif ($act === 'review' && $b['status'] === 'completed') {
        $rating = max(1, min(5, (int)input('rating')));
        $comment = mb_substr(input('comment'), 0, 500);
        $tip = max(0, min(5000, round((float)input('tip'), 2)));
        if (get_value("SELECT id FROM reviews WHERE booking_id = ? AND direction = 'customer_to_tech'", [$b['id']])) {
            flash('You already rated this booking.', 'err');
        } else {
            run_query("INSERT INTO reviews (booking_id, direction, reviewer_id, rating, comment) VALUES (?, 'customer_to_tech', ?, ?, ?)", [$b['id'], $u['id'], $rating, $comment ?: null]);
            recompute_rating((int)$b['technician_id']);
            if ($tip > 0) {
                run_query('UPDATE bookings SET tip = ? WHERE id = ?', [$tip, $b['id']]);
                booking_event((int)$b['id'], (int)$u['id'], 'tip', peso($tip) . ' (cash)');
            }
            notify((int)$b['tech_user_id'], 'You got a ' . $rating . '-star rating', $tip > 0 ? 'Plus a ' . peso($tip) . ' tip!' : ($comment ?: ''), '/tech/job/' . $code);
            flash('Thanks for your feedback!');
        }
    }
    redirect('/booking/' . $code);
}
$review = get_one("SELECT * FROM reviews WHERE booking_id = ? AND direction = 'customer_to_tech'", [$b['id']]);
$thumb = thumbnails([(int)$b['technician_id']])[(int)$b['technician_id']] ?? null;

show_header('Booking ' . $code);
$steps = ['pending' => 0, 'accepted' => 1, 'on_the_way' => 2, 'arrived' => 3, 'in_session' => 4, 'completed' => 5];
$step = $steps[$b['status']] ?? -1;
?>
<a class="back" href="/activity">← Activity</a>
<div class="head-row"><h1><?= e($b['service_name']) ?></h1><?= status_badge($b['status']) ?></div>
<?php if ($b['status'] === 'pending'): ?>
  <div class="flash info" data-refresh="20">Waiting for <?= e($b['tech_name']) ?> to confirm · <span data-countdown="<?= strtotime($b['expires_at']) ?>"></span> left</div>
<?php elseif (in_array($b['status'], ['declined', 'expired'], true)): ?>
  <div class="flash err"><?= e($b['cancel_reason'] ?: 'This booking was not accepted.') ?> You were not charged. <a href="/technicians">Choose another technician →</a></div>
<?php elseif ($b['status'] === 'cancelled'): ?>
  <div class="flash err">Cancelled<?= $b['cancel_reason'] ? ': ' . e($b['cancel_reason']) : '' ?></div>
<?php endif; ?>
<?php if ($step >= 0): ?>
  <ol class="progress"><?php foreach (['Requested', 'Confirmed', 'On the way', 'Arrived', 'In session', 'Done'] as $i => $l): ?><li class="<?= $i <= $step ? 'done' : '' ?>"><?= $l ?></li><?php endforeach; ?></ol>
<?php endif; ?>
<div class="grid2">
  <section class="card">
    <div class="who"><img src="<?= e(file_url($thumb)) ?>" alt=""><div><b><?= e($b['tech_name']) ?></b><br><a class="small" href="/t/<?= (int)$b['technician_id'] ?>">View profile</a></div></div>
    <dl class="dl">
      <dt>When</dt><dd><?= e(show_date($b['scheduled_at'], 'l, M j · g:i A')) ?> (<?= (int)$b['duration_min'] ?> min)</dd>
      <dt>Where</dt><dd><?= e($b['address']) ?><br><span class="muted"><?= e($b['district'] . ', ' . $b['province']) ?></span></dd>
      <?php if ($b['notes']): ?><dt>Notes</dt><dd><?= e($b['notes']) ?></dd><?php endif; ?>
      <dt>Booking code</dt><dd><code><?= e($b['code']) ?></code></dd>
    </dl>
    <?php if (in_array($b['status'], ['pending', 'accepted'], true)): ?>
      <form method="post" data-confirm="Cancel this booking?"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="reason" value="Cancelled by customer"><button class="btn ghost danger">Cancel booking</button></form>
    <?php endif; ?>
  </section>
  <section class="card">
    <h3>Payment</h3>
    <table class="summary">
      <tr><td>Service</td><td class="num"><?= peso($b['service_price']) ?></td></tr>
      <tr><td>Travel fee (<?= e($b['distance_km']) ?> km)</td><td class="num"><?= peso($b['travel_fee']) ?></td></tr>
      <?php if ($b['discount'] > 0): ?><tr class="good"><td><?= e($b['discount_label']) ?></td><td class="num">−<?= peso($b['discount']) ?></td></tr><?php endif; ?>
      <?php if ($b['tip'] > 0): ?><tr><td>Tip</td><td class="num"><?= peso($b['tip']) ?></td></tr><?php endif; ?>
      <tr class="total"><td>Total</td><td class="num"><?= peso($b['total'] + $b['tip']) ?></td></tr>
    </table>
    <p class="small muted">Cash · <?= status_badge($b['payment_status']) ?></p>
  </section>
</div>
<?php if ($b['status'] === 'completed' && !$review): ?>
  <form method="post" class="card form">
    <?= csrf_field() ?><input type="hidden" name="act" value="review">
    <h2>How was your session with <?= e(explode(' ', $b['tech_name'])[0]) ?>?</h2>
    <div class="rate"><?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="r<?= $i ?>" name="rating" value="<?= $i ?>" required><label for="r<?= $i ?>" title="<?= $i ?> stars">★</label><?php endfor; ?></div>
    <label>Comment <span class="muted">(optional)</span><textarea name="comment" maxlength="500"></textarea></label>
    <label>Tip in cash <span class="muted">(optional, goes 100% to your technician)</span>
      <div class="chips-row"><?php foreach ([0, 50, 100, 200] as $tp): ?><label class="chip-radio"><input type="radio" name="tip" value="<?= $tp ?>" <?= $tp === 0 ? 'checked' : '' ?>><span><?= $tp ? peso($tp) : 'No tip' ?></span></label><?php endforeach; ?></div></label>
    <button class="btn">Submit rating</button>
  </form>
<?php elseif ($review): ?>
  <section class="card"><h3>Your rating</h3><?= stars((float)$review['rating']) ?><?php if ($review['comment']): ?><p><?= e($review['comment']) ?></p><?php endif; ?></section>
<?php endif; ?>
<?php if (in_array($b['status'], ['in_session', 'arrived', 'on_the_way'], true)): ?>
  <a class="sos" href="/report?booking=<?= e($b['code']) ?>&sos=1">SOS · I need help</a>
<?php endif; ?>
<?php chat_box($b, (int)$u['id'], in_array($b['status'], ACTIVE_STATUSES, true) && $b['status'] !== 'pending'); ?>
<section class="card"><h3>Timeline</h3><?php show_timeline($b); ?></section>
<?php show_footer();
