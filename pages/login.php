<?php
// Log in
// Address: /login

if ($me = current_user()) redirect(home_for($me));
$error = '';
$email = '';
if (is_post()) {
    check_csrf();
    $email = clean_email(input('email'));
    $emailKey = mb_substr($email, 0, 190);
    $ip = visitor_address();
    $u = get_one('SELECT * FROM users WHERE email = ?', [$email]);
    if (too_many_logins($emailKey, $ip, is_known_device($u))) {
        $error = 'Too many attempts. Please wait 10 minutes and try again.';
    } else {
        if ($u && password_verify(input('password'), $u['password_hash'])) {
            if ($u['status'] === 'suspended') {
                $error = 'This account is suspended. Please contact support.';
            } else {
                run_query('DELETE FROM login_attempts WHERE email = ? AND ip = ?', [$emailKey, $ip]);
                login_user($u);
                redirect(after_login_path($u));
            }
        } else {
            run_query('INSERT INTO login_attempts (email, ip) VALUES (?,?)', [$emailKey, $ip]);
            run_query('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
            $error = 'That email and password don\'t match an account.';
        }
    }
}

show_header('Log in', 'bare');
?>
<div class="auth">
  <img class="auth-logo" src="/assets/logo.svg" alt="">
  <h1>Welcome back</h1>
  <p class="muted">Log in to book or manage your services.</p>
  <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Email<input type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" data-nospace></label>
    <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn full">Log in</button>
  </form>
  <p class="center">New here? <a href="/register">Create an account</a></p>
  <p class="center small"><a href="/register?as=technician">Apply as a technician</a></p>
</div>
<?php show_footer('bare');
