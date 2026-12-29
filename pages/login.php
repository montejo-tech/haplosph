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

// If the visitor came from a Book button (/book/{id}), show that technician on the left.
$target = null;
$next = $_SESSION['after_login'] ?? '';
if (is_string($next) && preg_match('#^/book/(\d+)$#', parse_url($next, PHP_URL_PATH) ?: '', $m)) {
    $target = get_one("SELECT t.*, a.district, a.province FROM technicians t JOIN areas a ON a.id = t.area_id JOIN users u ON u.id = t.user_id
                       WHERE t.id = ? AND t.status = 'approved' AND u.status = 'active'", [(int)$m[1]]);
}
if ($target) {
    $tid = (int)$target['id'];
    $thumb = thumbnails([$tid])[$tid] ?? null;
    $svc = technician_service_names([$tid])[$tid] ?? ['names' => [], 'groups' => []];
    $startPrice = get_value("SELECT MIN(ts.price) FROM technician_services ts JOIN services s ON s.id = ts.service_id WHERE ts.technician_id = ? AND s.active = 1", [$tid]);
    $busy = busy_slots([$tid])[$tid] ?? [];
    $target['earliest'] = $target['availability'] === 'ready' ? earliest_slot($target, $busy) : null;
    [$state, $stateLabel] = availability_state($target);
    $groups = array_keys($svc['groups']);
    $spec = count($groups) > 1 ? 'Wellness & beauty specialist' : (($groups[0] ?? '') === 'beauty' ? 'Beauty specialist' : 'Wellness specialist');
    $stateTone = in_array($state, ['now', 'today'], true) ? 'good' : ($state === 'next' ? 'info' : 'bad');
}

show_header('Log in', 'bare');
?>
<div class="login-split">
  <?php if ($target): ?>
  <aside class="card lp-tech">
    <p class="small muted lp-kicker">You're booking</p>
    <div class="lp-head">
      <img class="lp-photo" src="<?= e(file_url($thumb)) ?>" alt="">
      <div>
        <h2><?= e($target['display_name']) ?></h2>
        <p class="lc-spec"><?= e($spec) ?></p>
        <p class="small muted"><?= e($target['district']) ?>, <?= e($target['province']) ?></p>
        <p><?= stars((float)$target['rating_avg'], (int)$target['rating_count']) ?></p>
      </div>
    </div>
    <p class="lp-label">Services</p>
    <ul class="lp-services">
      <?php foreach ($svc['names'] as $name): ?><li><?= e($name) ?></li><?php endforeach; ?>
    </ul>
    <div class="lp-foot">
      <span class="small">From <b><?= e(peso($startPrice ?? 0)) ?></b></span>
      <span class="badge <?= e($stateTone) ?>"><?= e($stateLabel) ?></span>
    </div>
    <p class="small muted lp-note">After you log in you'll choose the service, the time and your address.</p>
    <p class="small"><a href="/">Choose a different technician</a></p>
  </aside>
  <?php endif; ?>

  <div class="auth">
    <img class="auth-logo" src="/assets/logo-leaf.png" alt="">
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
</div>
<?php show_footer('bare');
