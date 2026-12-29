<?php
// Chat messages of one booking (used by assets/app.js)
// Address: /booking/ABCD2345/messages  (the booking code is $code)
// JSON chat endpoint: GET returns messages, POST adds one. Both sides of the booking (and admins) may use it.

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
    run_query('INSERT INTO messages (booking_id, sender_id, body) VALUES (?,?,?)', [$b['id'], $u['id'], $body]);
    $other = (int)$u['id'] === (int)$b['customer_id'] ? (int)$b['tech_user_id'] : (int)$b['customer_id'];
    $otherLink = $other === (int)$b['customer_id'] ? '/booking/' . $code : '/tech/job/' . $code;
    if (!get_value('SELECT id FROM notifications WHERE user_id = ? AND link = ? AND read_at IS NULL AND title = ?', [$other, $otherLink, 'New message'])) {
        notify($other, 'New message', mb_substr($body, 0, 80), $otherLink);
    }
}
if ($isParty) run_query('UPDATE messages SET read_at = NOW() WHERE booking_id = ? AND sender_id <> ? AND read_at IS NULL', [$b['id'], $u['id']]);
$msgs = get_all('SELECT m.id, m.sender_id, m.body, m.created_at, u.full_name FROM messages m JOIN users u ON u.id = m.sender_id WHERE m.booking_id = ? ORDER BY m.id', [$b['id']]);
json_out(['messages' => array_map(fn($m) => [
    'id' => (int)$m['id'], 'mine' => (int)$m['sender_id'] === (int)$u['id'],
    'who' => (int)$m['sender_id'] === (int)$b['tech_user_id'] ? $b['tech_name'] : explode(' ', $m['full_name'])[0],
    'body' => $m['body'], 'at' => date('g:i A', strtotime($m['created_at'])),
], $msgs)]);
