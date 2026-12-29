<?php
// Admin home: totals and what needs attention
// Address: /admin

require_admin();
[$from, $to] = date_range();
$p = [$from, $to];
$k = get_one("SELECT COUNT(*) total,
            SUM(status = 'completed') completed,
            SUM(status IN ('cancelled','declined','expired')) lost,
            SUM(status IN ('pending','accepted','on_the_way','arrived','in_session')) active,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN total + tip END), 0) gross,
            COALESCE(SUM(CASE WHEN status = 'completed' THEN commission - discount END), 0) net
          FROM bookings WHERE DATE(scheduled_at) BETWEEN ? AND ?", $p);
$daily = get_all("SELECT DATE(scheduled_at) d, COUNT(*) n, COALESCE(SUM(CASE WHEN status = 'completed' THEN total END), 0) gross FROM bookings WHERE DATE(scheduled_at) BETWEEN ? AND ? GROUP BY d ORDER BY d", $p);
$topTech = get_all("SELECT t.id, t.display_name, COUNT(*) n, SUM(b.total) gross FROM bookings b JOIN technicians t ON t.id = b.technician_id WHERE b.status = 'completed' AND DATE(b.scheduled_at) BETWEEN ? AND ? GROUP BY t.id ORDER BY n DESC LIMIT 7", $p);
$topArea = get_all("SELECT a.district, COUNT(*) n FROM bookings b JOIN areas a ON a.id = b.area_id WHERE DATE(b.scheduled_at) BETWEEN ? AND ? GROUP BY a.id ORDER BY n DESC LIMIT 7", $p);
$topSvc = get_all("SELECT s.name, COUNT(*) n, SUM(b.total) gross FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.status = 'completed' AND DATE(b.scheduled_at) BETWEEN ? AND ? GROUP BY s.id ORDER BY gross DESC LIMIT 7", $p);
$queue = [
    'Technicians to review' => [(int)get_value("SELECT COUNT(*) FROM technicians WHERE status = 'pending'"), '/admin/technicians?status=pending'],
    'Photos to check' => [(int)get_value("SELECT COUNT(*) FROM technician_files f JOIN technicians t ON t.id = f.technician_id WHERE f.status = 'pending' AND f.kind IN ('gallery','certificate') AND t.status = 'approved'"), '/admin/technicians?photos=1'],
    'Open reports' => [(int)get_value("SELECT COUNT(*) FROM reports WHERE status = 'open'"), '/admin/reports'],
    'Waiting for technician' => [(int)get_value("SELECT COUNT(*) FROM bookings WHERE status = 'pending'"), '/admin/bookings?status=pending'],
];
$sos = (int)get_value("SELECT COUNT(*) FROM reports WHERE status = 'open' AND body LIKE '[SOS]%'");
$counts = get_one("SELECT (SELECT COUNT(*) FROM users WHERE role = 'customer') customers, (SELECT COUNT(*) FROM technicians WHERE status = 'approved') techs, (SELECT COUNT(*) FROM technicians WHERE status = 'approved' AND availability = 'ready') ready");

show_header('Dashboard', 'admin');
$max = max(1, ...array_map(fn($d) => (float)$d['gross'], $daily ?: [['gross' => 0]]));
?>
<div class="head-row"><h1>Dashboard</h1><span class="muted"><?= e(date('l, M j, Y')) ?></span></div>
<?php if ($sos): ?><a class="flash err big" href="/admin/reports">🚨 <?= $sos ?> open SOS alert<?= $sos > 1 ? 's' : '' ?>. Handle now →</a><?php endif; ?>
<div class="queue"><?php foreach ($queue as $label => [$n, $link]): ?><a class="qitem<?= $n ? ' hot' : '' ?>" href="<?= $link ?>"><b><?= $n ?></b><?= e($label) ?></a><?php endforeach; ?></div>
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
    <div class="bars"><?php foreach ($daily as $d): ?><div class="bar" title="<?= e(date('M j', strtotime($d['d']))) ?>: <?= e(peso($d['gross'])) ?>, <?= (int)$d['n'] ?> bookings"><span style="height:<?= round((float)$d['gross'] / $max * 100) ?>%"></span><small><?= date('M j', strtotime($d['d'])) ?></small></div><?php endforeach; ?></div>
  </section>
  <section class="card"><h2>Top technicians</h2><table class="table"><?php foreach ($topTech as $i => $r): ?><tr><td><?= $i + 1 ?>.</td><td><a href="/admin/technician/<?= (int)$r['id'] ?>"><?= e($r['display_name']) ?></a></td><td class="num"><?= plural((int)$r['n'], 'job') ?></td><td class="num"><?= peso($r['gross']) ?></td></tr><?php endforeach; ?><?php if (!$topTech): ?><tr><td class="muted">No completed jobs yet.</td></tr><?php endif; ?></table></section>
  <section class="card"><h2>Top services by revenue</h2><table class="table"><?php foreach ($topSvc as $r): ?><tr><td><?= e($r['name']) ?></td><td class="num"><?= (int)$r['n'] ?></td><td class="num"><?= peso($r['gross']) ?></td></tr><?php endforeach; ?><?php if (!$topSvc): ?><tr><td class="muted">—</td></tr><?php endif; ?></table></section>
  <section class="card"><h2>Busiest areas</h2><table class="table"><?php foreach ($topArea as $r): ?><tr><td><?= e($r['district']) ?></td><td class="num"><?= plural((int)$r['n'], 'booking') ?></td></tr><?php endforeach; ?><?php if (!$topArea): ?><tr><td class="muted">—</td></tr><?php endif; ?></table></section>
</div>
<?php show_footer('admin');
