<?php
// One technician: review, approve, suspend
// Address: /admin/technician/5  (5 is $id)

$admin = require_admin();
$t = get_one('SELECT t.*, u.email, u.phone, u.full_name, u.birth_date, u.status ustatus, u.created_at ucreated, u.last_active_at, a.district, a.province FROM technicians t JOIN users u ON u.id = t.user_id JOIN areas a ON a.id = t.area_id WHERE t.id = ?', [$id]) ?? show_error(404);
if (is_post()) {
    check_csrf();
    $act = input('act');
    $note = mb_substr(input('note'), 0, 500);
    $tlink = '/tech/profile';
    switch ($act) {
        case 'approve':
            // Approve only if the photos are the same ones the admin was looking at.
            db()->beginTransaction();
            lock_technician($id);
            if (input('files_version') !== files_version($id)) {
                db()->rollBack();
                flash('The photos changed while you were checking. Please look at them again before approving.', 'err');
                break;
            }
            run_query("UPDATE technicians SET status = 'approved', admin_note = NULL, approved_at = COALESCE(approved_at, NOW()) WHERE id = ?", [$id]);
            run_query("UPDATE technician_files SET status = 'approved' WHERE technician_id = ? AND status = 'pending'", [$id]);
            db()->commit();
            notify((int)$t['user_id'], 'You\'re approved! 🎉', 'Switch to Ready on your dashboard to start getting bookings.', '/tech');
            admin_log('technician.approve', "technician:$id");
            flash('Approved. All pending files were approved too.');
            break;
        case 'changes':
        case 'reject':
            if ($note === '') { flash('Please write what the technician needs to fix.', 'err'); break; }
            run_query('UPDATE technicians SET status = ?, admin_note = ? WHERE id = ?', [$act === 'changes' ? 'changes_requested' : 'rejected', $note, $id]);
            notify((int)$t['user_id'], $act === 'changes' ? 'Please update your profile' : 'Application not approved', $note, $tlink);
            admin_log("technician.$act", "technician:$id", $note);
            flash($act === 'changes' ? 'Change request sent.' : 'Application rejected.');
            break;
        case 'suspend':
            run_query("UPDATE technicians SET status = 'suspended', availability = 'resting', admin_note = ? WHERE id = ?", [$note ?: 'Suspended by admin', $id]);
            notify((int)$t['user_id'], 'Technician account suspended', $note, $tlink);
            admin_log('technician.suspend', "technician:$id", $note);
            flash('Technician suspended. They no longer appear to customers.');
            break;
        case 'unsuspend':
            run_query("UPDATE technicians SET status = 'approved', admin_note = NULL WHERE id = ?", [$id]);
            notify((int)$t['user_id'], 'Your technician account is active again', '', '/tech');
            admin_log('technician.unsuspend', "technician:$id");
            flash('Technician reactivated.');
            break;
        case 'file':
            $f = get_one('SELECT * FROM technician_files WHERE id = ? AND technician_id = ?', [(int)input('file_id'), $id]);
            $to = input('to');
            if ($f && in_array($to, ['approved', 'rejected'], true)) {
                run_query('UPDATE technician_files SET status = ?, reject_reason = ? WHERE id = ?', [$to, $to === 'rejected' ? ($note ?: 'Does not follow the photo rules') : null, $f['id']]);
                if ($to === 'rejected') notify((int)$t['user_id'], 'A photo was rejected', $note ?: 'Does not follow the photo rules. Please upload a new one.', '/tech/photos');
                admin_log("file.$to", "file:{$f['id']}", $note);
                flash('Photo ' . $to . '.');
            }
            break;
        case 'violation':
            if ($note === '') { flash('Write the violation reason.', 'err'); break; }
            run_query('INSERT INTO violations (user_id, reason, created_by) VALUES (?,?,?)', [$t['user_id'], $note, $admin['id']]);
            notify((int)$t['user_id'], 'A violation was added to your record', $note, '/tech/manual');
            admin_log('violation.add', "user:{$t['user_id']}", $note);
            flash('Violation recorded.');
            break;
        case 'availability':
            run_query('UPDATE technicians SET availability = ? WHERE id = ?', [input('to') === 'ready' ? 'ready' : 'resting', $id]);
            admin_log('technician.availability', "technician:$id", input('to'));
            flash('Availability changed.');
            break;
    }
    redirect('/admin/technician/' . $id);
}
$filesVersion = files_version($id); // read before the photos, so a new upload can't slip in between
$files = tech_files($id);
$prices = tech_prices($id);
$violations = get_all('SELECT v.*, u.full_name admin FROM violations v JOIN users u ON u.id = v.created_by WHERE v.user_id = ? ORDER BY v.id DESC', [$t['user_id']]);
$bookings = get_all('SELECT b.code, b.status, b.scheduled_at, b.total, s.name service FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.technician_id = ? ORDER BY b.id DESC LIMIT 20', [$id]);
$dupes = get_all('SELECT t2.id, t2.display_name, u2.email FROM technicians t2 JOIN users u2 ON u2.id = t2.user_id WHERE t2.id <> ? AND (u2.phone = ? OR t2.gcash_number = ? OR t2.display_name = ?)', [$id, $t['phone'], $t['gcash_number'], $t['display_name']]);
$stats = get_one("SELECT SUM(status='completed') done, SUM(status='declined') declined, SUM(status='expired') expired, SUM(status='cancelled' AND cancelled_by='technician') cancelled FROM bookings WHERE technician_id = ?", [$id]);

