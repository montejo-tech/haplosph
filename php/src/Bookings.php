<?php
declare(strict_types=1);

const ACTIVE_STATUSES = ['pending', 'accepted', 'on_the_way', 'arrived', 'in_session'];

const DURATIONS = [30, 60, 90, 120];

/** Who may move a booking from one status to another. */
const TRANSITIONS = [
    'pending'    => ['accepted' => ['technician'], 'declined' => ['technician'], 'cancelled' => ['customer', 'admin'], 'expired' => ['system']],
    'accepted'   => ['on_the_way' => ['technician'], 'cancelled' => ['customer', 'technician', 'admin']],
    'on_the_way' => ['arrived' => ['technician'], 'cancelled' => ['admin']],
    'arrived'    => ['in_session' => ['technician'], 'cancelled' => ['admin']],
    'in_session' => ['completed' => ['technician', 'admin']],
];

const STATUS_TIME_COLUMN = [
    'accepted' => 'accepted_at', 'on_the_way' => 'on_the_way_at', 'arrived' => 'arrived_at',
    'in_session' => 'started_at', 'completed' => 'completed_at', 'cancelled' => 'cancelled_at',
    'declined' => 'cancelled_at', 'expired' => 'cancelled_at',
];

function booking_event(int $bookingId, ?int $actorId, string $event, string $note = ''): void
{
    q('INSERT INTO booking_events (booking_id, actor_id, event, note) VALUES (?,?,?,?)', [$bookingId, $actorId, $event, $note ?: null]);
}

/**
 * Expires pending bookings nobody accepted in time. Runs at the start of every request (cheap: one indexed query).
 * A technician who misses several requests in a row is switched to Resting.
 */
