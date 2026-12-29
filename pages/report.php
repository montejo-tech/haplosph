<?php
// Report a problem, or SOS
// Address: /report

$u = require_login();
$code = input('booking');
$b = $code ? get_one('SELECT b.id, b.code FROM bookings b LEFT JOIN technicians t ON t.id = b.technician_id WHERE b.code = ? AND (b.customer_id = ? OR t.user_id = ?)', [$code, $u['id'], $u['id']]) : null;
$sos = (bool)input('sos');
if (is_post()) {
    check_csrf();
    $body = mb_substr(input('body'), 0, 2000);
    if (mb_strlen($body) < 5 && !$sos) {
        flash('Please describe the problem.', 'err');
    } else {
        run_query('INSERT INTO reports (user_id, booking_id, body) VALUES (?,?,?)', [$u['id'], $b['id'] ?? null, ($sos ? '[SOS] ' : '') . ($body ?: 'SOS pressed')]);
        foreach (get_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $a) {
            notify((int)$a['id'], $sos ? 'SOS ALERT' : 'New problem report', mb_substr($body, 0, 100) . ($b ? ' · booking ' . $b['code'] : ''), '/admin/reports');
        }
        if ($b) booking_event((int)$b['id'], (int)$u['id'], 'note', ($sos ? 'SOS: ' : 'Report: ') . mb_substr($body, 0, 200));
        flash($sos ? 'HaplosPH support has been alerted. If you are in danger, call 911 now.' : 'Thanks. Our team will look into it and get back to you.');
        redirect($b ? (my_technician() && str_contains($_SERVER['HTTP_REFERER'] ?? '', '/tech') ? '/tech/job/' . $b['code'] : '/booking/' . $b['code']) : '/activity');
    }
}

show_header($sos ? 'SOS' : 'Report a problem');
?>
<form method="post" class="card form narrow">
  <?= csrf_field() ?>
  <h1><?= $sos ? 'Get help now' : 'Report a problem' ?></h1>
  <?php if ($sos): ?><div class="flash err"><b>If you are in danger, call 911 first.</b> This alerts HaplosPH staff with your booking details.</div><?php endif; ?>
  <?php if ($b): ?><p class="muted">About booking <code><?= e($b['code']) ?></code></p><?php endif; ?>
  <label>Describe the problem you are experiencing<?= $sos ? '' : ' (required)' ?><textarea name="body" rows="5" <?= $sos ? '' : 'required minlength="5"' ?> maxlength="2000"></textarea></label>
  <button class="btn <?= $sos ? 'danger' : '' ?> full"><?= $sos ? 'Send SOS alert' : 'Submit report' ?></button>
  <a class="btn ghost full" href="javascript:history.back()">Cancel</a>
</form>
<?php show_footer();