show_header($t['display_name'], 'admin');
$age = $t['birth_date'] ? (int)date_diff(date_create($t['birth_date']), date_create())->y : null;
?>
<a class="back" href="/admin/technicians">← Technicians</a>
<div class="head-row"><h1><?= e($t['display_name']) ?></h1><div><?= status_badge($t['status']) ?> <?= status_badge($t['availability']) ?></div></div>
<?php if ($dupes): ?><div class="flash err"><b>Possible duplicate profile:</b> same phone, GCash or name as <?php foreach ($dupes as $d): ?><a href="/admin/technician/<?= (int)$d['id'] ?>"><?= e($d['display_name']) ?> (<?= e($d['email']) ?>)</a> <?php endforeach; ?></div><?php endif; ?>
<?php if ($t['admin_note']): ?><div class="flash info">Last note to technician: <?= e($t['admin_note']) ?></div><?php endif; ?>
<div class="grid2">
  <section class="card">
    <h2>Details</h2>
    <dl class="dl">
      <dt>Account name</dt><dd><?= e($t['full_name']) ?></dd>
      <dt>Email / phone</dt><dd><?= e($t['email']) ?> · <?= e($t['phone']) ?></dd>
      <dt>Gender / age</dt><dd><?= e(ucfirst($t['gender'])) ?><?= $age ? " · $age years" : '' ?><?= $t['religion'] ? ' · ' . e($t['religion']) : '' ?></dd>
      <dt>Area</dt><dd><?= e($t['district'] . ', ' . $t['province']) ?></dd>
      <dt>Hours</dt><dd><?= e(substr($t['work_start'], 0, 5)) ?>–<?= e(substr($t['work_end'], 0, 5)) ?>, <?= e(days_label($t['work_days'])) ?></dd>
      <dt>GCash</dt><dd><?= e($t['gcash_name']) ?> · <?= e($t['gcash_number']) ?> <?= mb_strtolower((string)$t['gcash_name']) === mb_strtolower($t['full_name']) ? '<span class="badge good">Name matches</span>' : '<span class="badge bad">Name differs</span>' ?></dd>
      <dt>Joined</dt><dd><?= e(show_date($t['ucreated'], 'M j, Y')) ?> · last active <?= e(show_date($t['last_active_at'])) ?></dd>
      <dt>Jobs</dt><dd><?= (int)$stats['done'] ?> done · <?= (int)$stats['declined'] ?> declined · <?= (int)$stats['expired'] ?> missed · <?= (int)$stats['cancelled'] ?> cancelled by them</dd>
      <dt>About</dt><dd class="pre"><?= e($t['about']) ?></dd>
    </dl>
  </section>
  <section class="card">
    <h2>Decision</h2>
    <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="files_version" value="<?= e($filesVersion) ?>">
      <label>Note to technician <span class="muted">(required for changes, reject, suspend)</span><textarea name="note" rows="3" maxlength="500" placeholder="e.g. Please replace photo 2, no logos."></textarea></label>
      <div class="row wrap">
        <?php if ($t['status'] !== 'approved' && $t['status'] !== 'suspended'): ?><button class="btn" name="act" value="approve">Approve</button><?php endif; ?>
        <?php if (in_array($t['status'], ['pending', 'approved'], true)): ?><button class="btn ghost" name="act" value="changes">Ask for changes</button><?php endif; ?>
        <?php if ($t['status'] === 'pending'): ?><button class="btn ghost danger" name="act" value="reject">Reject</button><?php endif; ?>
        <?php if ($t['status'] === 'approved'): ?><button class="btn ghost danger" name="act" value="suspend" data-confirm="Suspend this technician?">Suspend</button><?php endif; ?>
        <?php if ($t['status'] === 'suspended'): ?><button class="btn" name="act" value="unsuspend">Unsuspend</button><?php endif; ?>
        <button class="btn ghost" name="act" value="violation">Add violation</button>
      </div>
    </form>
    <?php if ($t['status'] === 'approved'): ?><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="availability"><button class="btn sm ghost" name="to" value="<?= $t['availability'] === 'ready' ? 'resting' : 'ready' ?>">Set <?= $t['availability'] === 'ready' ? 'Resting' : 'Ready' ?></button></form><?php endif; ?>
    <h3>Violations</h3>
    <?php if (!$violations): ?><p class="muted small">None.</p><?php endif; ?>
    <ul class="plain"><?php foreach ($violations as $v): ?><li><b><?= e(show_date($v['created_at'], 'M j, Y')) ?></b> · <?= e($v['reason']) ?> <span class="muted small">by <?= e($v['admin']) ?></span></li><?php endforeach; ?></ul>
  </section>
