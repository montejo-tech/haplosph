<?php
declare(strict_types=1);

/** Password guessing limit per 10 minutes: 8 tries for one account and 30 in total from the same address. */
function too_many_logins(string $email, string $ip): bool
{
    $r = row('SELECT COUNT(*) AS total, COALESCE(SUM(email = ?), 0) AS same FROM login_attempts WHERE ip = ? AND created_at > NOW() - INTERVAL 10 MINUTE', [$email, $ip]);
    return $r['same'] >= 8 || $r['total'] >= 30;
}

function page_login(): void
{
    if ($me = current_user()) redirect(home_for($me));
    $error = '';
    $email = '';
    if (is_post()) {
        check_csrf();
        $email = clean_email(input('email'));
        $emailKey = mb_substr($email, 0, 190);
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (too_many_logins($emailKey, $ip)) {
            $error = 'Too many attempts. Please wait 10 minutes and try again.';
        } else {
            $u = row('SELECT * FROM users WHERE email = ?', [$email]);
            if ($u && password_verify(input('password'), $u['password_hash'])) {
                if ($u['status'] === 'suspended') {
                    $error = 'This account is suspended. Please contact support.';
                } else {
                    q('DELETE FROM login_attempts WHERE email = ? AND ip = ?', [$emailKey, $ip]);
                    login_user($u);
                    redirect(after_login_path($u));
                }
            } else {
                q('INSERT INTO login_attempts (email, ip) VALUES (?,?)', [$emailKey, $ip]);
                q('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
                $error = 'That email and password don\'t match an account.';
            }
        }
    }
    render('Log in', function () use ($error, $email) { ?>
      <div class="auth">
        <img class="auth-logo" src="/assets/logo.svg" alt="">
        <h1>Welcome back</h1>
        <p class="muted">Log in to book or manage your services.</p>
        <?php if ($error): ?><div class="flash err"><?= h($error) ?></div><?php endif; ?>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <label>Email<input type="email" name="email" value="<?= h($email) ?>" required autocomplete="email" data-nospace></label>
          <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
          <button class="btn full">Log in</button>
        </form>
        <p class="center">New here? <a href="/register">Create an account</a></p>
        <p class="center small"><a href="/register?as=technician">Apply as a technician</a></p>
      </div>
    <?php }, 'bare');
}

function page_register(): void
{
    if ($me = current_user()) redirect(home_for($me));
    $asTech = input('as') === 'technician';
    $errors = [];
    $v = ['full_name' => '', 'email' => '', 'phone' => '', 'gender' => '', 'birth_date' => '', 'ref' => input('ref')];
    if (is_post()) {
        check_csrf();
        $v = [
            'full_name' => clean_name(input('full_name')),
            'email' => clean_email(input('email')),
            'phone' => input('phone'),
            'gender' => input('gender'),
            'birth_date' => input('birth_date'),
            'ref' => strtoupper(input('ref')),
        ];
        $phone = clean_phone($v['phone']);
        $pass = input('password');
        if (mb_strlen($v['full_name']) < 3) $errors[] = 'Please enter your full name.';
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email.';
        elseif (val('SELECT id FROM users WHERE email = ?', [$v['email']])) $errors[] = 'That email already has an account. Try logging in.';
        if (!$phone) $errors[] = 'Please enter a Philippine mobile number, like 0917 123 4567.';
        if (!in_array($v['gender'], ['male', 'female'], true)) $errors[] = 'Please choose your gender.';
        if ($v['birth_date'] && (strtotime($v['birth_date']) === false || strtotime($v['birth_date']) > strtotime('-18 years'))) $errors[] = 'You must be at least 18 years old.';
        if (strlen($pass) < 8) $errors[] = 'Your password needs at least 8 characters.';
        if ($pass !== input('password2')) $errors[] = 'The two passwords don\'t match.';
        if (!input('agree')) $errors[] = 'Please agree to the terms and policies.';
        $referrer = $v['ref'] ? val('SELECT id FROM users WHERE referral_code = ?', [$v['ref']]) : null;
        if ($v['ref'] && !$referrer) $errors[] = 'That referral code doesn\'t exist.';
        if (!$errors) {
            do { $code = new_code(7); } while (val('SELECT id FROM users WHERE referral_code = ?', [$code]));
            q('INSERT INTO users (full_name, email, phone, password_hash, gender, birth_date, referral_code, referred_by) VALUES (?,?,?,?,?,?,?,?)', [
                $v['full_name'], $v['email'], $phone, password_hash($pass, PASSWORD_DEFAULT), $v['gender'], $v['birth_date'] ?: null, $code, $referrer,
            ]);
            login_user(row('SELECT * FROM users WHERE id = ?', [db()->lastInsertId()]));
            flash('Welcome to HaplosPH!');
            redirect($asTech ? '/tech/apply' : '/');
        }
    }
    render('Create account', function () use ($errors, $v, $asTech) { ?>
      <div class="auth">
        <img class="auth-logo" src="/assets/logo.svg" alt="">
        <h1><?= $asTech ? 'Apply as a technician' : 'Create your account' ?></h1>
        <p class="muted"><?= $asTech ? 'First make your account. Next you\'ll set up your technician profile.' : 'Book massage and beauty services at home.' ?></p>
        <?php foreach ($errors as $e): ?><div class="flash err"><?= h($e) ?></div><?php endforeach; ?>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <label>Full name (first, middle, last)<input name="full_name" value="<?= h($v['full_name']) ?>" required autocomplete="name"></label>
          <label>Email<input type="email" name="email" value="<?= h($v['email']) ?>" required autocomplete="email" data-nospace></label>
          <label>Mobile number<div class="prefix"><span>+63</span><input name="phone" value="<?= h($v['phone']) ?>" required inputmode="tel" placeholder="917 123 4567" autocomplete="tel"></div></label>
          <fieldset class="seg"><legend>Gender</legend>
            <label><input type="radio" name="gender" value="female" <?= $v['gender'] === 'female' ? 'checked' : '' ?> required> Female</label>
            <label><input type="radio" name="gender" value="male" <?= $v['gender'] === 'male' ? 'checked' : '' ?>> Male</label>
          </fieldset>
          <label>Birthday <span class="muted">(optional)</span><input type="date" name="birth_date" value="<?= h($v['birth_date']) ?>"></label>
          <label>Password<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
          <label>Confirm password<input type="password" name="password2" minlength="8" required autocomplete="new-password"></label>
          <label>Referral code <span class="muted">(optional)</span><input name="ref" value="<?= h($v['ref']) ?>" maxlength="12" data-nospace></label>
          <label class="check"><input type="checkbox" name="agree" value="1" required> I agree to the <a href="/terms" target="_blank">terms and policies</a>, including that HaplosPH may share my number with my technician if I can't be reached in the app.</label>
          <button class="btn full">Create account</button>
        </form>
        <p class="center">Already have an account? <a href="/login">Log in</a></p>
      </div>
    <?php }, 'bare');
}

function page_logout(): never
{
    check_csrf();
    $_SESSION = [];
    session_regenerate_id(true);
    redirect('/');
}

/** One-time page that creates the first admin. Disabled once any admin exists. */
function page_setup(): void
{
    if (val("SELECT COUNT(*) FROM users WHERE role = 'admin'") > 0) abort(404);
    // On a live server only someone holding the setup key from config/local.php can create the first admin.
    $key = $_GET['key'] ?? '';
    if (!config('debug') && (!config('setup_key') || !is_string($key) || !hash_equals((string)config('setup_key'), $key))) abort(404);
    $errors = [];
    if (is_post()) {
        check_csrf();
        $name = clean_name(input('full_name'));
        $email = clean_email(input('email'));
        $pass = input('password');
        if (mb_strlen($name) < 3) $errors[] = 'Enter a name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email.';
        if (strlen($pass) < 10) $errors[] = 'Admin passwords need at least 10 characters.';
        if (val('SELECT id FROM users WHERE email = ?', [$email])) $errors[] = 'That email is already used.';
        if (!$errors) {
            q("INSERT INTO users (full_name, email, password_hash, role, referral_code) VALUES (?,?,?,'admin',?)", [$name, $email, password_hash($pass, PASSWORD_DEFAULT), new_code(7)]);
            login_user(row('SELECT * FROM users WHERE id = ?', [db()->lastInsertId()]));
            flash('Admin account created.');
            redirect('/admin');
        }
    }
    render('Setup', function () use ($errors) { ?>
      <div class="auth">
        <img class="auth-logo" src="/assets/logo.svg" alt="">
        <h1>Create the first admin</h1>
        <p class="muted">This page only works once. After this, add staff from Admin → Settings.</p>
        <?php foreach ($errors as $e): ?><div class="flash err"><?= h($e) ?></div><?php endforeach; ?>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <label>Full name<input name="full_name" required></label>
          <label>Email<input type="email" name="email" required data-nospace></label>
          <label>Password (10+ characters)<input type="password" name="password" minlength="10" required autocomplete="new-password"></label>
          <button class="btn full">Create admin</button>
        </form>
      </div>
    <?php }, 'bare');
}

function page_account(): void
{
    $u = require_login();
    $tech = my_technician();
    $errors = [];
    if (is_post()) {
        check_csrf();
        $name = clean_name(input('full_name'));
        $phone = clean_phone(input('phone'));
        $gender = input('gender');
        if (mb_strlen($name) < 3) $errors[] = 'Please enter your full name.';
        if (!$phone) $errors[] = 'Please enter a valid Philippine mobile number.';
        if (!in_array($gender, ['male', 'female'], true)) $errors[] = 'Please choose your gender.';
        $newPass = input('new_password');
        if ($newPass !== '') {
            if (!password_verify(input('current_password'), $u['password_hash'])) $errors[] = 'Your current password is wrong.';
            elseif (strlen($newPass) < 8) $errors[] = 'Your new password needs at least 8 characters.';
        }
        if (!$errors) {
            q('UPDATE users SET full_name = ?, phone = ?, gender = ? WHERE id = ?', [$name, $phone, $gender, $u['id']]);
            if ($newPass !== '') q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($newPass, PASSWORD_DEFAULT), $u['id']]);
            flash('Your details were saved.');
            redirect('/account');
        }
    }
    render('Account', function () use ($u, $tech, $errors) { ?>
      <section class="hello">
        <div class="avatar-lg"><?= h(mb_substr($u['full_name'], 0, 1)) ?></div>
        <div><h1><?= h($u['full_name']) ?></h1><p class="muted small">Member code <?= h($u['referral_code']) ?></p></div>
      </section>
      <div class="grid2">
        <a class="promo tech" href="<?= $tech ? '/tech' : '/tech/apply' ?>"><b><?= $tech ? 'Technician portal' : 'Become a technician' ?></b><span><?= $tech ? 'Jobs, earnings and profile' : 'Earn by offering your services' ?></span></a>
        <div class="promo ref"><b>Refer friends</b><span>Share your code <strong><?= h($u['referral_code']) ?></strong></span><button class="link small" data-copy="<?= h(config('base_url') . '/register?ref=' . $u['referral_code']) ?>">Copy invite link</button></div>
      </div>
      <?php foreach ($errors as $e): ?><div class="flash err"><?= h($e) ?></div><?php endforeach; ?>
      <form method="post" class="card form">
        <h2>Personal information</h2>
        <?= csrf_field() ?>
        <label>Full name<input name="full_name" value="<?= h($u['full_name']) ?>" required></label>
        <label>Email<input value="<?= h($u['email']) ?>" disabled></label>
        <label>Mobile number<div class="prefix"><span>+63</span><input name="phone" value="<?= h(substr((string)$u['phone'], 3)) ?>" required inputmode="tel"></div></label>
        <fieldset class="seg"><legend>Gender</legend>
          <label><input type="radio" name="gender" value="female" <?= $u['gender'] === 'female' ? 'checked' : '' ?>> Female</label>
          <label><input type="radio" name="gender" value="male" <?= $u['gender'] === 'male' ? 'checked' : '' ?>> Male</label>
        </fieldset>
        <details><summary>Change password</summary>
          <label>Current password<input type="password" name="current_password" autocomplete="current-password"></label>
          <label>New password<input type="password" name="new_password" minlength="8" autocomplete="new-password"></label>
        </details>
        <button class="btn">Save</button>
      </form>
      <div class="card list-links">
        <a href="/activity">Activity history</a>
        <a href="/report">Report a problem</a>
        <a href="/terms">Terms and policies</a>
        <a href="/about">About us</a>
        <form method="post" action="/logout"><?= csrf_field() ?><button class="link danger">Log out</button></form>
      </div>
    <?php });
}

