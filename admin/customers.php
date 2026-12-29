<?php
// List of customers
// Address: /admin/customers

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
$total = (int)get_value('SELECT COUNT(*) FROM users u WHERE ' . implode(' AND ', $where), $p);
$list = get_all('SELECT u.*, (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = u.id) bookings, (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = u.id AND b.status = \'completed\') done,
                (SELECT COUNT(*) FROM technicians t WHERE t.user_id = u.id) is_tech, r.referral_code ref_by
              FROM users u LEFT JOIN users r ON r.id = u.referred_by WHERE ' . implode(' AND ', $where) . ' ORDER BY u.created_at DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $p);

show_header('Customers', 'admin');
?>
<div class="head-row"><h1>Customers</h1><span class="muted"><?= $total ?> found</span></div>
<form class="filters" method="get">
  <input type="search" name="q" value="<?= e($qtext) ?>" placeholder="Name, email, phone or code">
  <select name="gender"><option value="">Any sex</option><option value="female" <?= input('gender') === 'female' ? 'selected' : '' ?>>Female</option><option value="male" <?= input('gender') === 'male' ? 'selected' : '' ?>>Male</option></select>
  <select name="age"><option value="">Any age</option><?php foreach (['18-24', '25-34', '35-44', '45-54', '55-'] as $a): ?><option value="<?= $a ?>" <?= input('age') === $a ? 'selected' : '' ?>><?= str_ends_with($a, '-') ? rtrim($a, '-') . '+' : $a ?></option><?php endforeach; ?></select>
  <select name="active"><option value="">Any last activity</option><option value="1" <?= input('active') === '1' ? 'selected' : '' ?>>Active today</option><option value="7" <?= input('active') === '7' ? 'selected' : '' ?>>Last 7 days</option><option value="30" <?= input('active') === '30' ? 'selected' : '' ?>>Last 30 days</option><option value="idle" <?= input('active') === 'idle' ? 'selected' : '' ?>>Inactive 30+ days</option></select>
  <select name="status"><option value="">Any status</option><option value="active" <?= input('status') === 'active' ? 'selected' : '' ?>>Active</option><option value="suspended" <?= input('status') === 'suspended' ? 'selected' : '' ?>>Suspended</option></select>
  <button class="btn sm">Filter</button>
</form>
<div class="table-wrap"><table class="table">
  <thead><tr><th>Name</th><th>Contact</th><th>Sex / age</th><th class="num">Bookings</th><th>Referred by</th><th>Last active</th><th>Status</th></tr></thead>
  <tbody><?php foreach ($list as $u): $age = $u['birth_date'] ? date_diff(date_create($u['birth_date']), date_create())->y : null; ?>
    <tr><td><a href="/admin/customer/<?= (int)$u['id'] ?>"><b><?= e($u['full_name']) ?></b></a><?= $u['is_tech'] ? ' <span class="badge info">Technician</span>' : '' ?><br><span class="muted small">Code <?= e($u['referral_code']) ?> · joined <?= e(show_date($u['created_at'], 'M j, Y')) ?></span></td>
      <td class="small"><?= e($u['email']) ?><br><?= e($u['phone']) ?></td><td><?= e(ucfirst((string)$u['gender'])) ?><?= $age ? " · $age" : '' ?></td>
      <td class="num"><?= (int)$u['done'] ?> / <?= (int)$u['bookings'] ?></td><td><?= e($u['ref_by'] ?? '—') ?></td>
      <td class="small"><?= e(show_date($u['last_active_at'], 'M j, g:i A')) ?></td><td><?= status_badge($u['status']) ?></td></tr>
  <?php endforeach; ?><?php if (!$list): ?><tr><td colspan="7" class="muted center">No customers found.</td></tr><?php endif; ?></tbody>
</table></div>
<?= pager($page, $total, $per) ?>
<?php show_footer('admin');
