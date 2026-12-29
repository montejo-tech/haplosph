<?php
// What admins did
// Address: /admin/log

require_admin();
$list = get_all('SELECT l.*, u.full_name FROM admin_log l JOIN users u ON u.id = l.admin_id ORDER BY l.id DESC LIMIT 300');

show_header('Activity log', 'admin');
?>
<h1>Staff activity log</h1>
<div class="table-wrap"><table class="table">
  <thead><tr><th>When</th><th>Staff</th><th>Action</th><th>Target</th><th>Note</th></tr></thead>
  <tbody><?php foreach ($list as $l): ?><tr><td class="small"><?= e(show_date($l['created_at'])) ?></td><td><?= e($l['full_name']) ?></td><td><code><?= e($l['action']) ?></code></td><td class="small"><?= e($l['target']) ?></td><td class="small"><?= e($l['note']) ?></td></tr><?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="5" class="muted center">Nothing yet.</td></tr><?php endif; ?></tbody>
</table></div>
<?php show_footer('admin');
