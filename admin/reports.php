<?php
// Problem reports and SOS
// Address: /admin/reports

require_admin();
if (is_post()) {
    check_csrf();
    $r = get_one('SELECT * FROM reports WHERE id = ?', [(int)input('id')]);
    if ($r) {
        $note = mb_substr(input('note'), 0, 500);
        run_query("UPDATE reports SET status = 'resolved', admin_note = ?, resolved_at = NOW() WHERE id = ?", [$note ?: null, $r['id']]);
        if ($note) notify((int)$r['user_id'], 'Update on your report', $note, '/activity');
        admin_log('report.resolve', "report:{$r['id']}", $note);
        flash('Report resolved.');
    }
    redirect('/admin/reports' . (input('show') ? '?show=' . urlencode(input('show')) : ''));
}
$show = input('show', 'open');
$list = get_all('SELECT r.*, u.full_name, u.email, u.phone, b.code FROM reports r JOIN users u ON u.id = r.user_id LEFT JOIN bookings b ON b.id = r.booking_id WHERE r.status = ? ORDER BY (r.body LIKE \'[SOS]%\') DESC, r.id DESC LIMIT 200', [$show === 'resolved' ? 'resolved' : 'open']);

show_header('Reports', 'admin');
?>
<h1>Problem reports</h1>
<nav class="tabs"><a href="?show=open"<?= $show !== 'resolved' ? ' class="on"' : '' ?>>Open</a><a href="?show=resolved"<?= $show === 'resolved' ? ' class="on"' : '' ?>>Resolved</a></nav>
<?php if (!$list): ?><div class="empty"><p>No <?= e($show) ?> reports.</p></div><?php endif; ?>
<div class="stack"><?php foreach ($list as $r): $sos = str_starts_with($r['body'], '[SOS]'); ?>
  <article class="card<?= $sos ? ' sos-card' : '' ?>">
    <div class="head-row"><b><?= $sos ? '🚨 SOS · ' : '' ?><?= e($r['full_name']) ?></b><span class="muted small"><?= e(show_date($r['created_at'])) ?></span></div>
    <p class="small muted"><?= e($r['email']) ?> · <?= e($r['phone']) ?><?= $r['code'] ? ' · booking <a href="/admin/booking/' . e($r['code']) . '">' . e($r['code']) . '</a>' : '' ?></p>
    <p class="pre"><?= e($r['body']) ?></p>
    <?php if ($r['status'] === 'open'): ?>
      <form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input name="note" placeholder="Reply to the user (optional)" maxlength="500"><button class="btn sm">Resolve</button></form>
    <?php else: ?><p class="small"><b>Resolved <?= e(show_date($r['resolved_at'])) ?></b><?= $r['admin_note'] ? ': ' . e($r['admin_note']) : '' ?></p><?php endif; ?>
  </article>
<?php endforeach; ?></div>
<?php show_footer('admin');