</div>
<?php foreach (['gallery' => 'Profile photos (first approved = thumbnail)', 'certificate' => 'Certificates', 'id_front' => 'Government ID', 'selfie' => 'Selfie with ID', 'clearance' => 'NBI / police clearance'] as $kind => $label): ?>
  <section class="card"><h2><?= $label ?></h2>
    <?php if (!$files[$kind]): ?><p class="muted small">Not uploaded.</p><?php endif; ?>
    <div class="file-grid wide"><?php foreach ($files[$kind] as $f): ?>
      <div class="file-tile">
        <a href="/file/<?= (int)$f['id'] ?>" target="_blank"><img src="/file/<?= (int)$f['id'] ?>" alt=""></a>
        <div class="file-meta"><?= status_badge($f['status']) ?><?php if ($f['reject_reason']): ?><span class="small err-text"><?= e($f['reject_reason']) ?></span><?php endif; ?></div>
        <form method="post" class="file-actions"><?= csrf_field() ?><input type="hidden" name="act" value="file"><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>">
          <?php if ($f['status'] !== 'approved'): ?><button class="link small" name="to" value="approved">Approve</button><?php endif; ?>
          <?php if ($f['status'] !== 'rejected'): ?><input name="note" placeholder="Reason" class="tiny"><button class="link small danger" name="to" value="rejected">Reject</button><?php endif; ?>
        </form>
      </div>
    <?php endforeach; ?></div>
  </section>
<?php endforeach; ?>
<div class="grid2">
  <section class="card"><h2>Prices</h2><table class="prices"><?php foreach ($prices as $p): ?><tr><td><?= e($p['name']) ?> <span class="muted"><?= (int)$p['duration_min'] ?> min</span></td><td class="num"><?= peso($p['price']) ?></td></tr><?php endforeach; ?></table></section>
  <section class="card"><h2>Recent bookings</h2><table class="table"><?php foreach ($bookings as $b): ?><tr><td><a href="/admin/booking/<?= e($b['code']) ?>"><?= e($b['code']) ?></a></td><td><?= e($b['service']) ?></td><td class="small"><?= e(show_date($b['scheduled_at'], 'M j')) ?></td><td><?= status_badge($b['status']) ?></td></tr><?php endforeach; ?></table></section>
</div>
<?php show_footer('admin');