function expire_stale_bookings(): void
{
    $stale = rows("SELECT b.id, b.code, b.customer_id, b.technician_id, t.user_id AS tech_user FROM bookings b JOIN technicians t ON t.id = b.technician_id
                   WHERE b.status = 'pending' AND b.expires_at < NOW() LIMIT 50");
    if (!$stale) return;
    $limit = (int)setting('auto_resting_after_missed', '3');
    foreach ($stale as $b) {
        $n = q("UPDATE bookings SET status='expired', cancelled_by='system', cancelled_at=NOW(), cancel_reason='Technician did not respond in time' WHERE id=? AND status='pending'", [$b['id']])->rowCount();
        if (!$n) continue;
        booking_event((int)$b['id'], null, 'expired', 'No response from technician');
        notify((int)$b['customer_id'], 'Booking not accepted', 'The technician did not respond in time. You were not charged. Please choose another technician.', '/booking/' . $b['code']);
        q('UPDATE technicians SET missed_in_row = missed_in_row + 1 WHERE id = ?', [$b['technician_id']]);
        if ($limit > 0 && (int)val('SELECT missed_in_row FROM technicians WHERE id = ?', [$b['technician_id']]) >= $limit) {
            q("UPDATE technicians SET availability='resting', missed_in_row=0 WHERE id=?", [$b['technician_id']]);
            notify((int)$b['tech_user'], 'You were set to Resting', "You missed $limit booking requests in a row, so we paused new requests. Switch back to Ready when you can take jobs.", '/tech');
        }
    }
}

/** First approved gallery photo per technician id. */
function thumbnails(array $techIds): array
{
    if (!$techIds) return [];
    $in = implode(',', array_fill(0, count($techIds), '?'));
    $out = [];
    foreach (rows("SELECT * FROM technician_files WHERE kind='gallery' AND status='approved' AND technician_id IN ($in) ORDER BY sort_order, id", array_values($techIds)) as $f) {
        $out[(int)$f['technician_id']] ??= $f;
    }
    return $out;
}

/** Active bookings per technician for the next 8 days: [techId => [[start,end],...]] */
function busy_slots(array $techIds, int $excludeBookingId = 0): array
{
    if (!$techIds) return [];
    $in = implode(',', array_fill(0, count($techIds), '?'));
    $out = [];
    $sql = "SELECT technician_id, scheduled_at, duration_min FROM bookings WHERE technician_id IN ($in) AND id <> ? AND status IN ('pending','accepted','on_the_way','arrived','in_session') AND scheduled_at < NOW() + INTERVAL 8 DAY AND scheduled_at + INTERVAL duration_min MINUTE > NOW()";
    foreach (rows($sql, [...array_values($techIds), $excludeBookingId]) as $b) {
        $s = strtotime($b['scheduled_at']);
        // 60 min travel buffer after each job
        $out[(int)$b['technician_id']][] = [$s, $s + ((int)$b['duration_min'] + 60) * 60];
    }
    return $out;
}

/** True if [start, start+duration] fits the technician's working hours and clashes with nothing. */
function slot_fits(array $tech, int $start, int $durationMin, array $busy): bool
{
    $end = $start + $durationMin * 60;
    $days = array_map('intval', explode(',', $tech['work_days']));
    if (!in_array((int)date('N', $start), $days, true)) return false;
    $day = date('Y-m-d', $start);
    $open = strtotime("$day {$tech['work_start']}");
    $close = strtotime("$day {$tech['work_end']}");
    if ($close <= $open) $close += 86400; // shift past midnight
    if ($start < $open || $end > $close) return false;
    foreach ($busy as [$bs, $be]) {
        if ($start < $be && $end + 3600 > $bs) return false; // keep 60 min before the next job too
    }
    return true;
}

function first_bookable_time(): int
{
    $t = time() + (int)setting('min_booking_lead_minutes', '30') * 60;
    return (int)(ceil($t / 1800) * 1800); // round up to :00 or :30
}

/** Earliest start for a 60-minute job in the next 7 days, or null. */
function earliest_slot(array $tech, array $busy, int $durationMin = 60): ?int
{
    $t = first_bookable_time();
    $limit = $t + 7 * 86400;
    for (; $t < $limit; $t += 1800) {
        if (slot_fits($tech, $t, $durationMin, $busy)) return $t;
    }
    return null;
}

/** All free start times for one day (for the booking form). */
function day_slots(array $tech, string $day, int $durationMin, array $busy): array
{
    $out = [];
    $from = max(first_bookable_time(), strtotime("$day 00:00"));
    $to = strtotime("$day 23:59");
    for ($t = (int)(ceil($from / 1800) * 1800); $t <= $to; $t += 1800) {
        if (slot_fits($tech, $t, $durationMin, $busy)) $out[] = $t;
    }
    return $out;
}

function travel_fee(float $km): float
{
    $fee = (float)setting('travel_base_fee', '50') + max(0, $km - 2) * (float)setting('travel_fee_per_km', '15');
    return round($fee / 10) * 10;
}

/** Price breakdown for one booking. */
function quote(float $servicePrice, float $km, int $customerId): array
{
    $hasHistory = (int)val("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND status IN ('accepted','on_the_way','arrived','in_session','completed')", [$customerId]) > 0;
    $discount = $hasHistory ? 0.0 : min((float)setting('first_booking_discount', '0'), $servicePrice);
    $travel = travel_fee($km);
    $rate = (float)setting('commission_rate', '20');
    $commission = round($servicePrice * $rate / 100, 2);
    return [
        'service_price' => $servicePrice,
        'travel_fee' => $travel,
        'discount' => $discount,
        'discount_label' => $discount > 0 ? 'First booking discount' : null,
        'total' => $servicePrice + $travel - $discount,
        'commission_rate' => $rate,
        'commission' => $commission,
        // The platform pays for the discount; the technician keeps service minus commission, plus travel.
        'technician_earning' => $servicePrice - $commission + $travel,
    ];
}

/**
 * Moves a booking to a new status if $role is allowed to. Returns an error message or null on success.
 */
function transition(array $b, string $to, string $role, ?int $actorId, string $note = ''): ?string
{
    $allowed = TRANSITIONS[$b['status']][$to] ?? [];
    if (!in_array($role, $allowed, true)) {
        return 'This booking can no longer be changed that way.';
    }
    $sets = ['status = ?'];
    $params = [$to];
    if ($col = STATUS_TIME_COLUMN[$to] ?? null) $sets[] = "$col = NOW()";
    if (in_array($to, ['cancelled', 'declined'], true)) {
        $sets[] = 'cancelled_by = ?';
        $params[] = $role;
        $sets[] = 'cancel_reason = ?';
        $params[] = $note ?: null;
    }
    if ($to === 'completed' && $b['payment_method'] === 'cash') $sets[] = "payment_status = 'paid'";
    $params[] = $b['id'];
    $params[] = $b['status'];
    $n = q('UPDATE bookings SET ' . implode(', ', $sets) . ' WHERE id = ? AND status = ?', $params)->rowCount();
    if (!$n) return 'Someone else changed this booking just now. Please reload.';

    booking_event((int)$b['id'], $actorId, $to, $note);
    $techUser = (int)val('SELECT user_id FROM technicians WHERE id = ?', [$b['technician_id']]);
    $tname = (string)val('SELECT display_name FROM technicians WHERE id = ?', [$b['technician_id']]);
    $link = '/booking/' . $b['code'];
    $tlink = '/tech/job/' . $b['code'];
    switch ($to) {
        case 'accepted':
            q('UPDATE technicians SET missed_in_row = 0 WHERE id = ?', [$b['technician_id']]);
            notify((int)$b['customer_id'], "$tname confirmed your booking", fmt_dt($b['scheduled_at']), $link);
            break;
        case 'declined':
            notify((int)$b['customer_id'], 'Booking declined', "$tname can't take this booking. You were not charged. Please choose another technician.", $link);
            break;
        case 'on_the_way':
            notify((int)$b['customer_id'], "$tname is on the way", 'Get ready for your session.', $link);
            break;
        case 'arrived':
            notify((int)$b['customer_id'], "$tname has arrived", '', $link);
            break;
        case 'completed':
            q('UPDATE technicians SET orders_count = orders_count + 1 WHERE id = ?', [$b['technician_id']]);
            notify((int)$b['customer_id'], "How was your session with $tname?", 'Leave a rating and an optional tip.', $link);
            break;
        case 'cancelled':
            if ($role !== 'customer') notify((int)$b['customer_id'], 'Booking cancelled', $note ?: 'Your booking was cancelled.', $link);
            if ($role !== 'technician') notify($techUser, 'Booking cancelled', 'Booking ' . $b['code'] . ' was cancelled' . ($note ? ": $note" : '.'), $tlink);
            break;
    }
    return null;
}

function recompute_rating(int $techId): void
{
    $r = row("SELECT AVG(rv.rating) a, COUNT(*) c FROM reviews rv JOIN bookings b ON b.id = rv.booking_id
              WHERE b.technician_id = ? AND rv.direction = 'customer_to_tech' AND rv.hidden = 0", [$techId]);
    q('UPDATE technicians SET rating_avg = ?, rating_count = ? WHERE id = ?', [round((float)$r['a'], 2), (int)$r['c'], $techId]);
}

function load_booking(string $code): ?array
{
    return row("SELECT b.*, s.name AS service_name, t.display_name AS tech_name, t.user_id AS tech_user_id, t.gender AS tech_gender,
                       u.full_name AS customer_name, u.phone AS customer_phone, a.district, a.province
                FROM bookings b JOIN services s ON s.id = b.service_id JOIN technicians t ON t.id = b.technician_id
                JOIN users u ON u.id = b.customer_id JOIN areas a ON a.id = b.area_id WHERE b.code = ?", [$code]);
}

/** Address detail is shown to the technician only once the booking is confirmed. */
function address_visible_to_tech(array $b): bool
{
    return in_array($b['status'], ['accepted', 'on_the_way', 'arrived', 'in_session'], true);
}

/** Settlement for one completed booking from the technician's side: positive = HaplosPH pays the technician. */
function settlement_amount(array $b): float
{
    if ($b['payment_method'] === 'cash') {
        // Technician collected the total + tip in cash; they owe HaplosPH the commission minus the discount HaplosPH funded.
        return -((float)$b['commission'] - (float)$b['discount']);
    }
    return (float)$b['technician_earning'] + (float)$b['tip'];
}

/** Booking chat block shared by customer and technician pages. */
function chat_box(array $b, int $meId, bool $open): void
{ ?>
    <section class="card chat" data-chat="<?= h($b['code']) ?>" data-me="<?= $meId ?>">
      <h3>Messages</h3>
      <p class="muted small">Keep all contact inside HaplosPH. Phone numbers and social links are hidden for everyone's safety.</p>
      <div class="chat-log" aria-live="polite"><p class="muted small">Loading…</p></div>
      <?php if ($open): ?>
      <form class="chat-form" method="post" action="/booking/<?= h($b['code']) ?>/messages">
        <?= csrf_field() ?>
        <input name="body" maxlength="1000" placeholder="Write a message…" autocomplete="off" required>
        <button class="btn">Send</button>
      </form>
      <?php else: ?><p class="muted small">Chat is closed for this booking.</p><?php endif; ?>
    </section>
<?php }

/** JSON chat endpoint: GET returns messages, POST adds one. Both sides of the booking (and admins) may use it. */
function chat_endpoint(string $code): never
{
    $u = require_login();
    $b = load_booking($code) ?? json_out(['error' => 'not found'], 404);
    $isParty = in_array((int)$u['id'], [(int)$b['customer_id'], (int)$b['tech_user_id']], true);
    if (!$isParty && $u['role'] !== 'admin') json_out(['error' => 'forbidden'], 403);
    if (is_post()) {
        check_csrf();
        if (!$isParty) json_out(['error' => 'Admins can read but not post here.'], 403);
        if (!in_array($b['status'], ACTIVE_STATUSES, true)) json_out(['error' => 'Chat is closed for this booking.'], 400);
        $body = mb_substr(input('body'), 0, 1000);
        if ($body === '') json_out(['error' => 'Empty message'], 400);
        if (has_contact_info($body)) json_out(['error' => 'Please don\'t share phone numbers, emails or social links in chat.'], 400);
        q('INSERT INTO messages (booking_id, sender_id, body) VALUES (?,?,?)', [$b['id'], $u['id'], $body]);
        $other = (int)$u['id'] === (int)$b['customer_id'] ? (int)$b['tech_user_id'] : (int)$b['customer_id'];
        $otherLink = $other === (int)$b['customer_id'] ? '/booking/' . $code : '/tech/job/' . $code;
        if (!val('SELECT id FROM notifications WHERE user_id = ? AND link = ? AND read_at IS NULL AND title = ?', [$other, $otherLink, 'New message'])) {
            notify($other, 'New message', mb_substr($body, 0, 80), $otherLink);
        }
    }
    if ($isParty) q('UPDATE messages SET read_at = NOW() WHERE booking_id = ? AND sender_id <> ? AND read_at IS NULL', [$b['id'], $u['id']]);
    $msgs = rows('SELECT m.id, m.sender_id, m.body, m.created_at, u.full_name FROM messages m JOIN users u ON u.id = m.sender_id WHERE m.booking_id = ? ORDER BY m.id', [$b['id']]);
    json_out(['messages' => array_map(fn($m) => [
        'id' => (int)$m['id'], 'mine' => (int)$m['sender_id'] === (int)$u['id'],
        'who' => (int)$m['sender_id'] === (int)$b['tech_user_id'] ? $b['tech_name'] : explode(' ', $m['full_name'])[0],
        'body' => $m['body'], 'at' => date('g:i A', strtotime($m['created_at'])),
    ], $msgs)]);
}

/** Timeline list for a booking. */
function timeline(array $b): void
{
    $labels = ['created' => 'Booking requested', 'accepted' => 'Technician confirmed', 'declined' => 'Technician declined', 'expired' => 'Not accepted in time',
        'on_the_way' => 'Technician on the way', 'arrived' => 'Technician arrived', 'in_session' => 'Session started', 'completed' => 'Session completed',
        'cancelled' => 'Cancelled', 'tip' => 'Tip added', 'paid' => 'Marked as paid', 'refunded' => 'Refunded', 'note' => 'Staff note'];
    $events = rows('SELECT e.*, u.full_name FROM booking_events e LEFT JOIN users u ON u.id = e.actor_id WHERE e.booking_id = ? ORDER BY e.id', [$b['id']]); ?>
    <ol class="timeline">
      <?php foreach ($events as $e): ?>
        <li><b><?= h($labels[$e['event']] ?? $e['event']) ?></b> <span class="muted"><?= h(fmt_dt($e['created_at'], 'M j, g:i A')) ?></span><?php if ($e['note']): ?><br><span class="small"><?= h($e['note']) ?></span><?php endif; ?></li>
      <?php endforeach; ?>
    </ol>
<?php }
