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
<div class="auth">
  <img class="auth-logo" src="/assets/logo-leaf.png" alt="">
  <h1><?= $asTech ? 'Apply as a technician' : 'Create your account' ?></h1>
  <p class="muted"><?= $asTech ? 'First make your account. Next you\'ll set up your technician profile.' : 'Book massage and beauty services at home.' ?></p>
  <?php foreach ($errors as $e): ?><div class="flash err"><?= e($e) ?></div><?php endforeach; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Full name (first, middle, last)<input name="full_name" value="<?= e($v['full_name']) ?>" required autocomplete="name"></label>
    <label>Email<input type="email" name="email" value="<?= e($v['email']) ?>" required autocomplete="email" data-nospace></label>
    <label>Mobile number<div class="prefix"><span>+63</span><input name="phone" value="<?= e($v['phone']) ?>" required inputmode="tel" placeholder="917 123 4567" autocomplete="tel"></div></label>
    <fieldset class="seg"><legend>Gender</legend>
      <label><input type="radio" name="gender" value="female" <?= $v['gender'] === 'female' ? 'checked' : '' ?> required> Female</label>
      <label><input type="radio" name="gender" value="male" <?= $v['gender'] === 'male' ? 'checked' : '' ?>> Male</label>
    </fieldset>
    <label>Birthday <span class="muted">(optional)</span><input type="date" name="birth_date" value="<?= e($v['birth_date']) ?>"></label>
    <label>Password<input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
    <label>Confirm password<input type="password" name="password2" minlength="8" required autocomplete="new-password"></label>
    <label>Referral code <span class="muted">(optional)</span><input name="ref" value="<?= e($v['ref']) ?>" maxlength="12" data-nospace></label>
    <label class="check"><input type="checkbox" name="agree" value="1" required> I agree to the <a href="/terms" target="_blank">terms and policies</a>, including that HaplosPH may share my number with my technician if I can't be reached in the app.</label>
    <button class="btn full">Create account</button>
  </form>
  <p class="center">Already have an account? <a href="/login">Log in</a></p>
</div>
<?php show_footer('bare');
