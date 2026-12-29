<?php
// Profile overview, and send for review
// Address: /tech/profile
// Profile overview, application status and submit-for-review.

$t = require_tech();
if (is_post()) {
    check_csrf();
    if (input('act') === 'submit' && in_array($t['status'], ['draft', 'changes_requested', 'rejected'], true)) {
        $missing = tech_missing($t);
        if ($missing) {
            flash('Still missing: ' . implode(', ', $missing) . '.', 'err');
        } else {
            run_query("UPDATE technicians SET status = 'pending', admin_note = NULL WHERE id = ?", [$t['id']]);
            foreach (get_all("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $a) notify((int)$a['id'], 'New technician application', $t['display_name'], '/admin/technician/' . $t['id']);
            flash('Sent for review! We usually reply within 1–2 working days.');
        }
    }
    redirect('/tech/profile');
}
$t = my_technician();
$files = tech_files((int)$t['id']);
$prices = tech_prices((int)$t['id']);
$missing = tech_missing($t);
$area = get_one('SELECT * FROM areas WHERE id = ?', [$t['area_id']]);

show_header('My profile', 'tech');
?>
<?php if ($t['status'] === 'draft'): ?><ol class="steps"><li class="done">Profile</li><li class="done">Photos &amp; documents</li><li class="done">Services &amp; prices</li><li class="on">Review</li></ol><?php endif; ?>
<div class="head-row"><h1>My profile</h1><?= status_badge($t['status']) ?></div>
<?php if ($t['status'] === 'pending'): ?><div class="flash info">Your application is with our team. We'll notify you here.</div>
<?php elseif ($t['status'] === 'changes_requested'): ?><div class="flash err"><b>Please update your profile:</b> <?= e($t['admin_note']) ?></div>
<?php elseif ($t['status'] === 'rejected'): ?><div class="flash err"><b>Application not approved.</b> <?= e($t['admin_note']) ?></div>
<?php elseif ($t['status'] === 'suspended'): ?><div class="flash err"><b>Your technician account is suspended.</b> <?= e($t['admin_note']) ?> Contact support.</div><?php endif; ?>
<?php if (in_array($t['status'], ['draft', 'changes_requested', 'rejected'], true)): ?>
  <section class="card">
    <h2>Ready to submit?</h2>
    <?php if ($missing): ?><p>Still needed:</p><ul class="checklist"><?php foreach ($missing as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul>
    <?php else: ?><p>Everything's in. Send your profile to the HaplosPH team for review.</p><?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="submit"><button class="btn full" <?= $missing ? 'disabled' : '' ?>>Submit for review</button></form>
  </section>
<?php endif; ?>
<section class="card">
  <div class="head-row"><h2>Details</h2><a class="chip" href="/tech/apply">Edit</a></div>
  <dl class="dl">
    <dt>Name</dt><dd><?= e($t['display_name']) ?> · <?= $t['gender'] === 'female' ? 'Female' : 'Male' ?></dd>
    <dt>Area</dt><dd><?= e($area['district'] . ', ' . $area['province']) ?></dd>
    <dt>Hours</dt><dd><?= e(date('g:i A', strtotime($t['work_start']))) ?>–<?= e(date('g:i A', strtotime($t['work_end']))) ?>, <?= e(days_label($t['work_days'])) ?></dd>
    <dt>GCash</dt><dd><?= e($t['gcash_name']) ?> · <?= e($t['gcash_number']) ?></dd>
    <dt>About</dt><dd class="pre"><?= e($t['about']) ?></dd>
  </dl>
</section>
<section class="card">
  <div class="head-row"><h2>Photos</h2><a class="chip" href="/tech/photos">Manage</a></div>
  <div class="thumbs"><?php foreach ($files['gallery'] as $f): ?><div class="thumb-s"><img src="/file/<?= (int)$f['id'] ?>" alt=""><?= status_badge($f['status']) ?></div><?php endforeach; ?></div>
</section>
<section class="card">
  <div class="head-row"><h2>Services &amp; prices</h2><a class="chip" href="/tech/pricing">Edit</a></div>
  <table class="prices"><?php foreach ($prices as $p): ?><tr><td><?= e($p['name']) ?> <span class="muted"><?= (int)$p['duration_min'] ?> min</span></td><td class="num"><?= peso($p['price']) ?></td></tr><?php endforeach; ?></table>
</section>
<section class="card list-links">
  <a href="/tech/manual">Work manual &amp; rules</a>
  <a href="/report">Report a problem</a>
  <a href="/">Want a massage? Open the customer site</a>
</section>
<?php show_footer('tech');
