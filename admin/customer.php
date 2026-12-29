<?php
// One customer
// Address: /admin/customer/5  (5 is $id)

$admin = require_admin();
$u = get_one("SELECT * FROM users WHERE id = ? AND role = 'customer'", [$id]) ?? show_error(404);
if (is_post()) {
    check_csrf();
    $act = input('act');
    $note = mb_substr(input('note'), 0, 500);
    if ($act === 'suspend') {
        run_query("UPDATE users SET status = 'suspended', suspend_reason = ? WHERE id = ?", [$note ?: null, $id]);
        run_query("UPDATE technicians SET availability = 'resting' WHERE user_id = ?", [$id]);
        admin_log('user.suspend', "user:$id", $note);
        flash('Account suspended. They are logged out and can\'t log in.');
    } elseif ($act === 'unsuspend') {
        run_query("UPDATE users SET status = 'active', suspend_reason = NULL WHERE id = ?", [$id]);
        admin_log('user.unsuspend', "user:$id");
        flash('Account reactivated.');
    } elseif ($act === 'violation' && $note !== '') {
        run_query('INSERT INTO violations (user_id, reason, created_by) VALUES (?,?,?)', [$id, $note, $admin['id']]);
        admin_log('violation.add', "user:$id", $note);
        flash('Violation recorded.');
    } elseif ($act === 'regen_code') {
        do { $code = new_code(7); } while (get_value('SELECT id FROM users WHERE referral_code = ?', [$code]));
        run_query('UPDATE users SET referral_code = ? WHERE id = ?', [$code, $id]);
        admin_log('user.regen_code', "user:$id", $code);
        flash('New referral code: ' . $code);
    } elseif ($act === 'delete' && input('confirm_email') === $u['email']) {
        if (get_value('SELECT COUNT(*) FROM bookings WHERE customer_id = ?', [$id]) || get_value('SELECT COUNT(*) FROM technicians WHERE user_id = ?', [$id])) {
            // Keep booking and money records; remove the personal data.
            run_query("UPDATE users SET full_name = 'Deleted user', email = CONCAT('deleted-', id, '@deleted.invalid'), phone = NULL, birth_date = NULL, password_hash = ?, status = 'suspended', suspend_reason = 'Deleted' WHERE id = ?", [password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $id]);
            $techId = (int)get_value('SELECT id FROM technicians WHERE user_id = ?', [$id]);
            if ($techId) {
                db()->beginTransaction();
                lock_technician($techId);
                run_query("UPDATE technicians SET status = 'suspended', availability = 'resting', display_name = 'Deleted technician', about = '', religion = NULL, admin_note = NULL, gcash_number = NULL, gcash_name = NULL WHERE id = ?", [$techId]);
                $paths = array_column(get_all('SELECT path FROM technician_files WHERE technician_id = ?', [$techId]), 'path');
                run_query('DELETE FROM technician_files WHERE technician_id = ?', [$techId]);
                db()->commit();
                delete_photo_files($paths);
            }
            admin_log('user.anonymize', "user:$id");
            flash('Personal data deleted. Booking records were kept for accounting.');
        } else {
            run_query('DELETE FROM users WHERE id = ?', [$id]);
            admin_log('user.delete', "user:$id", $u['email']);
            flash('Account deleted.');
            redirect('/admin/customers');
        }
    } elseif ($act === 'delete') {
        flash('Type the account\'s email exactly to confirm deleting.', 'err');
    }
    redirect('/admin/customer/' . $id);
}
$bookings = get_all('SELECT b.code, b.status, b.scheduled_at, b.total, s.name service, t.display_name tech FROM bookings b JOIN services s ON s.id = b.service_id JOIN technicians t ON t.id = b.technician_id WHERE b.customer_id = ? ORDER BY b.id DESC LIMIT 50', [$id]);
$violations = get_all('SELECT v.*, a.full_name admin FROM violations v JOIN users a ON a.id = v.created_by WHERE v.user_id = ? ORDER BY v.id DESC', [$id]);
$techRatings = get_one("SELECT AVG(rv.rating) r, COUNT(*) n FROM reviews rv JOIN bookings b ON b.id = rv.booking_id WHERE b.customer_id = ? AND rv.direction = 'tech_to_customer'", [$id]);
$referred = (int)get_value('SELECT COUNT(*) FROM users WHERE referred_by = ?', [$id]);
$tech = get_one('SELECT id FROM technicians WHERE user_id = ?', [$id]);

