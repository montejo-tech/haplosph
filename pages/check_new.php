<?php
// Counts new notifications and requests (used by assets/app.js)
// Address: /api/ping
// Polled by app.js: unread notification count and, for technicians, pending request count.

$u = current_user();
if (!$u) json_out(['unread' => 0]);
$out = ['unread' => (int)get_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']])];
if ($t = my_technician()) {
    $out['requests'] = (int)get_value("SELECT COUNT(*) FROM bookings WHERE technician_id = ? AND status = 'pending'", [$t['id']]);
}
json_out($out);
