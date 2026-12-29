<?php
// Notifications
// Address: /notifications

$u = require_login();
$list = get_all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$u['id']]);
run_query('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$u['id']]);
$area = my_technician() && str_contains($_SERVER['HTTP_REFERER'] ?? '', '/tech') ? 'tech' : 'customer';

show_header('Notifications', $area);
?>
<h1>Notifications</h1>
<?php if (!$list): ?><div class="empty"><p>No notifications yet.</p></div><?php endif; ?>
<div class="stack">
<?php foreach ($list as $n): ?>
  <a class="card notif<?= $n['read_at'] ? '' : ' unread' ?>" href="<?= e($n['link'] ?: '#') ?>">
    <b><?= e($n['title']) ?></b><?php if ($n['body']): ?><span><?= e($n['body']) ?></span><?php endif; ?>
    <span class="muted small"><?= e(show_date($n['created_at'])) ?></span>
  </a>
<?php endforeach; ?>
</div>
<?php show_footer($area);
