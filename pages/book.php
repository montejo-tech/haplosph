<?php
// Booking form
// Address: /book/5  (5 is $techId, the technician)

$u = require_login();
$t = get_one("SELECT t.*, a.lat, a.lng, a.district FROM technicians t JOIN areas a ON a.id = t.area_id JOIN users u ON u.id = t.user_id WHERE t.id = ? AND t.status = 'approved' AND u.status = 'active'", [$techId]) ?? show_error(404);
if ((int)$t['user_id'] === (int)$u['id']) show_error(403, 'You can\'t book yourself.');
$prices = tech_prices($techId);
$loc = my_location();
$errors = [];
$v = [
    'price_id' => (int)input('price_id'), 'day' => input('day', date('Y-m-d', first_bookable_time())), 'time' => input('time'),
    'area_id' => (int)input('area_id', (string)($loc['area_id'] ?? 0)), 'address' => input('address'), 'notes' => input('notes'),
];
$chosen = null;
foreach ($prices as $p) if ((int)$p['id'] === $v['price_id']) $chosen = $p;
$chosen ??= $prices[0] ?? null;
if (!$chosen) show_error(404, 'This technician has no services yet.');
$busy = busy_slots([$techId])[$techId] ?? [];
$days = bookable_days();
$dayOk = in_array($v['day'], $days, true);
if (!$dayOk) $v['day'] = $days[0];
$slots = day_slots($t, $v['day'], (int)$chosen['duration_min'], $busy);
$area = $v['area_id'] ? get_one('SELECT * FROM areas WHERE id = ? AND active = 1', [$v['area_id']]) : null;
$km = 0.0;
if ($area) {
    $useGps = $loc && $loc['area_id'] === (int)$area['id'];
    $km = distance_km($useGps ? $loc['lat'] : (float)$area['lat'], $useGps ? $loc['lng'] : (float)$area['lng'], (float)$t['lat'], (float)$t['lng']);
}
$quote = quote((float)$chosen['price'], $km, (int)$u['id']);

if (is_post() && input('confirm')) {
    check_csrf();
    $start = strtotime($v['day'] . ' ' . $v['time']);
    if ($t['availability'] !== 'ready') $errors[] = 'This technician is resting right now.';
    if (!$area) $errors[] = 'Please choose the city where the service will happen.';
    elseif ($km > 60) $errors[] = 'That address is too far from this technician (' . round($km) . ' km).';
    if (mb_strlen($v['address']) < 8) $errors[] = 'Please enter your full address (building, unit, street, landmark).';
    // Only accept a day and time that the form really offered.
    if (!$dayOk || !in_array($start, $slots, true)) $errors[] = 'That time is no longer available. Please choose another.';
    if (has_contact_info($v['notes'])) $errors[] = 'Please don\'t put phone numbers or social links in the notes. Use the in-app chat.';
    if (waiting_bookings((int)$u['id']) >= 2) $errors[] = 'You already have bookings waiting for confirmation. Please wait for them first.';
    if (!$errors) {
        db()->beginTransaction();
        // Lock the customer, so the same person can't send two bookings at once and use the discount twice.
        get_value('SELECT id FROM users WHERE id = ? FOR UPDATE', [$u['id']]);
        // Lock the technician, so two customers can't take the same time at once.
        get_value('SELECT id FROM technicians WHERE id = ? FOR UPDATE', [$techId]);
        // Check again now that nobody else can change anything.
        $newQuote = quote((float)$chosen['price'], $km, (int)$u['id']);
        if (waiting_bookings((int)$u['id']) >= 2) {
            db()->rollBack();
            $errors[] = 'You already have bookings waiting for confirmation. Please wait for them first.';
        } elseif ($newQuote['total'] != $quote['total']) {
            db()->rollBack();
            $quote = $newQuote;
            $errors[] = 'The price changed. Please check the new total, then request the booking again.';
        } elseif (!slot_fits($t, $start, (int)$chosen['duration_min'], busy_slots([$techId])[$techId] ?? [])) {
            db()->rollBack();
            $errors[] = 'Someone just booked that time. Please choose another.';
        } else {
            do { $code = new_code(8); } while (get_value('SELECT id FROM bookings WHERE code = ?', [$code]));
            run_query('INSERT INTO bookings (code, customer_id, technician_id, service_id, duration_min, scheduled_at, area_id, address, notes, distance_km, service_price, travel_fee, discount, discount_label, total, commission_rate, commission, technician_earning, payment_method, expires_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, NOW() + INTERVAL ? MINUTE)', [
                $code, $u['id'], $techId, $chosen['service_id'], $chosen['duration_min'], date('Y-m-d H:i:s', $start), $area['id'], $v['address'], $v['notes'] ?: null, round($km, 1),
                $quote['service_price'], $quote['travel_fee'], $quote['discount'], $quote['discount_label'], $quote['total'], $quote['commission_rate'], $quote['commission'], $quote['technician_earning'],
                'cash', (int)setting('accept_timeout_minutes', '15'),
            ]);
            $bid = (int)db()->lastInsertId();
            booking_event($bid, (int)$u['id'], 'created');
            db()->commit();
            notify((int)$t['user_id'], 'New booking request!', $chosen['name'] . ' · ' . date('M j g:i A', $start) . ' · ' . $area['district'] . ' · earn ' . peso($quote['technician_earning']), '/tech/job/' . $code);
            flash('Booking sent! ' . explode(' ', $t['display_name'])[0] . ' has ' . setting('accept_timeout_minutes', '15') . ' minutes to confirm.');
            redirect('/booking/' . $code);
        }
    }
}

