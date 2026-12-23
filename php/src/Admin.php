<?php
declare(strict_types=1);

function date_range(): array
{
    $from = input('from', date('Y-m-d', strtotime('-6 days')));
    $to = input('to', date('Y-m-d'));
    if (!strtotime($from)) $from = date('Y-m-d', strtotime('-6 days'));
    if (!strtotime($to)) $to = date('Y-m-d');
    return [$from, $to];
}

function range_form(string $from, string $to, string $extra = ''): void
{ ?>
    <form class="filters" method="get">
      <label>From<input type="date" name="from" value="<?= h($from) ?>"></label>
      <label>To<input type="date" name="to" value="<?= h($to) ?>"></label>
      <?= $extra ?>
      <button class="btn sm">Apply</button>
      <span class="quick"><a href="?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">Today</a> · <a href="?from=<?= date('Y-m-d', strtotime('-6 days')) ?>&to=<?= date('Y-m-d') ?>">7 days</a> · <a href="?from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-d') ?>">This month</a></span>
    </form>
<?php }

function page_admin_dashboard(): void
{
    require_admin();
    [$from, $to] = date_range();
    $p = [$from, $to];
    $k = row("SELECT COUNT(*) total,
                SUM(status = 'completed') completed,
                SUM(status IN ('cancelled','declined','expired')) lost,
                SUM(status IN ('pending','accepted','on_the_way','arrived','in_session')) active,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN total + tip END), 0) gross,
                COALESCE(SUM(CASE WHEN status = 'completed' THEN commission - discount END), 0) net
              FROM bookings WHERE DATE(scheduled_at) BETWEEN ? AND ?", $p);
    $daily = rows("SELECT DATE(scheduled_at) d, COUNT(*) n, COALESCE(SUM(CASE WHEN status = 'completed' THEN total END), 0) gross FROM bookings WHERE DATE(scheduled_at) BETWEEN ? AND ? GROUP BY d ORDER BY d", $p);
    $topTech = rows("SELECT t.id, t.display_name, COUNT(*) n, SUM(b.total) gross FROM bookings b JOIN technicians t ON t.id = b.technician_id WHERE b.status = 'completed' AND DATE(b.scheduled_at) BETWEEN ? AND ? GROUP BY t.id ORDER BY n DESC LIMIT 7", $p);
    $topArea = rows("SELECT a.district, COUNT(*) n FROM bookings b JOIN areas a ON a.id = b.area_id WHERE DATE(b.scheduled_at) BETWEEN ? AND ? GROUP BY a.id ORDER BY n DESC LIMIT 7", $p);
    $topSvc = rows("SELECT s.name, COUNT(*) n, SUM(b.total) gross FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.status = 'completed' AND DATE(b.scheduled_at) BETWEEN ? AND ? GROUP BY s.id ORDER BY gross DESC LIMIT 7", $p);
    $queue = [
        'Technicians to review' => [(int)val("SELECT COUNT(*) FROM technicians WHERE status = 'pending'"), '/admin/technicians?status=pending'],
        'Photos to check' => [(int)val("SELECT COUNT(*) FROM technician_files f JOIN technicians t ON t.id = f.technician_id WHERE f.status = 'pending' AND f.kind IN ('gallery','certificate') AND t.status = 'approved'"), '/admin/technicians?photos=1'],
        'Open reports' => [(int)val("SELECT COUNT(*) FROM reports WHERE status = 'open'"), '/admin/reports'],
        'Waiting for technician' => [(int)val("SELECT COUNT(*) FROM bookings WHERE status = 'pending'"), '/admin/bookings?status=pending'],
    ];
    $sos = (int)val("SELECT COUNT(*) FROM reports WHERE status = 'open' AND body LIKE '[SOS]%'");
    $counts = row("SELECT (SELECT COUNT(*) FROM users WHERE role = 'customer') customers, (SELECT COUNT(*) FROM technicians WHERE status = 'approved') techs, (SELECT COUNT(*) FROM technicians WHERE status = 'approved' AND availability = 'ready') ready");
    render('Dashboard', function () use ($from, $to, $k, $daily, $topTech, $topArea, $topSvc, $queue, $sos, $counts) {
        $max = max(1, ...array_map(fn($d) => (float)$d['gross'], $daily ?: [['gross' => 0]])); ?>
      <div class="head-row"><h1>Dashboard</h1><span class="muted"><?= h(date('l, M j, Y')) ?></span></div>
      <?php if ($sos): ?><a class="flash err big" href="/admin/reports">🚨 <?= $sos ?> open SOS alert<?= $sos > 1 ? 's' : '' ?>. Handle now →</a><?php endif; ?>
      <div class="queue"><?php foreach ($queue as $label => [$n, $link]): ?><a class="qitem<?= $n ? ' hot' : '' ?>" href="<?= $link ?>"><b><?= $n ?></b><?= h($label) ?></a><?php endforeach; ?></div>
      <?php range_form($from, $to); ?>
      <div class="stats">
        <div class="stat"><span>Bookings</span><b><?= (int)$k['total'] ?></b><small><?= (int)$k['completed'] ?> completed · <?= (int)$k['active'] ?> active</small></div>
        <div class="stat"><span>Gross booking value</span><b><?= peso($k['gross']) ?></b><small>completed, incl. tips</small></div>
        <div class="stat good"><span>HaplosPH net</span><b><?= peso($k['net']) ?></b><small>commission − discounts</small></div>
        <div class="stat <?= $k['total'] && $k['lost'] / $k['total'] > .3 ? 'bad' : '' ?>"><span>Lost bookings</span><b><?= (int)$k['lost'] ?></b><small><?= $k['total'] ? round($k['lost'] / $k['total'] * 100) : 0 ?>% cancelled / declined / expired</small></div>
        <div class="stat"><span>People</span><b><?= (int)$counts['customers'] ?></b><small>customers · <?= (int)$counts['techs'] ?> technicians (<?= (int)$counts['ready'] ?> ready)</small></div>
      </div>
      <div class="grid2">
        <section class="card"><h2>Completed sales per day</h2>
          <?php if (!$daily): ?><p class="muted">No bookings in this period.</p><?php endif; ?>
          <div class="bars"><?php foreach ($daily as $d): ?><div class="bar" title="<?= h(date('M j', strtotime($d['d']))) ?>: <?= h(peso($d['gross'])) ?>, <?= (int)$d['n'] ?> bookings"><span style="height:<?= round((float)$d['gross'] / $max * 100) ?>%"></span><small><?= date('M j', strtotime($d['d'])) ?></small></div><?php endforeach; ?></div>
        </section>
        <section class="card"><h2>Top technicians</h2><table class="table"><?php foreach ($topTech as $i => $r): ?><tr><td><?= $i + 1 ?>.</td><td><a href="/admin/technician/<?= (int)$r['id'] ?>"><?= h($r['display_name']) ?></a></td><td class="num"><?= plural((int)$r['n'], 'job') ?></td><td class="num"><?= peso($r['gross']) ?></td></tr><?php endforeach; ?><?php if (!$topTech): ?><tr><td class="muted">No completed jobs yet.</td></tr><?php endif; ?></table></section>
        <section class="card"><h2>Top services by revenue</h2><table class="table"><?php foreach ($topSvc as $r): ?><tr><td><?= h($r['name']) ?></td><td class="num"><?= (int)$r['n'] ?></td><td class="num"><?= peso($r['gross']) ?></td></tr><?php endforeach; ?><?php if (!$topSvc): ?><tr><td class="muted">—</td></tr><?php endif; ?></table></section>
        <section class="card"><h2>Busiest areas</h2><table class="table"><?php foreach ($topArea as $r): ?><tr><td><?= h($r['district']) ?></td><td class="num"><?= plural((int)$r['n'], 'booking') ?></td></tr><?php endforeach; ?><?php if (!$topArea): ?><tr><td class="muted">—</td></tr><?php endif; ?></table></section>
      </div>
    <?php }, 'admin');
}

