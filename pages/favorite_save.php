<?php
// Adds or removes a favorite, then goes back
// Address: /favorite/5  (5 is $techId, the technician)

if (!is_post()) show_error(404);
$u = require_login();
check_csrf();
if (get_value('SELECT 1 FROM favorites WHERE user_id = ? AND technician_id = ?', [$u['id'], $techId])) {
    run_query('DELETE FROM favorites WHERE user_id = ? AND technician_id = ?', [$u['id'], $techId]);
} elseif (get_value("SELECT id FROM technicians WHERE id = ? AND status = 'approved'", [$techId])) {
    run_query('INSERT INTO favorites (user_id, technician_id) VALUES (?,?)', [$u['id'], $techId]);
}
redirect($_SERVER['HTTP_REFERER'] ?? '/favorites');
