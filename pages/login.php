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
if (input('booking') === '1' && is_string($next) && preg_match('#^/book/(\d+)$#', parse_url($next, PHP_URL_PATH) ?: '', $m)) {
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

show_header('Log in', 'bare', 'is-login');
?>
<div class="login-split<?= $target ? '' : ' solo' ?>">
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

  <?php if (!$target): ?>
  <aside class="card signup-aside login-context">
    <img class="signup-logo" src="/assets/logo-leaf.png" alt="">
    <h2>Relaxation, booked in minutes</h2>
    <ul class="signup-points">
      <li>Choose an approved technician near you</li>
      <li>Book a time that suits you</li>
      <li>Pay in cash after your session</li>
      <li>Track arrival and chat in the app</li>
    </ul>
  </aside>
  <?php endif; ?>

  <section class="card login-card">
    <img class="login-logo" src="/assets/logo-leaf.png" alt="HaplosPH">
    <h1>Log in to HaplosPH</h1>
    <p class="muted login-sub">Log in to book or manage your services.</p>

    <?php if ($error): ?><div class="flash err" role="alert"><?= e($error) ?></div><?php endif; ?>

    <form method="post" class="login-form" data-login-form>
      <?= csrf_field() ?>
      <div class="field" data-check="login-email">
        <label for="l-email">Email</label>
        <input id="l-email" type="email" name="email" value="<?= e($email) ?>" required autocomplete="email" data-nospace placeholder="you@example.com">
        <small class="field-hint" data-hint></small>
      </div>
      <div class="field">
        <label for="l-pass">Password</label>
        <div class="pw-wrap">
          <input id="l-pass" type="password" name="password" required autocomplete="current-password" placeholder="Password">
          <button type="button" class="pw-toggle" data-pw-toggle="l-pass" aria-label="Show password">Show</button>
        </div>
      </div>
      <button class="btn big full login-btn" data-login-btn>Log in</button>
    </form>

    <div class="or-line"><span>or</span></div>
    <button type="button" class="google-btn" data-google>
      <svg viewBox="0 0 48 48" width="18" height="18" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
      <span>Continue with Google</span>
    </button>
    <p class="google-note center small muted" data-google-note></p>

    <div class="login-divider"></div>
    <a class="btn ghost big full login-create" href="/register">Create new account</a>
    <p class="center small login-tech"><a href="/register?as=technician">Apply as a technician</a></p>
  </section>
</div>
<?php show_footer('bare');