function page_notifications(): void
{
    $u = require_login();
    $list = rows('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$u['id']]);
    q('UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL', [$u['id']]);
    $area = my_technician() && str_contains($_SERVER['HTTP_REFERER'] ?? '', '/tech') ? 'tech' : 'customer';
    render('Notifications', function () use ($list) { ?>
      <h1>Notifications</h1>
      <?php if (!$list): ?><div class="empty"><p>No notifications yet.</p></div><?php endif; ?>
      <div class="stack">
      <?php foreach ($list as $n): ?>
        <a class="card notif<?= $n['read_at'] ? '' : ' unread' ?>" href="<?= h($n['link'] ?: '#') ?>">
          <b><?= h($n['title']) ?></b><?php if ($n['body']): ?><span><?= h($n['body']) ?></span><?php endif; ?>
          <span class="muted small"><?= h(fmt_dt($n['created_at'])) ?></span>
        </a>
      <?php endforeach; ?>
      </div>
    <?php }, $area);
}

/** Polled by app.js: unread notification count and, for technicians, pending request count. */
function api_ping(): never
{
    $u = current_user();
    if (!$u) json_out(['unread' => 0]);
    $out = ['unread' => (int)val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']])];
    if ($t = my_technician()) {
        $out['requests'] = (int)val("SELECT COUNT(*) FROM bookings WHERE technician_id = ? AND status = 'pending'", [$t['id']]);
    }
    json_out($out);
}

/**
 * Serves an uploaded file. Approved gallery photos and certificates of approved technicians are public;
 * everything else only to the technician who uploaded it and to admins.
 */
function serve_file(int $id): never
{
    $f = row('SELECT f.*, t.user_id, t.status AS tech_status FROM technician_files f JOIN technicians t ON t.id = f.technician_id WHERE f.id = ?', [$id]);
    if (!$f) abort(404);
    $u = current_user();
    $public = in_array($f['kind'], ['gallery', 'certificate'], true) && $f['status'] === 'approved' && $f['tech_status'] === 'approved';
    $allowed = $public || ($u && ((int)$u['id'] === (int)$f['user_id'] || $u['role'] === 'admin'));
    if (!$allowed) abort(403);
    $path = realpath(UPLOAD_DIR . '/' . $f['path']);
    $root = realpath(UPLOAD_DIR);
    if (!$path || !$root || !str_starts_with($path, $root . DIRECTORY_SEPARATOR)) abort(404);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: ' . ($public ? 'public, max-age=86400' : 'private, no-store'));
    readfile($path);
    exit;
}

function page_terms(): void
{
    render('Terms and policies', function () { ?>
      <article class="card prose">
        <h1>Terms and policies</h1>
        <p class="muted">Draft for review by Montejo Technology Inc. and its lawyer before launch.</p>
        <h2>Bookings</h2>
        <p>A booking is confirmed only when the technician accepts it. If no one accepts within <?= (int)setting('accept_timeout_minutes', '15') ?> minutes, the request is cancelled and you are not charged.</p>
        <h2>Cancellations and refunds</h2>
        <p>You can cancel for free before the technician starts travelling. After that, please contact support. Online payments for bookings that do not happen are refunded in full.</p>
        <h2>Safety and conduct</h2>
        <p>HaplosPH offers professional wellness and beauty services only. Any request for services outside the booked service, harassment or unsafe behaviour leads to an immediate ban. Technicians may end a session if they feel unsafe.</p>
        <h2>Privacy</h2>
        <p>We hide phone numbers and full addresses until a booking is confirmed. By booking you allow us to share your number with your technician if you cannot be reached in the app.</p>
        <h2>Payments</h2>
        <p>Prices shown include the technician's service price and a travel fee. HaplosPH keeps a commission from the service price.</p>
      </article>
    <?php });
}

function page_about(): void
{
    render('About us', function () { ?>
      <article class="card prose">
        <h1>About HaplosPH</h1>
        <p>HaplosPH brings trusted massage and beauty technicians to your home. Every technician's identity, clearance and photos are checked by our team before they can take bookings.</p>
        <p><b>This system is owned and operated by Montejo Technology Inc.</b></p>
        <p>Contact: <a href="mailto:<?= h(setting('support_email')) ?>"><?= h(setting('support_email')) ?></a></p>
      </article>
    <?php });
}
