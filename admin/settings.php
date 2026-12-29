<?php
// Settings and staff accounts
// Address: /admin/settings

$admin = require_admin();
if (is_post()) {
    check_csrf();
    if (input('act') === 'settings') {
        foreach (EDITABLE_SETTINGS as $k => [$label, $min, $max]) {
            $v = (float)input($k);
            if ($v < $min || $v > $max) { flash("$label must be between $min and $max.", 'err'); redirect('/admin/settings'); }
            run_query('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, (string)$v]);
        }
        $email = clean_email(input('support_email'));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) run_query("INSERT INTO settings (name, value) VALUES ('support_email', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)", [$email]);
        admin_log('settings.update');
        flash('Settings saved. New bookings use the new numbers; existing bookings keep theirs.');
    } elseif (input('act') === 'add_admin') {
        $name = clean_name(input('full_name'));
        $email = clean_email(input('email'));
        $pass = input('password');
        if (mb_strlen($name) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 10) {
            flash('Enter a name, a valid email and a password of 10+ characters.', 'err');
        } elseif (get_value('SELECT id FROM users WHERE email = ?', [$email])) {
            flash('That email already has an account.', 'err');
        } else {
            run_query("INSERT INTO users (full_name, email, password_hash, role, referral_code) VALUES (?,?,?,'admin',?)", [$name, $email, password_hash($pass, PASSWORD_DEFAULT), new_code(7)]);
            admin_log('admin.create', $email);
            flash("Staff account for $name created. Share the password with them privately.");
        }
    } elseif (input('act') === 'remove_admin') {
        $id = (int)input('id');
        if ($id === (int)$admin['id']) flash('You can\'t remove your own admin access.', 'err');
        else { run_query("UPDATE users SET status = 'suspended' WHERE id = ? AND role = 'admin'", [$id]); admin_log('admin.disable', "user:$id"); flash('Staff account disabled.'); }
    }
    redirect('/admin/settings');
}
$admins = get_all("SELECT * FROM users WHERE role = 'admin' ORDER BY id");

show_header('Settings', 'admin');
?>
<h1>Settings &amp; staff</h1>
<div class="grid2">
  <form method="post" class="card form"><?= csrf_field() ?><input type="hidden" name="act" value="settings">
    <h2>Booking rules &amp; fees</h2>
    <?php foreach (EDITABLE_SETTINGS as $k => [$label, $min, $max]): ?>
      <label><?= e($label) ?><input type="number" name="<?= $k ?>" value="<?= e(setting($k)) ?>" min="<?= $min ?>" max="<?= $max ?>" step="any" required></label>
    <?php endforeach; ?>
    <label>Support email<input type="email" name="support_email" value="<?= e(setting('support_email')) ?>"></label>
    <button class="btn">Save settings</button>
  </form>
  <section class="card">
    <h2>Staff accounts</h2>
    <table class="table"><?php foreach ($admins as $a): ?><tr><td><?= e($a['full_name']) ?><br><span class="small muted"><?= e($a['email']) ?></span></td><td><?= status_badge($a['status']) ?></td>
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
<?php show_footer('admin');