show_header($u['full_name'], 'admin');
?>
<a class="back" href="/admin/customers">← Customers</a>
<div class="head-row"><h1><?= e($u['full_name']) ?></h1><?= status_badge($u['status']) ?></div>
<?php if ($u['suspend_reason']): ?><div class="flash err">Suspended: <?= e($u['suspend_reason']) ?></div><?php endif; ?>
<div class="grid2">
  <section class="card"><h2>Details</h2>
    <dl class="dl">
      <dt>Email</dt><dd><?= e($u['email']) ?></dd><dt>Phone</dt><dd><?= e($u['phone']) ?></dd>
      <dt>Sex / birthday</dt><dd><?= e(ucfirst((string)$u['gender'])) ?> · <?= e($u['birth_date'] ?? '—') ?></dd>
      <dt>Referral code</dt><dd><?= e($u['referral_code']) ?> · <?= $referred ?> people joined with it</dd>
      <dt>Joined</dt><dd><?= e(show_date($u['created_at'])) ?></dd><dt>Last active</dt><dd><?= e(show_date($u['last_active_at'])) ?></dd>
      <dt>Rated by technicians</dt><dd><?= $techRatings['n'] ? number_format((float)$techRatings['r'], 1) . '★ from ' . (int)$techRatings['n'] : '—' ?></dd>
      <?php if ($tech): ?><dt>Technician</dt><dd><a href="/admin/technician/<?= (int)$tech['id'] ?>">Open technician profile</a></dd><?php endif; ?>
    </dl>
  </section>
  <section class="card"><h2>Actions</h2>
    <form method="post" class="form"><?= csrf_field() ?>
      <label>Reason / note<textarea name="note" rows="2" maxlength="500"></textarea></label>
      <div class="row wrap">
        <?php if ($u['status'] === 'active'): ?><button class="btn ghost danger" name="act" value="suspend" data-confirm="Suspend this account?">Suspend</button>
        <?php else: ?><button class="btn" name="act" value="unsuspend">Unsuspend</button><?php endif; ?>
        <button class="btn ghost" name="act" value="violation">Add violation</button>
        <button class="btn ghost" name="act" value="regen_code" data-confirm="Make a new referral code? The old one stops working.">Regenerate referral code</button>
      </div>
    </form>
    <details><summary class="danger">Delete account</summary>
      <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="act" value="delete">
        <p class="small">If they have bookings, their personal details are erased but booking records stay for accounting. This can't be undone.</p>
        <label>Type <b><?= e($u['email']) ?></b> to confirm<input name="confirm_email" autocomplete="off"></label>
        <button class="btn danger">Delete permanently</button></form>
    </details>
    <h3>Violations</h3><?php if (!$violations): ?><p class="muted small">None.</p><?php endif; ?>
    <ul class="plain"><?php foreach ($violations as $v): ?><li><b><?= e(show_date($v['created_at'], 'M j, Y')) ?></b> · <?= e($v['reason']) ?> <span class="muted small">by <?= e($v['admin']) ?></span></li><?php endforeach; ?></ul>
  </section>
</div>
<section class="card"><h2>Bookings</h2><div class="table-wrap"><table class="table"><?php foreach ($bookings as $b): ?><tr><td><a href="/admin/booking/<?= e($b['code']) ?>"><?= e($b['code']) ?></a></td><td><?= e($b['service']) ?></td><td><?= e($b['tech']) ?></td><td class="small"><?= e(show_date($b['scheduled_at'], 'M j, g:i A')) ?></td><td><?= status_badge($b['status']) ?></td><td class="num"><?= peso($b['total']) ?></td></tr><?php endforeach; ?><?php if (!$bookings): ?><tr><td class="muted">No bookings.</td></tr><?php endif; ?></table></div></section>
<?php show_footer('admin');
