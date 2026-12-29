<?php
// Creates the first admin
// Address: /setup
// One-time page that creates the first admin. Disabled once any admin exists.

if (get_value("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0) show_error(404);
// On a live server only someone holding the setup key from config/local.php can create the first admin.
$key = $_GET['key'] ?? '';
if (!config('debug') && (!config('setup_key') || !is_string($key) || !hash_equals((string)config('setup_key'), $key))) show_error(404);
$errors = [];
if (is_post()) {
    check_csrf();
    $name = clean_name(input('full_name'));
    $email = clean_email(input('email'));
    $pass = input('password');
    if (mb_strlen($name) < 3) $errors[] = 'Enter a name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
    if (strlen($pass) < 10) $errors[] = 'Admin passwords need at least 10 characters.';
    if (get_value('SELECT id FROM users WHERE email = ?', [$email])) $errors[] = 'That email is already used.';
    if (!$errors) {
        run_query("INSERT INTO users (full_name, email, password_hash, role, referral_code) VALUES (?,?,?,'admin',?)", [$name, $email, password_hash($pass, PASSWORD_DEFAULT), new_code(7)]);
        login_user(get_one('SELECT * FROM users WHERE id = ?', [db()->lastInsertId()]));
        flash('Admin account created.');
        redirect('/admin');
    }
}

show_header('Setup', 'bare');
?>
<div class="auth">
  <img class="auth-logo" src="/assets/logo-leaf.png" alt="">
  <h1>Create the first admin</h1>
  <p class="muted">This page only works once. After this, add staff from Admin → Settings.</p>
  <?php foreach ($errors as $e): ?><div class="flash err"><?= e($e) ?></div><?php endforeach; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Full name<input name="full_name" required></label>
    <label>Email<input type="email" name="email" required data-nospace></label>
    <label>Password (10+ characters)<input type="password" name="password" minlength="10" required autocomplete="new-password"></label>
    <button class="btn full">Create admin</button>
  </form>
</div>
<?php show_footer('bare');
