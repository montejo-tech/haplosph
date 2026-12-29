<?php
// One booking, seen by an admin
// Address: /admin/booking/ABCD2345  (the booking code is $code)

$admin = require_admin();
$b = load_booking($code) ?? show_error(404);
if (is_post()) {
    check_csrf();
    $act = input('act');
    $note = mb_substr(input('note'), 0, 500);
    if ($act === 'cancel') {
        $err = change_status($b, 'cancelled', 'admin', (int)$admin['id'], $note ?: 'Cancelled by HaplosPH support');
        if (!$err) admin_log('booking.cancel', "booking:$code", $note);
        flash($err ?? 'Booking cancelled. Both sides were notified.', $err ? 'err' : 'ok');
    } elseif ($act === 'complete') {
        $err = change_status($b, 'completed', 'admin', (int)$admin['id'], $note ?: 'Completed by admin');
        if (!$err) admin_log('booking.complete', "booking:$code", $note);
        flash($err ?? 'Marked completed.', $err ? 'err' : 'ok');
    } elseif ($act === 'note' && $note !== '') {
        booking_event((int)$b['id'], (int)$admin['id'], 'note', $note);
        admin_log('booking.note', "booking:$code", $note);
        flash('Note added to the timeline.');
    } elseif ($act === 'paid' && $b['payment_status'] === 'unpaid') {
        run_query("UPDATE bookings SET payment_status = 'paid' WHERE id = ?", [$b['id']]);
        booking_event((int)$b['id'], (int)$admin['id'], 'paid', $note);
        admin_log('booking.paid', "booking:$code", $note);
        flash('Marked as paid.');
    }
    redirect('/admin/booking/' . $code);
}
$msgs = get_all('SELECT m.*, u.full_name FROM messages m JOIN users u ON u.id = m.sender_id WHERE m.booking_id = ? ORDER BY m.id', [$b['id']]);
$reviews = get_all('SELECT * FROM reviews WHERE booking_id = ?', [$b['id']]);

show_header('Booking ' . $code, 'admin');
?>
<a class="back" href="/admin/bookings">← Bookings</a>
<div class="head-row"><h1>Booking <code><?= e($b['code']) ?></code></h1><?= status_badge($b['status']) ?></div>
<div class="grid2">
  <section class="card"><h2>Details</h2>
    <dl class="dl">
      <dt>Service</dt><dd><?= e($b['service_name']) ?>, <?= (int)$b['duration_min'] ?> min</dd>
      <dt>When</dt><dd><?= e(show_date($b['scheduled_at'], 'l, M j, Y g:i A')) ?></dd>
      <dt>Customer</dt><dd><a href="/admin/customer/<?= (int)$b['customer_id'] ?>"><?= e($b['customer_name']) ?></a> · <?= e($b['customer_phone']) ?></dd>
      <dt>Technician</dt><dd><a href="/admin/technician/<?= (int)$b['technician_id'] ?>"><?= e($b['tech_name']) ?></a></dd>
      <dt>Address</dt><dd><?= e($b['address']) ?>, <?= e($b['district'] . ', ' . $b['province']) ?> · <?= e($b['distance_km']) ?> km</dd>
      <?php if ($b['notes']): ?><dt>Notes</dt><dd><?= e($b['notes']) ?></dd><?php endif; ?>
      <?php if ($b['cancel_reason']): ?><dt>Cancel reason</dt><dd><?= e($b['cancel_reason']) ?> (<?= e($b['cancelled_by']) ?>)</dd><?php endif; ?>
    </dl>
  </section>
  <section class="card"><h2>Money</h2>
    <table class="summary">
      <tr><td>Service price</td><td class="num"><?= peso($b['service_price']) ?></td></tr>
      <tr><td>Travel fee</td><td class="num"><?= peso($b['travel_fee']) ?></td></tr>
      <tr><td>Discount (HaplosPH-funded)</td><td class="num">−<?= peso($b['discount']) ?></td></tr>
      <tr class="total"><td>Customer pays</td><td class="num"><?= peso($b['total']) ?></td></tr>
      <tr><td>Tip</td><td class="num"><?= peso($b['tip']) ?></td></tr>
      <tr><td>Commission (<?= e((float)$b['commission_rate']) ?>%)</td><td class="num"><?= peso($b['commission']) ?></td></tr>
      <tr><td>Technician earns</td><td class="num"><?= peso($b['technician_earning'] + $b['tip']) ?></td></tr>
      <tr><td>HaplosPH net</td><td class="num"><?= peso($b['commission'] - $b['discount']) ?></td></tr>
    </table>
    <p><?= e(ucfirst($b['payment_method'])) ?> · <?= status_badge($b['payment_status']) ?> <?= $b['payout_id'] ? '· settled #' . (int)$b['payout_id'] : '' ?></p>
    <form method="post" class="form"><?= csrf_field() ?>
      <label>Note<input name="note" maxlength="500" placeholder="Reason or note for the timeline"></label>
      <p class="small muted">If you cancel, the customer and technician see this note. For everything else, only admins see it.</p>
      <div class="row wrap">
        <button class="btn ghost" name="act" value="note">Add note</button>
        <?php if (isset(TRANSITIONS[$b['status']]['cancelled'])): ?><button class="btn ghost danger" name="act" value="cancel" data-confirm="Cancel this booking and notify both sides?">Cancel booking</button><?php endif; ?>
        <?php if ($b['status'] === 'in_session'): ?><button class="btn ghost" name="act" value="complete">Mark completed</button><?php endif; ?>
        <?php if ($b['payment_status'] === 'unpaid' && $b['status'] === 'completed'): ?><button class="btn ghost" name="act" value="paid">Mark paid</button><?php endif; ?>
      </div>
    </form>
  </section>
</div>
<div class="grid2">
  <section class="card"><h2>Timeline</h2><?php show_timeline($b, true); ?></section>
  <section class="card"><h2>Chat (read only)</h2>
    <?php if (!$msgs): ?><p class="muted small">No messages.</p><?php endif; ?>
    <div class="chat-log static"><?php foreach ($msgs as $m): ?><div class="msg<?= (int)$m['sender_id'] === (int)$b['tech_user_id'] ? ' theirs' : ' mine' ?>"><b><?= e((int)$m['sender_id'] === (int)$b['tech_user_id'] ? $b['tech_name'] : $m['full_name']) ?></b><?= e($m['body']) ?><small><?= e(show_date($m['created_at'], 'M j g:i A')) ?></small></div><?php endforeach; ?></div>
    <?php foreach ($reviews as $r): ?><p><b><?= $r['direction'] === 'customer_to_tech' ? 'Customer rated technician' : 'Technician rated customer' ?>:</b> <?= stars((float)$r['rating']) ?> <?= e($r['comment']) ?></p><?php endforeach; ?>
  </section>
</div>
<?php show_footer('admin');
