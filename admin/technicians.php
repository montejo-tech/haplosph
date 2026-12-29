<?php
// List of technicians
// Address: /admin/technicians

require_admin();
$status = input('status');
$qtext = mb_substr(input('q'), 0, 60);
$where = ['1=1'];
$p = [];
if ($status) { $where[] = 't.status = ?'; $p[] = $status; }
if (input('photos')) $where[] = "EXISTS (SELECT 1 FROM technician_files f WHERE f.technician_id = t.id AND f.status = 'pending' AND f.kind IN ('gallery','certificate'))";
if ($qtext) { $where[] = '(t.display_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)'; array_push($p, "%$qtext%", "%$qtext%", "%$qtext%"); }
if (in_array(input('gender'), ['male', 'female'], true)) { $where[] = 't.gender = ?'; $p[] = input('gender'); }
$list = get_all("SELECT t.*, u.email, u.phone, u.status ustatus, u.last_active_at, a.district,
                (SELECT COUNT(*) FROM technician_files f WHERE f.technician_id = t.id AND f.status = 'pending') pending_files,
                (SELECT COUNT(*) FROM violations v WHERE v.user_id = t.user_id) violations
              FROM technicians t JOIN users u ON u.id = t.user_id JOIN areas a ON a.id = t.area_id
              WHERE " . implode(' AND ', $where) . " ORDER BY FIELD(t.status,'pending','changes_requested','approved','draft','suspended','rejected'), t.created_at DESC LIMIT 300", $p);
$thumbs = thumbnails(array_map(fn($t) => (int)$t['id'], $list));

show_header('Technicians', 'admin');
?>
<h1>Technicians</h1>
<form class="filters" method="get">
  <input type="search" name="q" value="<?= e($qtext) ?>" placeholder="Name, email or phone">
  <select name="status"><option value="">All statuses</option><?php foreach (['pending', 'changes_requested', 'approved', 'draft', 'suspended', 'rejected'] as $s): ?><option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $s)) ?></option><?php endforeach; ?></select>
  <select name="gender"><option value="">Any gender</option><option value="female" <?= input('gender') === 'female' ? 'selected' : '' ?>>Female</option><option value="male" <?= input('gender') === 'male' ? 'selected' : '' ?>>Male</option></select>
  <label class="check"><input type="checkbox" name="photos" value="1" <?= input('photos') ? 'checked' : '' ?>> Has photos to check</label>
  <button class="btn sm">Filter</button>
</form>
<div class="table-wrap"><table class="table">
  <thead><tr><th></th><th>Name</th><th>Status</th><th>Area</th><th class="num">Rating</th><th class="num">Orders</th><th>To check</th><th>Last active</th></tr></thead>
  <tbody><?php foreach ($list as $t): ?>
    <tr><td><img class="mini" src="<?= e(file_url($thumbs[(int)$t['id']] ?? null)) ?>" alt=""></td>
      <td><a href="/admin/technician/<?= (int)$t['id'] ?>"><b><?= e($t['display_name']) ?></b></a><br><span class="muted small"><?= e($t['email']) ?></span></td>
      <td><?= status_badge($t['status']) ?> <?= $t['status'] === 'approved' ? status_badge($t['availability']) : '' ?><?= $t['ustatus'] === 'suspended' ? ' ' . status_badge('suspended') : '' ?></td>
      <td><?= e($t['district']) ?></td><td class="num"><?= $t['rating_count'] ? number_format((float)$t['rating_avg'], 1) : '—' ?></td><td class="num"><?= (int)$t['orders_count'] ?></td>
      <td><?= $t['pending_files'] ? '<span class="badge wait">' . (int)$t['pending_files'] . ' files</span>' : '' ?><?= $t['violations'] ? ' <span class="badge bad">' . (int)$t['violations'] . ' violations</span>' : '' ?></td>
      <td class="small"><?= e(show_date($t['last_active_at'], 'M j, g:i A')) ?></td></tr>
  <?php endforeach; ?><?php if (!$list): ?><tr><td colspan="8" class="muted center">No technicians found.</td></tr><?php endif; ?></tbody>
</table></div>
<?php show_footer('admin');
