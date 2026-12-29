<?php
// Create an account
// Address: /register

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
    elseif (get_value('SELECT id FROM users WHERE email = ?', [$v['email']])) $errors[] = 'That email already has an account. Try logging in.';
    if (!$phone) $errors[] = 'Please enter a Philippine mobile number, like 0917 123 4567.';
    if (!in_array($v['gender'], ['male', 'female'], true)) $errors[] = 'Please choose your gender.';
    if ($v['birth_date'] && (strtotime($v['birth_date']) === false || strtotime($v['birth_date']) > strtotime('-18 years'))) $errors[] = 'You must be at least 18 years old.';
    if (strlen($pass) < 8) $errors[] = 'Your password needs at least 8 characters.';
    if ($pass !== input('password2')) $errors[] = 'The two passwords don\'t match.';
    if (!input('agree')) $errors[] = 'Please agree to the terms and policies.';
    $referrer = $v['ref'] ? get_value('SELECT id FROM users WHERE referral_code = ?', [$v['ref']]) : null;
    if ($v['ref'] && !$referrer) $errors[] = 'That referral code doesn\'t exist.';
    if (!$errors) {
        do { $code = new_code(7); } while (get_value('SELECT id FROM users WHERE referral_code = ?', [$code]));
        run_query('INSERT INTO users (full_name, email, phone, password_hash, gender, birth_date, referral_code, referred_by) VALUES (?,?,?,?,?,?,?,?)', [
            $v['full_name'], $v['email'], $phone, password_hash($pass, PASSWORD_DEFAULT), $v['gender'], $v['birth_date'] ?: null, $code, $referrer,
        ]);
        login_user(get_one('SELECT * FROM users WHERE id = ?', [db()->lastInsertId()]));
        flash('Welcome to HaplosPH!');
        redirect($asTech ? '/tech/apply' : '/');
    }
}

show_header('Create account', 'bare');
?>
<div class="signup-wrap">
  <aside class="card signup-aside">
    <img class="signup-logo" src="/assets/logo-leaf.png" alt="">
    <h2><?= $asTech ? 'Grow your wellness business' : 'Relaxation, booked in minutes' ?></h2>
    <ul class="signup-points">
      <?php if ($asTech): ?>
        <li>Set your own services and prices</li>
        <li>Choose the hours you work</li>
        <li>Get paid in cash, settled weekly</li>
      <?php else: ?>
        <li>Choose an approved technician near you</li>
        <li>Pay in cash after your session</li>
        <li>Track arrival and chat in the app</li>
      <?php endif; ?>
    </ul>
  </aside>

  <section class="card signup-card">
    <h1><?= $asTech ? 'Apply as a technician' : 'Create a new account' ?></h1>
    <p class="muted"><?= $asTech ? 'First make your account. Next you\'ll set up your technician profile.' : 'It\'s quick and easy.' ?></p>

    <?php foreach ($errors as $e): ?><div class="flash err" role="alert"><?= e($e) ?></div><?php endforeach; ?>

    <form method="post" class="signup-form">
      <?= csrf_field() ?>

      <div class="field" data-check="name">
        <label for="s-name">Full name <span class="muted">(first, middle, last)</span></label>
        <input id="s-name" name="full_name" value="<?= e($v['full_name']) ?>" required autocomplete="name">
        <small class="field-hint" data-hint></small>
      </div>

      <div class="field" data-check="email">
        <label for="s-email">Email</label>
        <input id="s-email" type="email" name="email" value="<?= e($v['email']) ?>" required autocomplete="email" data-nospace>
        <small class="field-hint" data-hint></small>
      </div>

      <div class="field" data-check="phone">
        <label for="s-phone">Mobile number</label>
        <div class="prefix"><span>+63</span><input id="s-phone" name="phone" value="<?= e($v['phone']) ?>" required inputmode="tel" placeholder="917 123 4567" autocomplete="tel"></div>
        <small class="field-hint" data-hint></small>
      </div>


      <div class="field" data-check="birthday">
        <label for="s-birth">Birthday <span class="muted">(optional, 18 or older)</span></label>
        <input id="s-birth" type="date" name="birth_date" value="<?= e($v['birth_date']) ?>">
        <small class="field-hint" data-hint></small>
      </div>

      <div class="field">
        <label for="s-pass">Password</label>
        <div class="pw-wrap">
          <input id="s-pass" type="password" name="password" minlength="8" required autocomplete="new-password" data-pw-main>
          <button type="button" class="pw-toggle" data-pw-toggle="s-pass" aria-label="Show password">Show</button>
        </div>
        <div class="pw-meter" data-meter><span></span></div>
        <small class="field-hint" data-meter-text>Use 8 or more characters.</small>
      </div>

      <div class="field" data-check="confirm">
        <label for="s-pass2">Confirm password</label>
        <div class="pw-wrap">
          <input id="s-pass2" type="password" name="password2" minlength="8" required autocomplete="new-password" data-pw-confirm>
          <button type="button" class="pw-toggle" data-pw-toggle="s-pass2" aria-label="Show password">Show</button>
        </div>
        <small class="field-hint" data-hint></small>
      </div>

      <div class="field">
        <span class="field-label">Gender</span>
        <div class="gender-tiles">
          <label><input type="radio" name="gender" value="female" <?= $v['gender'] === 'female' ? 'checked' : '' ?> required><span>Female</span></label>
          <label><input type="radio" name="gender" value="male" <?= $v['gender'] === 'male' ? 'checked' : '' ?>><span>Male</span></label>
        </div>
      </div>

      <details class="referral">
        <summary>Have a referral code?</summary>
        <div class="field">
          <label for="s-ref">Referral code <span class="muted">(optional)</span></label>
          <input id="s-ref" name="ref" value="<?= e($v['ref']) ?>" maxlength="12" data-nospace>
        </div>
      </details>

      <label class="check agree wide"><input type="checkbox" name="agree" value="1" required> <span>I agree to the <a href="/terms" target="_blank">terms and policies</a>, including that HaplosPH may share my number with my technician if I can't be reached in the app.</span></label>

      <button class="btn big full signup-btn wide">Create account</button>
    </form>

    <div class="or-line"><span>or</span></div>
    <button type="button" class="google-btn" data-google>
      <svg viewBox="0 0 48 48" width="18" height="18" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
      <span>Sign up with Google</span>
    </button>
    <p class="google-note center small muted" data-google-note></p>

    <p class="center signup-login">Already have an account? <a href="/login">Log in</a></p>
  </section>
</div>
<?php show_footer('bare');
