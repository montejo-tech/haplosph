<?php
// The customer's favorite technicians
// Address: /favorites

$u = require_login();
$list = find_technicians([], (int)$u['id']);
$favIds = array_map(fn($t) => (int)$t['id'], $list);

show_header('Favorites');
?>
<h1>Favorites</h1>
<?php if (!$list): ?><div class="empty"><p>Tap the heart on a technician to save them here.</p><a class="btn" href="/technicians">Browse technicians</a></div><?php endif; ?>
<div class="tlist"><?php foreach ($list as $t) tech_card($t, $favIds); ?></div>
<?php show_footer();