function page_admin_technicians(): void
{
    require_admin();
    $status = input('status');
    $qtext = mb_substr(input('q'), 0, 60);
    $where = ['1=1'];
    $p = [];
    if ($status) { $where[] = 't.status = ?'; $p[] = $status; }
    if (input('photos')) $where[] = "EXISTS (SELECT 1 FROM technician_files f WHERE f.technician_id = t.id AND f.status = 'pending' AND f.kind IN ('gallery','certificate'))";
    if ($qtext) { $where[] = '(t.display_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; array_push($p, "%$qtext%", "%$qtext%", "%$qtext%"); }
    if (in_array(input('gender'), ['male', 'female'], true)) { $where[] = 't.gender = ?'; $p[] = input('gender'); }
    $list = rows("SELECT t.*, u.email, u.phone, u.status ustatus, u.last_active_at, a.district,
                    (SELECT COUNT(*) FROM technician_files f WHERE f.technician_id = t.id AND f.status = 'pending') pending_files,
                    (SELECT COUNT(*) FROM violations v WHERE v.user_id = t.user_id) violations
                  FROM technicians t JOIN users u ON u.id = t.user_id JOIN areas a ON a.id = t.area_id
                  WHERE " . implode(' AND ', $where) . " ORDER BY FIELD(t.status,'pending','changes_requested','approved','draft','suspended','rejected'), t.created_at DESC LIMIT 300", $p);
    $thumbs = thumbnails(array_map(fn($t) => (int)$t['id'], $list));
    render('Technicians', function () use ($list, $status, $qtext, $thumbs) { ?>
      <h1>Technicians</h1>
      <form class="filters" method="get">
        <input type="search" name="q" value="<?= h($qtext) ?>" placeholder="Name, email or phone">
        <select name="status"><option value="">All statuses</option><?php foreach (['pending', 'changes_requested', 'approved', 'draft', 'suspended', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $s)) ?></option><?php endforeach; ?></select>
        <select name="gender"><option value="">Any gender</option><option value="female" <?= input('gender') === 'female' ? 'selected' : '' ?>>Female</option><option value="male" <?= input('gender') === 'male' ? 'selected' : '' ?>>Male</option></select>
        <label class="check"><input type="checkbox" name="photos" value="1" <?= input('photos') ? 'checked' : '' ?>> Has photos to check</label>
        <button class="btn sm">Filter</button>
      </form>
      <div class="table-wrap"><table class="table">
        <thead><tr><th></th><th>Name</th><th>Status</th><th>Area</th><th class="num">Rating</th><th class="num">Orders</th><th>To check</th><th>Last active</th></tr></thead>
        <tbody><?php foreach ($list as $t): ?>
          <tr><td><img class="mini" src="<?= h(file_url($thumbs[(int)$t['id']] ?? null)) ?>" alt=""></td>
            <td><a href="/admin/technician/<?= (int)$t['id'] ?>"><b><?= h($t['display_name']) ?></b></a><br><span class="muted small"><?= h($t['email']) ?></span></td>
            <td><?= status_badge($t['status']) ?> <?= $t['status'] === 'approved' ? status_badge($t['availability']) : '' ?><?= $t['ustatus'] === 'suspended' ? ' ' . status_badge('suspended') : '' ?></td>
            <td><?= h($t['district']) ?></td><td class="num"><?= $t['rating_count'] ? number_format((float)$t['rating_avg'], 1) : '—' ?></td><td class="num"><?= (int)$t['orders_count'] ?></td>
            <td><?= $t['pending_files'] ? '<span class="badge wait">' . (int)$t['pending_files'] . ' files</span>' : '' ?><?= $t['violations'] ? ' <span class="badge bad">' . (int)$t['violations'] . ' violations</span>' : '' ?></td>
            <td class="small"><?= h(fmt_dt($t['last_active_at'], 'M j, g:i A')) ?></td></tr>
        <?php endforeach; ?><?php if (!$list): ?><tr><td colspan="8" class="muted center">No technicians found.</td></tr><?php endif; ?></tbody>
      </table></div>
    <?php }, 'admin');
}

function page_admin_technician(int $id): void
{
    $admin = require_admin();
    $t = row('SELECT t.*, u.email, u.phone, u.full_name, u.birth_date, u.status ustatus, u.created_at ucreated, u.last_active_at, a.district, a.province FROM technicians t JOIN users u ON u.id = t.user_id JOIN areas a ON a.id = t.area_id WHERE t.id = ?', [$id]) ?? abort(404);
    if (is_post()) {
        check_csrf();
        $act = input('act');
        $note = mb_substr(input('note'), 0, 500);
        $tlink = '/tech/profile';
        switch ($act) {
            case 'approve':
                q("UPDATE technicians SET status = 'approved', admin_note = NULL, approved_at = COALESCE(approved_at, NOW()) WHERE id = ?", [$id]);
                q("UPDATE technician_files SET status = 'approved' WHERE technician_id = ? AND status = 'pending'", [$id]);
                notify((int)$t['user_id'], 'You\'re approved! 🎉', 'Switch to Ready on your dashboard to start getting bookings.', '/tech');
                admin_log('technician.approve', "technician:$id");
                flash('Approved. All pending files were approved too.');
                break;
            case 'changes':
            case 'reject':
                if ($note === '') { flash('Please write what the technician needs to fix.', 'err'); break; }
                q('UPDATE technicians SET status = ?, admin_note = ? WHERE id = ?', [$act === 'changes' ? 'changes_requested' : 'rejected', $note, $id]);
                notify((int)$t['user_id'], $act === 'changes' ? 'Please update your profile' : 'Application not approved', $note, $tlink);
                admin_log("technician.$act", "technician:$id", $note);
                flash($act === 'changes' ? 'Change request sent.' : 'Application rejected.');
                break;
            case 'suspend':
                q("UPDATE technicians SET status = 'suspended', availability = 'resting', admin_note = ? WHERE id = ?", [$note ?: 'Suspended by admin', $id]);
                notify((int)$t['user_id'], 'Technician account suspended', $note, $tlink);
                admin_log('technician.suspend', "technician:$id", $note);
                flash('Technician suspended. They no longer appear to customers.');
                break;
            case 'unsuspend':
                q("UPDATE technicians SET status = 'approved', admin_note = NULL WHERE id = ?", [$id]);
                notify((int)$t['user_id'], 'Your technician account is active again', '', '/tech');
                admin_log('technician.unsuspend', "technician:$id");
                flash('Technician reactivated.');
                break;
            case 'file':
                $f = row('SELECT * FROM technician_files WHERE id = ? AND technician_id = ?', [(int)input('file_id'), $id]);
                $to = input('to');
                if ($f && in_array($to, ['approved', 'rejected'], true)) {
                    q('UPDATE technician_files SET status = ?, reject_reason = ? WHERE id = ?', [$to, $to === 'rejected' ? ($note ?: 'Does not follow the photo rules') : null, $f['id']]);
                    if ($to === 'rejected') notify((int)$t['user_id'], 'A photo was rejected', $note ?: 'Does not follow the photo rules. Please upload a new one.', '/tech/photos');
                    admin_log("file.$to", "file:{$f['id']}", $note);
                    flash('Photo ' . $to . '.');
                }
                break;
            case 'violation':
                if ($note === '') { flash('Write the violation reason.', 'err'); break; }
                q('INSERT INTO violations (user_id, reason, created_by) VALUES (?,?,?)', [$t['user_id'], $note, $admin['id']]);
                notify((int)$t['user_id'], 'A violation was added to your record', $note, '/tech/manual');
                admin_log('violation.add', "user:{$t['user_id']}", $note);
                flash('Violation recorded.');
                break;
            case 'availability':
                q('UPDATE technicians SET availability = ? WHERE id = ?', [input('to') === 'ready' ? 'ready' : 'resting', $id]);
                admin_log('technician.availability', "technician:$id", input('to'));
                flash('Availability changed.');
                break;
        }
        redirect('/admin/technician/' . $id);
    }
    $files = tech_files($id);
    $prices = tech_prices($id);
    $violations = rows('SELECT v.*, u.full_name admin FROM violations v JOIN users u ON u.id = v.created_by WHERE v.user_id = ? ORDER BY v.id DESC', [$t['user_id']]);
    $bookings = rows('SELECT b.code, b.status, b.scheduled_at, b.total, s.name service FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.technician_id = ? ORDER BY b.id DESC LIMIT 20', [$id]);
    $dupes = rows('SELECT t2.id, t2.display_name, u2.email FROM technicians t2 JOIN users u2 ON u2.id = t2.user_id WHERE t2.id <> ? AND (u2.phone = ? OR t2.gcash_number = ? OR t2.display_name = ?)', [$id, $t['phone'], $t['gcash_number'], $t['display_name']]);
    $stats = row("SELECT SUM(status='completed') done, SUM(status='declined') declined, SUM(status='expired') expired, SUM(status='cancelled' AND cancelled_by='technician') cancelled FROM bookings WHERE technician_id = ?", [$id]);
    render($t['display_name'], function () use ($t, $files, $prices, $violations, $bookings, $dupes, $stats) {
        $age = $t['birth_date'] ? (int)date_diff(date_create($t['birth_date']), date_create())->y : null; ?>
      <a class="back" href="/admin/technicians">← Technicians</a>
      <div class="head-row"><h1><?= h($t['display_name']) ?></h1><div><?= status_badge($t['status']) ?> <?= status_badge($t['availability']) ?></div></div>
      <?php if ($dupes): ?><div class="flash err"><b>Possible duplicate profile:</b> same phone, GCash or name as <?php foreach ($dupes as $d): ?><a href="/admin/technician/<?= (int)$d['id'] ?>"><?= h($d['display_name']) ?> (<?= h($d['email']) ?>)</a> <?php endforeach; ?></div><?php endif; ?>
      <?php if ($t['admin_note']): ?><div class="flash info">Last note to technician: <?= h($t['admin_note']) ?></div><?php endif; ?>
      <div class="grid2">
        <section class="card">
          <h2>Details</h2>
          <dl class="dl">
            <dt>Account name</dt><dd><?= h($t['full_name']) ?></dd>
            <dt>Email / phone</dt><dd><?= h($t['email']) ?> · <?= h($t['phone']) ?></dd>
            <dt>Gender / age</dt><dd><?= h(ucfirst($t['gender'])) ?><?= $age ? " · $age years" : '' ?><?= $t['religion'] ? ' · ' . h($t['religion']) : '' ?></dd>
            <dt>Area</dt><dd><?= h($t['district'] . ', ' . $t['province']) ?></dd>
            <dt>Hours</dt><dd><?= h(substr($t['work_start'], 0, 5)) ?>–<?= h(substr($t['work_end'], 0, 5)) ?>, <?= h(days_label($t['work_days'])) ?></dd>
            <dt>GCash</dt><dd><?= h($t['gcash_name']) ?> · <?= h($t['gcash_number']) ?> <?= mb_strtolower((string)$t['gcash_name']) === mb_strtolower($t['full_name']) ? '<span class="badge good">Name matches</span>' : '<span class="badge bad">Name differs</span>' ?></dd>
            <dt>Joined</dt><dd><?= h(fmt_dt($t['ucreated'], 'M j, Y')) ?> · last active <?= h(fmt_dt($t['last_active_at'])) ?></dd>
            <dt>Jobs</dt><dd><?= (int)$stats['done'] ?> done · <?= (int)$stats['declined'] ?> declined · <?= (int)$stats['expired'] ?> missed · <?= (int)$stats['cancelled'] ?> cancelled by them</dd>
            <dt>About</dt><dd class="pre"><?= h($t['about']) ?></dd>
          </dl>
        </section>
        <section class="card">
          <h2>Decision</h2>
          <form method="post" class="form"><?= csrf_field() ?>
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
          <ul class="plain"><?php foreach ($violations as $v): ?><li><b><?= h(fmt_dt($v['created_at'], 'M j, Y')) ?></b> · <?= h($v['reason']) ?> <span class="muted small">by <?= h($v['admin']) ?></span></li><?php endforeach; ?></ul>
        </section>
      </div>
      <?php foreach (['gallery' => 'Profile photos (first approved = thumbnail)', 'certificate' => 'Certificates', 'id_front' => 'Government ID', 'selfie' => 'Selfie with ID', 'clearance' => 'NBI / police clearance'] as $kind => $label): ?>
        <section class="card"><h2><?= $label ?></h2>
          <?php if (!$files[$kind]): ?><p class="muted small">Not uploaded.</p><?php endif; ?>
          <div class="file-grid wide"><?php foreach ($files[$kind] as $f): ?>
            <div class="file-tile">
              <a href="/file/<?= (int)$f['id'] ?>" target="_blank"><img src="/file/<?= (int)$f['id'] ?>" alt=""></a>
              <div class="file-meta"><?= status_badge($f['status']) ?><?php if ($f['reject_reason']): ?><span class="small err-text"><?= h($f['reject_reason']) ?></span><?php endif; ?></div>
              <form method="post" class="file-actions"><?= csrf_field() ?><input type="hidden" name="act" value="file"><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>">
                <?php if ($f['status'] !== 'approved'): ?><button class="link small" name="to" value="approved">Approve</button><?php endif; ?>
                <?php if ($f['status'] !== 'rejected'): ?><input name="note" placeholder="Reason" class="tiny"><button class="link small danger" name="to" value="rejected">Reject</button><?php endif; ?>
              </form>
            </div>
          <?php endforeach; ?></div>
        </section>
      <?php endforeach; ?>
      <div class="grid2">
        <section class="card"><h2>Prices</h2><table class="prices"><?php foreach ($prices as $p): ?><tr><td><?= h($p['name']) ?> <span class="muted"><?= (int)$p['duration_min'] ?> min</span></td><td class="num"><?= peso($p['price']) ?></td></tr><?php endforeach; ?></table></section>
        <section class="card"><h2>Recent bookings</h2><table class="table"><?php foreach ($bookings as $b): ?><tr><td><a href="/admin/booking/<?= h($b['code']) ?>"><?= h($b['code']) ?></a></td><td><?= h($b['service']) ?></td><td class="small"><?= h(fmt_dt($b['scheduled_at'], 'M j')) ?></td><td><?= status_badge($b['status']) ?></td></tr><?php endforeach; ?></table></section>
      </div>
    <?php }, 'admin');
}

function page_admin_customers(): void
{
    require_admin();
    $where = ["u.role = 'customer'"];
    $p = [];
    $qtext = mb_substr(input('q'), 0, 60);
    if ($qtext) { $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.referral_code = ?)'; array_push($p, "%$qtext%", "%$qtext%", "%$qtext%", strtoupper($qtext)); }
    if (in_array(input('gender'), ['male', 'female'], true)) { $where[] = 'u.gender = ?'; $p[] = input('gender'); }
    if (in_array(input('status'), ['active', 'suspended'], true)) { $where[] = 'u.status = ?'; $p[] = input('status'); }
    if (preg_match('/^(\d+)-(\d*)$/', input('age'), $m)) {
        $where[] = 'u.birth_date <= CURDATE() - INTERVAL ? YEAR'; $p[] = (int)$m[1];
        if ($m[2] !== '') { $where[] = 'u.birth_date > CURDATE() - INTERVAL ? YEAR'; $p[] = (int)$m[2] + 1; }
    }
    $active = input('active');
    if (in_array($active, ['1', '7', '30'], true)) { $where[] = 'u.last_active_at >= NOW() - INTERVAL ? DAY'; $p[] = (int)$active; }
    if ($active === 'idle') $where[] = '(u.last_active_at IS NULL OR u.last_active_at < NOW() - INTERVAL 30 DAY)';
    $page = max(1, (int)input('page', '1'));
    $per = 50;
    $total = (int)val('SELECT COUNT(*) FROM users u WHERE ' . implode(' AND ', $where), $p);
    $list = rows('SELECT u.*, (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = u.id) bookings, (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = u.id AND b.status = \'completed\') done,
                    (SELECT COUNT(*) FROM technicians t WHERE t.user_id = u.id) is_tech, r.referral_code ref_by
                  FROM users u LEFT JOIN users r ON r.id = u.referred_by WHERE ' . implode(' AND ', $where) . ' ORDER BY u.created_at DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $p);
    render('Customers', function () use ($list, $qtext, $total, $page, $per) { ?>
      <div class="head-row"><h1>Customers</h1><span class="muted"><?= $total ?> found</span></div>
      <form class="filters" method="get">
        <input type="search" name="q" value="<?= h($qtext) ?>" placeholder="Name, email, phone or code">
        <select name="gender"><option value="">Any sex</option><option value="female" <?= input('gender') === 'female' ? 'selected' : '' ?>>Female</option><option value="male" <?= input('gender') === 'male' ? 'selected' : '' ?>>Male</option></select>
        <select name="age"><option value="">Any age</option><?php foreach (['18-24', '25-34', '35-44', '45-54', '55-'] as $a): ?><option value="<?= $a ?>" <?= input('age') === $a ? 'selected' : '' ?>><?= str_ends_with($a, '-') ? rtrim($a, '-') . '+' : $a ?></option><?php endforeach; ?></select>
        <select name="active"><option value="">Any last activity</option><option value="1" <?= input('active') === '1' ? 'selected' : '' ?>>Active today</option><option value="7" <?= input('active') === '7' ? 'selected' : '' ?>>Last 7 days</option><option value="30" <?= input('active') === '30' ? 'selected' : '' ?>>Last 30 days</option><option value="idle" <?= input('active') === 'idle' ? 'selected' : '' ?>>Inactive 30+ days</option></select>
        <select name="status"><option value="">Any status</option><option value="active" <?= input('status') === 'active' ? 'selected' : '' ?>>Active</option><option value="suspended" <?= input('status') === 'suspended' ? 'selected' : '' ?>>Suspended</option></select>
        <button class="btn sm">Filter</button>
      </form>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Name</th><th>Contact</th><th>Sex / age</th><th class="num">Bookings</th><th>Referred by</th><th>Last active</th><th>Status</th></tr></thead>
        <tbody><?php foreach ($list as $u): $age = $u['birth_date'] ? date_diff(date_create($u['birth_date']), date_create())->y : null; ?>
          <tr><td><a href="/admin/customer/<?= (int)$u['id'] ?>"><b><?= h($u['full_name']) ?></b></a><?= $u['is_tech'] ? ' <span class="badge info">Technician</span>' : '' ?><br><span class="muted small">Code <?= h($u['referral_code']) ?> · joined <?= h(fmt_dt($u['created_at'], 'M j, Y')) ?></span></td>
            <td class="small"><?= h($u['email']) ?><br><?= h($u['phone']) ?></td><td><?= h(ucfirst((string)$u['gender'])) ?><?= $age ? " · $age" : '' ?></td>
            <td class="num"><?= (int)$u['done'] ?> / <?= (int)$u['bookings'] ?></td><td><?= h($u['ref_by'] ?? '—') ?></td>
            <td class="small"><?= h(fmt_dt($u['last_active_at'], 'M j, g:i A')) ?></td><td><?= status_badge($u['status']) ?></td></tr>
        <?php endforeach; ?><?php if (!$list): ?><tr><td colspan="7" class="muted center">No customers found.</td></tr><?php endif; ?></tbody>
      </table></div>
      <?= pager($page, $total, $per) ?>
    <?php }, 'admin');
}

function page_admin_customer(int $id): void
{
    $admin = require_admin();
    $u = row("SELECT * FROM users WHERE id = ? AND role = 'customer'", [$id]) ?? abort(404);
    if (is_post()) {
        check_csrf();
        $act = input('act');
        $note = mb_substr(input('note'), 0, 500);
        if ($act === 'suspend') {
            q("UPDATE users SET status = 'suspended', suspend_reason = ? WHERE id = ?", [$note ?: null, $id]);
            q("UPDATE technicians SET availability = 'resting' WHERE user_id = ?", [$id]);
            admin_log('user.suspend', "user:$id", $note);
            flash('Account suspended. They are logged out and can\'t log in.');
        } elseif ($act === 'unsuspend') {
            q("UPDATE users SET status = 'active', suspend_reason = NULL WHERE id = ?", [$id]);
            admin_log('user.unsuspend', "user:$id");
            flash('Account reactivated.');
        } elseif ($act === 'violation' && $note !== '') {
            q('INSERT INTO violations (user_id, reason, created_by) VALUES (?,?,?)', [$id, $note, $admin['id']]);
            admin_log('violation.add', "user:$id", $note);
            flash('Violation recorded.');
        } elseif ($act === 'regen_code') {
            do { $code = new_code(7); } while (val('SELECT id FROM users WHERE referral_code = ?', [$code]));
            q('UPDATE users SET referral_code = ? WHERE id = ?', [$code, $id]);
            admin_log('user.regen_code', "user:$id", $code);
            flash('New referral code: ' . $code);
        } elseif ($act === 'delete' && input('confirm_email') === $u['email']) {
            if (val('SELECT COUNT(*) FROM bookings WHERE customer_id = ?', [$id]) || val('SELECT COUNT(*) FROM technicians WHERE user_id = ?', [$id])) {
                // Keep booking and money records; remove the personal data.
                q("UPDATE users SET full_name = 'Deleted user', email = CONCAT('deleted-', id, '@deleted.invalid'), phone = NULL, birth_date = NULL, password_hash = ?, status = 'suspended', suspend_reason = 'Deleted' WHERE id = ?", [password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $id]);
                q("UPDATE technicians SET status = 'suspended', availability = 'resting', gcash_number = NULL, gcash_name = NULL WHERE user_id = ?", [$id]);
                admin_log('user.anonymize', "user:$id");
                flash('Personal data deleted. Booking records were kept for accounting.');
            } else {
                q('DELETE FROM users WHERE id = ?', [$id]);
                admin_log('user.delete', "user:$id", $u['email']);
                flash('Account deleted.');
                redirect('/admin/customers');
            }
        } elseif ($act === 'delete') {
            flash('Type the account\'s email exactly to confirm deleting.', 'err');
        }
        redirect('/admin/customer/' . $id);
    }
    $bookings = rows('SELECT b.code, b.status, b.scheduled_at, b.total, s.name service, t.display_name tech FROM bookings b JOIN services s ON s.id = b.service_id JOIN technicians t ON t.id = b.technician_id WHERE b.customer_id = ? ORDER BY b.id DESC LIMIT 50', [$id]);
    $violations = rows('SELECT v.*, a.full_name admin FROM violations v JOIN users a ON a.id = v.created_by WHERE v.user_id = ? ORDER BY v.id DESC', [$id]);
    $techRatings = row("SELECT AVG(rv.rating) r, COUNT(*) n FROM reviews rv JOIN bookings b ON b.id = rv.booking_id WHERE b.customer_id = ? AND rv.direction = 'tech_to_customer'", [$id]);
    $referred = (int)val('SELECT COUNT(*) FROM users WHERE referred_by = ?', [$id]);
    $tech = row('SELECT id FROM technicians WHERE user_id = ?', [$id]);
    render($u['full_name'], function () use ($u, $bookings, $violations, $techRatings, $referred, $tech) { ?>
      <a class="back" href="/admin/customers">← Customers</a>
      <div class="head-row"><h1><?= h($u['full_name']) ?></h1><?= status_badge($u['status']) ?></div>
      <?php if ($u['suspend_reason']): ?><div class="flash err">Suspended: <?= h($u['suspend_reason']) ?></div><?php endif; ?>
      <div class="grid2">
        <section class="card"><h2>Details</h2>
          <dl class="dl">
            <dt>Email</dt><dd><?= h($u['email']) ?></dd><dt>Phone</dt><dd><?= h($u['phone']) ?></dd>
            <dt>Sex / birthday</dt><dd><?= h(ucfirst((string)$u['gender'])) ?> · <?= h($u['birth_date'] ?? '—') ?></dd>
            <dt>Referral code</dt><dd><?= h($u['referral_code']) ?> · <?= $referred ?> people joined with it</dd>
            <dt>Joined</dt><dd><?= h(fmt_dt($u['created_at'])) ?></dd><dt>Last active</dt><dd><?= h(fmt_dt($u['last_active_at'])) ?></dd>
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
              <label>Type <b><?= h($u['email']) ?></b> to confirm<input name="confirm_email" autocomplete="off"></label>
              <button class="btn danger">Delete permanently</button></form>
          </details>
          <h3>Violations</h3><?php if (!$violations): ?><p class="muted small">None.</p><?php endif; ?>
          <ul class="plain"><?php foreach ($violations as $v): ?><li><b><?= h(fmt_dt($v['created_at'], 'M j, Y')) ?></b> · <?= h($v['reason']) ?> <span class="muted small">by <?= h($v['admin']) ?></span></li><?php endforeach; ?></ul>
        </section>
      </div>
      <section class="card"><h2>Bookings</h2><div class="table-wrap"><table class="table"><?php foreach ($bookings as $b): ?><tr><td><a href="/admin/booking/<?= h($b['code']) ?>"><?= h($b['code']) ?></a></td><td><?= h($b['service']) ?></td><td><?= h($b['tech']) ?></td><td class="small"><?= h(fmt_dt($b['scheduled_at'], 'M j, g:i A')) ?></td><td><?= status_badge($b['status']) ?></td><td class="num"><?= peso($b['total']) ?></td></tr><?php endforeach; ?><?php if (!$bookings): ?><tr><td class="muted">No bookings.</td></tr><?php endif; ?></table></div></section>
    <?php }, 'admin');
}

function page_admin_bookings(): void
{
    require_admin();
    [$from, $to] = date_range();
    $where = ['DATE(b.scheduled_at) BETWEEN ? AND ?'];
    $p = [$from, $to];
    $status = input('status');
    if ($status === 'active') $where[] = "b.status IN ('pending','accepted','on_the_way','arrived','in_session')";
    elseif ($status) { $where[] = 'b.status = ?'; $p[] = $status; }
    if ($status === 'pending') { $where = ["b.status = 'pending'"]; $p = []; }
    $qtext = mb_substr(input('q'), 0, 40);
    if ($qtext) { $where[] = '(b.code = ? OR u.full_name LIKE ? OR t.display_name LIKE ?)'; array_push($p, strtoupper($qtext), "%$qtext%", "%$qtext%"); }
    $page = max(1, (int)input('page', '1'));
    $per = 50;
    $base = 'FROM bookings b JOIN users u ON u.id = b.customer_id JOIN technicians t ON t.id = b.technician_id JOIN services s ON s.id = b.service_id JOIN areas a ON a.id = b.area_id WHERE ' . implode(' AND ', $where);
    $total = (int)val("SELECT COUNT(*) $base", $p);
    $list = rows("SELECT b.*, u.full_name customer, t.display_name tech, s.name service, a.district $base ORDER BY b.scheduled_at DESC LIMIT $per OFFSET " . (($page - 1) * $per), $p);
    $statusSel = '<select name="status"><option value="">All statuses</option><option value="active"' . ($status === 'active' ? ' selected' : '') . '>Active (any)</option>';
    foreach (['pending', 'accepted', 'on_the_way', 'arrived', 'in_session', 'completed', 'cancelled', 'declined', 'expired'] as $s) $statusSel .= '<option value="' . $s . '"' . ($status === $s ? ' selected' : '') . '>' . ucfirst(str_replace('_', ' ', $s)) . '</option>';
    $statusSel .= '</select><input type="search" name="q" value="' . h($qtext) . '" placeholder="Code, customer or technician">';
    render('Bookings', function () use ($list, $from, $to, $statusSel, $total, $page, $per) { ?>
      <div class="head-row"><h1>Bookings</h1><span class="muted"><?= $total ?> found</span></div>
      <?php range_form($from, $to, $statusSel); ?>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Code</th><th>When</th><th>Service</th><th>Customer</th><th>Technician</th><th>Area</th><th>Status</th><th class="num">Total</th><th class="num">Commission</th></tr></thead>
        <tbody><?php foreach ($list as $b): ?>
          <tr><td><a href="/admin/booking/<?= h($b['code']) ?>"><code><?= h($b['code']) ?></code></a></td><td class="small"><?= h(fmt_dt($b['scheduled_at'], 'M j, g:i A')) ?></td><td><?= h($b['service']) ?> <span class="muted"><?= (int)$b['duration_min'] ?>m</span></td>
            <td><a href="/admin/customer/<?= (int)$b['customer_id'] ?>"><?= h($b['customer']) ?></a></td><td><a href="/admin/technician/<?= (int)$b['technician_id'] ?>"><?= h($b['tech']) ?></a></td><td><?= h($b['district']) ?></td>
            <td><?= status_badge($b['status']) ?></td><td class="num"><?= peso($b['total'] + $b['tip']) ?></td><td class="num"><?= peso($b['commission']) ?></td></tr>
        <?php endforeach; ?><?php if (!$list): ?><tr><td colspan="9" class="muted center">No bookings found.</td></tr><?php endif; ?></tbody>
      </table></div>
      <?= pager($page, $total, $per) ?>
    <?php }, 'admin');
}

function page_admin_booking(string $code): void
{
    $admin = require_admin();
    $b = load_booking($code) ?? abort(404);
    if (is_post()) {
        check_csrf();
        $act = input('act');
        $note = mb_substr(input('note'), 0, 500);
        if ($act === 'cancel') {
            $err = transition($b, 'cancelled', 'admin', (int)$admin['id'], $note ?: 'Cancelled by HaplosPH support');
            if (!$err) admin_log('booking.cancel', "booking:$code", $note);
            flash($err ?? 'Booking cancelled. Both sides were notified.', $err ? 'err' : 'ok');
        } elseif ($act === 'complete') {
            $err = transition($b, 'completed', 'admin', (int)$admin['id'], $note ?: 'Completed by admin');
            if (!$err) admin_log('booking.complete', "booking:$code", $note);
            flash($err ?? 'Marked completed.', $err ? 'err' : 'ok');
        } elseif ($act === 'note' && $note !== '') {
            booking_event((int)$b['id'], (int)$admin['id'], 'note', $note);
            admin_log('booking.note', "booking:$code", $note);
            flash('Note added to the timeline.');
        } elseif ($act === 'paid' && $b['payment_status'] === 'unpaid') {
            q("UPDATE bookings SET payment_status = 'paid' WHERE id = ?", [$b['id']]);
            booking_event((int)$b['id'], (int)$admin['id'], 'paid', $note);
            admin_log('booking.paid', "booking:$code", $note);
            flash('Marked as paid.');
        }
        redirect('/admin/booking/' . $code);
    }
    $msgs = rows('SELECT m.*, u.full_name FROM messages m JOIN users u ON u.id = m.sender_id WHERE m.booking_id = ? ORDER BY m.id', [$b['id']]);
    $reviews = rows('SELECT * FROM reviews WHERE booking_id = ?', [$b['id']]);
    render('Booking ' . $code, function () use ($b, $msgs, $reviews) { ?>
      <a class="back" href="/admin/bookings">← Bookings</a>
      <div class="head-row"><h1>Booking <code><?= h($b['code']) ?></code></h1><?= status_badge($b['status']) ?></div>
      <div class="grid2">
        <section class="card"><h2>Details</h2>
          <dl class="dl">
            <dt>Service</dt><dd><?= h($b['service_name']) ?>, <?= (int)$b['duration_min'] ?> min</dd>
            <dt>When</dt><dd><?= h(fmt_dt($b['scheduled_at'], 'l, M j, Y g:i A')) ?></dd>
            <dt>Customer</dt><dd><a href="/admin/customer/<?= (int)$b['customer_id'] ?>"><?= h($b['customer_name']) ?></a> · <?= h($b['customer_phone']) ?></dd>
            <dt>Technician</dt><dd><a href="/admin/technician/<?= (int)$b['technician_id'] ?>"><?= h($b['tech_name']) ?></a></dd>
            <dt>Address</dt><dd><?= h($b['address']) ?>, <?= h($b['district'] . ', ' . $b['province']) ?> · <?= h($b['distance_km']) ?> km</dd>
            <?php if ($b['notes']): ?><dt>Notes</dt><dd><?= h($b['notes']) ?></dd><?php endif; ?>
            <?php if ($b['cancel_reason']): ?><dt>Cancel reason</dt><dd><?= h($b['cancel_reason']) ?> (<?= h($b['cancelled_by']) ?>)</dd><?php endif; ?>
          </dl>
        </section>
        <section class="card"><h2>Money</h2>
          <table class="summary">
            <tr><td>Service price</td><td class="num"><?= peso($b['service_price']) ?></td></tr>
            <tr><td>Travel fee</td><td class="num"><?= peso($b['travel_fee']) ?></td></tr>
            <tr><td>Discount (HaplosPH-funded)</td><td class="num">−<?= peso($b['discount']) ?></td></tr>
            <tr class="total"><td>Customer pays</td><td class="num"><?= peso($b['total']) ?></td></tr>
            <tr><td>Tip</td><td class="num"><?= peso($b['tip']) ?></td></tr>
            <tr><td>Commission (<?= h((float)$b['commission_rate']) ?>%)</td><td class="num"><?= peso($b['commission']) ?></td></tr>
            <tr><td>Technician earns</td><td class="num"><?= peso($b['technician_earning'] + $b['tip']) ?></td></tr>
            <tr><td>HaplosPH net</td><td class="num"><?= peso($b['commission'] - $b['discount']) ?></td></tr>
          </table>
          <p><?= h(ucfirst($b['payment_method'])) ?> · <?= status_badge($b['payment_status']) ?> <?= $b['payout_id'] ? '· settled #' . (int)$b['payout_id'] : '' ?></p>
          <form method="post" class="form"><?= csrf_field() ?>
            <label>Note<input name="note" maxlength="500" placeholder="Reason or note for the timeline"></label>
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
        <section class="card"><h2>Timeline</h2><?php timeline($b); ?></section>
        <section class="card"><h2>Chat (read only)</h2>
          <?php if (!$msgs): ?><p class="muted small">No messages.</p><?php endif; ?>
          <div class="chat-log static"><?php foreach ($msgs as $m): ?><div class="msg<?= (int)$m['sender_id'] === (int)$b['tech_user_id'] ? ' theirs' : ' mine' ?>"><b><?= h((int)$m['sender_id'] === (int)$b['tech_user_id'] ? $b['tech_name'] : $m['full_name']) ?></b><?= h($m['body']) ?><small><?= h(fmt_dt($m['created_at'], 'M j g:i A')) ?></small></div><?php endforeach; ?></div>
          <?php foreach ($reviews as $r): ?><p><b><?= $r['direction'] === 'customer_to_tech' ? 'Customer rated technician' : 'Technician rated customer' ?>:</b> <?= stars((float)$r['rating']) ?> <?= h($r['comment']) ?></p><?php endforeach; ?>
        </section>
      </div>
    <?php }, 'admin');
}

function page_admin_reports(): void
{
    require_admin();
    if (is_post()) {
        check_csrf();
        $r = row('SELECT * FROM reports WHERE id = ?', [(int)input('id')]);
        if ($r) {
            $note = mb_substr(input('note'), 0, 500);
            q("UPDATE reports SET status = 'resolved', admin_note = ?, resolved_at = NOW() WHERE id = ?", [$note ?: null, $r['id']]);
            if ($note) notify((int)$r['user_id'], 'Update on your report', $note, '/activity');
            admin_log('report.resolve', "report:{$r['id']}", $note);
            flash('Report resolved.');
        }
        redirect('/admin/reports' . (input('show') ? '?show=' . urlencode(input('show')) : ''));
    }
    $show = input('show', 'open');
    $list = rows('SELECT r.*, u.full_name, u.email, u.phone, b.code FROM reports r JOIN users u ON u.id = r.user_id LEFT JOIN bookings b ON b.id = r.booking_id WHERE r.status = ? ORDER BY (r.body LIKE \'[SOS]%\') DESC, r.id DESC LIMIT 200', [$show === 'resolved' ? 'resolved' : 'open']);
    render('Reports', function () use ($list, $show) { ?>
      <h1>Problem reports</h1>
      <nav class="tabs"><a href="?show=open"<?= $show !== 'resolved' ? ' class="on"' : '' ?>>Open</a><a href="?show=resolved"<?= $show === 'resolved' ? ' class="on"' : '' ?>>Resolved</a></nav>
      <?php if (!$list): ?><div class="empty"><p>No <?= h($show) ?> reports.</p></div><?php endif; ?>
      <div class="stack"><?php foreach ($list as $r): $sos = str_starts_with($r['body'], '[SOS]'); ?>
        <article class="card<?= $sos ? ' sos-card' : '' ?>">
          <div class="head-row"><b><?= $sos ? '🚨 SOS · ' : '' ?><?= h($r['full_name']) ?></b><span class="muted small"><?= h(fmt_dt($r['created_at'])) ?></span></div>
          <p class="small muted"><?= h($r['email']) ?> · <?= h($r['phone']) ?><?= $r['code'] ? ' · booking <a href="/admin/booking/' . h($r['code']) . '">' . h($r['code']) . '</a>' : '' ?></p>
          <p class="pre"><?= h($r['body']) ?></p>
          <?php if ($r['status'] === 'open'): ?>
            <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input name="note" placeholder="Reply to the user (optional)" maxlength="500"><button class="btn sm">Resolve</button></form>
          <?php else: ?><p class="small"><b>Resolved <?= h(fmt_dt($r['resolved_at'])) ?></b><?= $r['admin_note'] ? ': ' . h($r['admin_note']) : '' ?></p><?php endif; ?>
        </article>
      <?php endforeach; ?></div>
    <?php }, 'admin');
}

/** Weekly cash settlements: what each technician owes HaplosPH (or is owed) for completed, unsettled bookings. */
function page_admin_settlements(): void
{
    $admin = require_admin();
    $until = input('until', date('Y-m-d', strtotime('last sunday')));
    if (!strtotime($until)) $until = date('Y-m-d');
    if (is_post()) {
        check_csrf();
        if (input('act') === 'create') {
            $tid = (int)input('technician_id');
            $books = rows("SELECT * FROM bookings WHERE technician_id = ? AND status = 'completed' AND payout_id IS NULL AND DATE(completed_at) <= ?", [$tid, $until]);
            if ($books) {
                $amount = array_sum(array_map('settlement_amount', $books));
                db()->beginTransaction();
                q('INSERT INTO payouts (technician_id, period_start, period_end, bookings_count, amount, created_by) VALUES (?,?,?,?,?,?)', [$tid, substr(min(array_column($books, 'completed_at')), 0, 10), $until, count($books), $amount, $admin['id']]);
                $pid = (int)db()->lastInsertId();
                q("UPDATE bookings SET payout_id = ? WHERE technician_id = ? AND status = 'completed' AND payout_id IS NULL AND DATE(completed_at) <= ?", [$pid, $tid, $until]);
                db()->commit();
                admin_log('settlement.create', "payout:$pid", peso($amount));
                flash('Settlement #' . $pid . ' created.');
            }
        } elseif (input('act') === 'paid') {
            $p = row("SELECT * FROM payouts WHERE id = ? AND status = 'pending'", [(int)input('id')]);
            $ref = mb_substr(input('reference'), 0, 80);
            if ($p && $ref !== '') {
                q("UPDATE payouts SET status = 'paid', reference = ?, paid_at = NOW() WHERE id = ?", [$ref, $p['id']]);
                $tu = (int)val('SELECT user_id FROM technicians WHERE id = ?', [$p['technician_id']]);
                notify($tu, 'Weekly settlement done', ((float)$p['amount'] >= 0 ? 'HaplosPH sent you ' : 'Your payment to HaplosPH was received: ') . peso(abs((float)$p['amount'])) . ' · ref ' . $ref, '/tech/earnings');
                admin_log('settlement.paid', "payout:{$p['id']}", $ref);
                flash('Settlement marked as settled.');
            } else {
                flash('Enter the GCash reference number.', 'err');
            }
        }
        redirect('/admin/settlements?until=' . urlencode($until));
    }
    $open = [];
    foreach (rows("SELECT b.*, t.display_name, t.gcash_number, t.gcash_name FROM bookings b JOIN technicians t ON t.id = b.technician_id WHERE b.status = 'completed' AND b.payout_id IS NULL AND DATE(b.completed_at) <= ?", [$until]) as $b) {
        $id = (int)$b['technician_id'];
        $open[$id] ??= ['name' => $b['display_name'], 'gcash' => $b['gcash_number'], 'gname' => $b['gcash_name'], 'n' => 0, 'amount' => 0.0, 'gross' => 0.0];
        $open[$id]['n']++;
        $open[$id]['amount'] += settlement_amount($b);
        $open[$id]['gross'] += $b['total'] + $b['tip'];
    }
    $recent = rows('SELECT p.*, t.display_name FROM payouts p JOIN technicians t ON t.id = p.technician_id ORDER BY p.status = \'paid\', p.id DESC LIMIT 100');
    render('Settlements', function () use ($open, $recent, $until) { ?>
      <h1>Settlements</h1>
      <p class="muted">Customers pay technicians in cash, so each technician sends HaplosPH its commission minus any HaplosPH-funded discount. A positive amount means HaplosPH pays the technician.</p>
      <form class="filters" method="get"><label>Completed up to<input type="date" name="until" value="<?= h($until) ?>"></label><button class="btn sm">Show</button></form>
      <section class="card"><h2>Not yet settled</h2>
        <div class="table-wrap"><table class="table">
          <thead><tr><th>Technician</th><th>GCash</th><th class="num">Jobs</th><th class="num">Collected from customers</th><th class="num">Balance</th><th></th></tr></thead>
          <tbody><?php foreach ($open as $tid => $o): ?>
            <tr><td><a href="/admin/technician/<?= $tid ?>"><?= h($o['name']) ?></a></td><td class="small"><?= h($o['gname']) ?><br><?= h($o['gcash']) ?></td><td class="num"><?= $o['n'] ?></td><td class="num"><?= peso($o['gross']) ?></td>
              <td class="num"><b class="<?= $o['amount'] < 0 ? 'err-text' : 'good-text' ?>"><?= $o['amount'] < 0 ? 'Owes ' . peso(-$o['amount']) : 'Pay ' . peso($o['amount']) ?></b></td>
              <td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="create"><input type="hidden" name="technician_id" value="<?= $tid ?>"><button class="btn sm">Create settlement</button></form></td></tr>
          <?php endforeach; ?><?php if (!$open): ?><tr><td colspan="6" class="muted center">Everything up to this date is settled.</td></tr><?php endif; ?></tbody>
        </table></div>
      </section>
      <section class="card"><h2>Settlements</h2>
        <div class="table-wrap"><table class="table">
          <thead><tr><th>#</th><th>Technician</th><th>Period</th><th class="num">Jobs</th><th class="num">Amount</th><th>Status</th><th></th></tr></thead>
          <tbody><?php foreach ($recent as $p): ?>
            <tr><td><?= (int)$p['id'] ?></td><td><?= h($p['display_name']) ?></td><td class="small"><?= h($p['period_start']) ?> → <?= h($p['period_end']) ?></td><td class="num"><?= (int)$p['bookings_count'] ?></td>
              <td class="num"><?= (float)$p['amount'] < 0 ? 'Tech owes ' . peso(-$p['amount']) : 'Pay ' . peso($p['amount']) ?></td><td><?= status_badge($p['status'] === 'paid' ? 'paid' : 'pending') ?><?= $p['reference'] ? '<br><span class="small muted">ref ' . h($p['reference']) . '</span>' : '' ?></td>
              <td><?php if ($p['status'] === 'pending'): ?><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="paid"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input name="reference" placeholder="GCash ref no." required class="tiny"><button class="btn sm">Settled</button></form><?php endif; ?></td></tr>
          <?php endforeach; ?><?php if (!$recent): ?><tr><td colspan="7" class="muted center">No settlements yet.</td></tr><?php endif; ?></tbody>
        </table></div>
      </section>
    <?php }, 'admin');
}

function page_admin_services(): void
{
    require_admin();
    if (is_post()) {
        check_csrf();
        $id = (int)input('id');
        $name = mb_substr(input('name'), 0, 100);
        $min = (float)input('min_price');
        $max = (float)input('max_price');
        $cat = (int)input('category_id');
        if ($name === '' || $min < 0 || $max < $min || !val('SELECT id FROM service_categories WHERE id = ?', [$cat])) {
            flash('Check the name, category and price range (max must be at least min).', 'err');
        } elseif ($id) {
            q('UPDATE services SET category_id = ?, name = ?, description = ?, min_price = ?, max_price = ?, active = ?, sort_order = ? WHERE id = ?', [$cat, $name, input('description') ?: null, $min, $max, input('active') ? 1 : 0, (int)input('sort_order'), $id]);
            admin_log('service.update', "service:$id", "$name $min-$max");
            flash('Service saved.');
        } else {
            try {
                q('INSERT INTO services (category_id, name, description, min_price, max_price, sort_order) VALUES (?,?,?,?,?,?)', [$cat, $name, input('description') ?: null, $min, $max, (int)input('sort_order')]);
                admin_log('service.create', $name);
                flash('Service added.');
            } catch (PDOException) {
                flash('A service with that name already exists.', 'err');
            }
        }
        redirect('/admin/services');
    }
    $cats = rows('SELECT * FROM service_categories ORDER BY sort_order');
    $list = rows('SELECT s.*, c.name cat, (SELECT COUNT(DISTINCT technician_id) FROM technician_services ts WHERE ts.service_id = s.id) techs FROM services s JOIN service_categories c ON c.id = s.category_id ORDER BY c.sort_order, s.sort_order');
    render('Services', function () use ($cats, $list) {
        // A <form> can't sit inside a <tr>, so each row's inputs point at a form outside the table with form="...".
        $catSel = function (int $sel, string $f) use ($cats) { $o = '<select name="category_id" form="' . $f . '">'; foreach ($cats as $c) $o .= '<option value="' . (int)$c['id'] . '"' . ((int)$c['id'] === $sel ? ' selected' : '') . '>' . h($c['name']) . '</option>'; return $o . '</select>'; }; ?>
      <h1>Services &amp; price ranges</h1>
      <p class="muted">Technicians set their own price within each range.</p>
      <?php foreach ($list as $s): ?><form method="post" id="svc<?= (int)$s['id'] ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"></form><?php endforeach; ?>
      <form method="post" id="svcnew"><?= csrf_field() ?></form>
      <div class="table-wrap"><table class="table edit">
        <thead><tr><th>Category</th><th>Name</th><th>Description</th><th class="num">Min ₱</th><th class="num">Max ₱</th><th>Order</th><th>On</th><th>Techs</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($list as $s): $f = 'svc' . (int)$s['id']; ?>
          <tr><td><?= $catSel((int)$s['category_id'], $f) ?></td><td><input form="<?= $f ?>" name="name" value="<?= h($s['name']) ?>" required></td><td><input form="<?= $f ?>" name="description" value="<?= h($s['description']) ?>"></td>
            <td><input form="<?= $f ?>" type="number" name="min_price" value="<?= h((float)$s['min_price']) ?>" step="10" class="tiny"></td><td><input form="<?= $f ?>" type="number" name="max_price" value="<?= h((float)$s['max_price']) ?>" step="10" class="tiny"></td>
            <td><input form="<?= $f ?>" type="number" name="sort_order" value="<?= (int)$s['sort_order'] ?>" class="tiny"></td><td><input form="<?= $f ?>" type="checkbox" name="active" value="1" <?= $s['active'] ? 'checked' : '' ?>></td><td class="num"><?= (int)$s['techs'] ?></td><td><button form="<?= $f ?>" class="btn sm">Save</button></td></tr>
        <?php endforeach; ?>
          <tr class="new"><td><?= $catSel(0, 'svcnew') ?></td><td><input form="svcnew" name="name" placeholder="New service" required></td><td><input form="svcnew" name="description"></td>
            <td><input form="svcnew" type="number" name="min_price" value="300" step="10" class="tiny"></td><td><input form="svcnew" type="number" name="max_price" value="2000" step="10" class="tiny"></td><td><input form="svcnew" type="number" name="sort_order" value="99" class="tiny"></td><td></td><td></td><td><button form="svcnew" class="btn sm">Add</button></td></tr>
        </tbody>
      </table></div>
    <?php }, 'admin');
}

function page_admin_areas(): void
{
    require_admin();
    if (is_post()) {
        check_csrf();
        if (input('act') === 'toggle') {
            q('UPDATE areas SET active = 1 - active WHERE id = ?', [(int)input('id')]);
            admin_log('area.toggle', 'area:' . (int)input('id'));
        } else {
            $prov = clean_name(input('province'));
            $dist = clean_name(input('district'));
            $lat = (float)input('lat');
            $lng = (float)input('lng');
            if ($prov && $dist && $lat >= 4 && $lat <= 22 && $lng >= 116 && $lng <= 127) {
                try {
                    q('INSERT INTO areas (province, district, lat, lng) VALUES (?,?,?,?)', [$prov, $dist, $lat, $lng]);
                    admin_log('area.create', "$dist, $prov");
                    flash('Area added.');
                } catch (PDOException) { flash('That area already exists.', 'err'); }
            } else {
                flash('Enter province, city and coordinates inside the Philippines (copy them from Google Maps).', 'err');
            }
        }
        redirect('/admin/areas');
    }
    $list = rows('SELECT a.*, (SELECT COUNT(*) FROM technicians t WHERE t.area_id = a.id) techs FROM areas a ORDER BY province, district');
    render('Service areas', function () use ($list) { ?>
      <h1>Service areas</h1>
      <form method="post" class="card filters"><?= csrf_field() ?>
        <input name="province" placeholder="Province" required><input name="district" placeholder="City / municipality" required>
        <input name="lat" placeholder="Latitude e.g. 13.94" required class="tiny"><input name="lng" placeholder="Longitude e.g. 121.16" required class="tiny"><button class="btn sm">Add area</button>
      </form>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Province</th><th>City / municipality</th><th>Coordinates</th><th class="num">Technicians</th><th>Status</th><th></th></tr></thead>
        <tbody><?php foreach ($list as $a): ?><tr><td><?= h($a['province']) ?></td><td><?= h($a['district']) ?></td><td class="small"><?= h($a['lat']) ?>, <?= h($a['lng']) ?></td><td class="num"><?= (int)$a['techs'] ?></td><td><?= status_badge($a['active'] ? 'active' : 'suspended') ?></td>
          <td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="link small"><?= $a['active'] ? 'Turn off' : 'Turn on' ?></button></form></td></tr><?php endforeach; ?></tbody>
      </table></div>
    <?php }, 'admin');
}

const EDITABLE_SETTINGS = [
    'commission_rate' => ['Commission (% of service price)', 0, 60],
    'travel_base_fee' => ['Base travel fee (₱)', 0, 1000],
    'travel_fee_per_km' => ['Travel fee per km after 2 km (₱)', 0, 200],
    'accept_timeout_minutes' => ['Minutes a technician has to accept', 3, 120],
    'auto_resting_after_missed' => ['Set technician to Resting after this many missed requests (0 = never)', 0, 20],
    'min_booking_lead_minutes' => ['Earliest booking, minutes from now', 0, 600],
    'first_booking_discount' => ['First-booking discount (₱, 0 = off)', 0, 2000],
];

function page_admin_settings(): void
{
    $admin = require_admin();
    if (is_post()) {
        check_csrf();
        if (input('act') === 'settings') {
            foreach (EDITABLE_SETTINGS as $k => [$label, $min, $max]) {
                $v = (float)input($k);
                if ($v < $min || $v > $max) { flash("$label must be between $min and $max.", 'err'); redirect('/admin/settings'); }
                q('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, (string)$v]);
            }
            $email = clean_email(input('support_email'));
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) q("INSERT INTO settings (name, value) VALUES ('support_email', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [$email]);
            admin_log('settings.update');
            flash('Settings saved. New bookings use the new numbers; existing bookings keep theirs.');
        } elseif (input('act') === 'add_admin') {
            $name = clean_name(input('full_name'));
            $email = clean_email(input('email'));
            $pass = input('password');
            if (mb_strlen($name) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 10) {
                flash('Enter a name, a valid email and a password of 10+ characters.', 'err');
            } elseif (val('SELECT id FROM users WHERE email = ?', [$email])) {
                flash('That email already has an account.', 'err');
            } else {
                q("INSERT INTO users (full_name, email, password_hash, role, referral_code) VALUES (?,?,?,'admin',?)", [$name, $email, password_hash($pass, PASSWORD_DEFAULT), new_code(7)]);
                admin_log('admin.create', $email);
                flash("Staff account for $name created. Share the password with them privately.");
            }
        } elseif (input('act') === 'remove_admin') {
            $id = (int)input('id');
            if ($id === (int)$admin['id']) flash('You can\'t remove your own admin access.', 'err');
            else { q("UPDATE users SET status = 'suspended' WHERE id = ? AND role = 'admin'", [$id]); admin_log('admin.disable', "user:$id"); flash('Staff account disabled.'); }
        }
        redirect('/admin/settings');
    }
    $admins = rows("SELECT * FROM users WHERE role = 'admin' ORDER BY id");
    render('Settings', function () use ($admins, $admin) { ?>
      <h1>Settings &amp; staff</h1>
      <div class="grid2">
        <form method="post" class="card form"><?= csrf_field() ?><input type="hidden" name="act" value="settings">
          <h2>Booking rules &amp; fees</h2>
          <?php foreach (EDITABLE_SETTINGS as $k => [$label, $min, $max]): ?>
            <label><?= h($label) ?><input type="number" name="<?= $k ?>" value="<?= h(setting($k)) ?>" min="<?= $min ?>" max="<?= $max ?>" step="any" required></label>
          <?php endforeach; ?>
          <label>Support email<input type="email" name="support_email" value="<?= h(setting('support_email')) ?>"></label>
          <button class="btn">Save settings</button>
        </form>
        <section class="card">
          <h2>Staff accounts</h2>
          <table class="table"><?php foreach ($admins as $a): ?><tr><td><?= h($a['full_name']) ?><br><span class="small muted"><?= h($a['email']) ?></span></td><td><?= status_badge($a['status']) ?></td>
            <td><?php if ((int)$a['id'] !== (int)$admin['id'] && $a['status'] === 'active'): ?><form method="post" data-confirm="Disable this staff account?"><?= csrf_field() ?><input type="hidden" name="act" value="remove_admin"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="link small danger">Disable</button></form><?php endif; ?></td></tr><?php endforeach; ?></table>
          <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="act" value="add_admin">
            <h3>Add staff</h3>
            <label>Full name<input name="full_name" required></label>
            <label>Email<input type="email" name="email" required data-nospace></label>
            <label>Temporary password (10+ characters)<input type="password" name="password" minlength="10" required autocomplete="new-password"></label>
            <button class="btn ghost">Create staff account</button>
          </form>
        </section>
      </div>
    <?php }, 'admin');
}

function page_admin_log(): void
{
    require_admin();
    $list = rows('SELECT l.*, u.full_name FROM admin_log l JOIN users u ON u.id = l.admin_id ORDER BY l.id DESC LIMIT 300');
    render('Activity log', function () use ($list) { ?>
      <h1>Staff activity log</h1>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>When</th><th>Staff</th><th>Action</th><th>Target</th><th>Note</th></tr></thead>
        <tbody><?php foreach ($list as $l): ?><tr><td class="small"><?= h(fmt_dt($l['created_at'])) ?></td><td><?= h($l['full_name']) ?></td><td><code><?= h($l['action']) ?></code></td><td class="small"><?= h($l['target']) ?></td><td class="small"><?= h($l['note']) ?></td></tr><?php endforeach; ?>
        <?php if (!$list): ?><tr><td colspan="5" class="muted center">Nothing yet.</td></tr><?php endif; ?></tbody>
      </table></div>
    <?php }, 'admin');
}
