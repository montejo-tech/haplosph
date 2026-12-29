<?php
// List of bookings
// Address: /admin/bookings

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
$total = (int)get_value("SELECT COUNT(*) $base", $p);
$list = get_all("SELECT b.*, u.full_name customer, t.display_name tech, s.name service, a.district $base ORDER BY b.scheduled_at DESC LIMIT $per OFFSET " . (($page - 1) * $per), $p);
$statusSel = '<select name="status"><option value="">All statuses</option><option value="active"' . ($status === 'active' ? ' selected' : '') . '>Active (any)</option>';
foreach (['pending', 'accepted', 'on_the_way', 'arrived', 'in_session', 'completed', 'cancelled', 'declined', 'expired'] as $s) $statusSel .= '<option value="' . $s . '"' . ($status === $s ? ' selected' : '') . '>' . ucfirst(str_replace('_', ' ', $s)) . '</option>';
$statusSel .= '</select><input type="search" name="q" value="' . e($qtext) . '" placeholder="Code, customer or technician">';

show_header('Bookings', 'admin');
?>
<div class="head-row"><h1>Bookings</h1><span class="muted"><?= $total ?> found</span></div>
<?php range_form($from, $to, $statusSel); ?>
<div class="table-wrap"><table class="table">
  <thead><tr><th>Code</th><th>When</th><th>Service</th><th>Customer</th><th>Technician</th><th>Area</th><th>Status</th><th class="num">Total</th><th class="num">Commission</th></tr></thead>
  <tbody><?php foreach ($list as $b): ?>
    <tr><td><a href="/admin/booking/<?= e($b['code']) ?>"><code><?= e($b['code']) ?></code></a></td><td class="small"><?= e(show_date($b['scheduled_at'], 'M j, g:i A')) ?></td><td><?= e($b['service']) ?> <span class="muted"><?= (int)$b['duration_min'] ?>m</span></td>
      <td><a href="/admin/customer/<?= (int)$b['customer_id'] ?>"><?= e($b['customer']) ?></a></td><td><a href="/admin/technician/<?= (int)$b['technician_id'] ?>"><?= e($b['tech']) ?></a></td><td><?= e($b['district']) ?></td>
      <td><?= status_badge($b['status']) ?></td><td class="num"><?= peso($b['total'] + $b['tip']) ?></td><td class="num"><?= peso($b['commission']) ?></td></tr>
  <?php endforeach; ?><?php if (!$list): ?><tr><td colspan="9" class="muted center">No bookings found.</td></tr><?php endif; ?></tbody>
</table></div>
<?= pager($page, $total, $per) ?>
<?php show_footer('admin');