show_header('Book ' . $t['display_name']);
?>
<a class="back" href="/t/<?= (int)$t['id'] ?>">← <?= e($t['display_name']) ?></a>
<h1>Book <?= e(explode(' ', $t['display_name'])[0]) ?></h1>
<?php foreach ($errors as $e): ?><div class="flash err"><?= e($e) ?></div><?php endforeach; ?>
<form method="post" class="form book" data-reload-on-change>
  <?= csrf_field() ?>
  <section class="card"><h2>1. Service</h2>
    <div class="options">
    <?php $last = ''; foreach ($prices as $p): ?>
      <?php if ($p['cat'] !== $last): $last = $p['cat']; ?><p class="opt-head"><?= e($p['cat']) ?></p><?php endif; ?>
      <label class="opt"><input type="radio" name="price_id" value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === (int)$chosen['id'] ? 'checked' : '' ?> data-reload>
        <span><?= e($p['name']) ?> <span class="muted"><?= (int)$p['duration_min'] ?> min</span></span><b><?= peso($p['price']) ?></b></label>
    <?php endforeach; ?>
    </div>
  </section>
  <section class="card"><h2>2. Date &amp; time</h2>
    <div class="days">
      <?php foreach ($days as $d): ?>
        <label class="day"><input type="radio" name="day" value="<?= $d ?>" <?= $v['day'] === $d ? 'checked' : '' ?> data-reload><span><?= date('D', strtotime($d)) ?><b><?= date('j', strtotime($d)) ?></b><?= date('M', strtotime($d)) ?></span></label>
      <?php endforeach; ?>
    </div>
    <?php if (!$slots): ?><p class="hint">No free times on this day. Try another day.</p><?php endif; ?>
    <div class="slots">
      <?php foreach ($slots as $s): $hm = date('H:i', $s); ?>
        <label class="slot"><input type="radio" name="time" value="<?= $hm ?>" <?= $v['time'] === $hm ? 'checked' : '' ?> required><span><?= date('g:i A', $s) ?></span></label>
      <?php endforeach; ?>
    </div>
  </section>
  <section class="card"><h2>3. Where</h2>
    <label>City / municipality<?= str_replace('<select', '<select data-reload', area_select('area_id', $v['area_id'] ?: null)) ?></label>
    <label>Full address<input name="address" value="<?= e($v['address']) ?>" maxlength="255" placeholder="Building, unit no., street, barangay, landmark"></label>
    <p class="small muted">Your technician sees only your city until they confirm. Then they see the full address and your notes.</p>
    <label>Notes for the technician <span class="muted">(optional)</span><textarea name="notes" maxlength="500" placeholder="Gate code, parking, pressure preference, allergies…"><?= e($v['notes']) ?></textarea></label>
  </section>
  <section class="card"><h2>4. Payment</h2>
    <label class="opt"><input type="radio" name="pay" value="cash" checked><span>Cash to the technician after the session</span></label>
    <label class="opt disabled"><input type="radio" disabled><span>GCash / Maya / card <span class="muted">(coming soon)</span></span></label>
    <table class="summary">
      <tr><td><?= e($chosen['name']) ?>, <?= (int)$chosen['duration_min'] ?> min</td><td class="num"><?= peso($quote['service_price']) ?></td></tr>
      <tr><td>Travel fee<?= $area ? ' (' . e(number_format($km, 1)) . ' km)' : '' ?></td><td class="num"><?= $area ? peso($quote['travel_fee']) : '—' ?></td></tr>
      <?php if ($quote['discount'] > 0): ?><tr class="good"><td><?= e($quote['discount_label']) ?></td><td class="num">−<?= peso($quote['discount']) ?></td></tr><?php endif; ?>
      <tr class="total"><td>Total</td><td class="num"><?= peso($quote['total']) ?></td></tr>
    </table>
  </section>
  <button class="btn full big" name="confirm" value="1">Request booking</button>
  <p class="small muted center">You won't pay anything until the session is done. If <?= e(explode(' ', $t['display_name'])[0]) ?> doesn't confirm in <?= (int)setting('accept_timeout_minutes', '15') ?> minutes, the request is cancelled.</p>
</form>
<?php show_footer();
