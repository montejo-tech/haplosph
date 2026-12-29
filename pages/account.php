<?php
// The user's own account
// Address: /account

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
        run_query('UPDATE users SET full_name = ?, phone = ?, gender = ? WHERE id = ?', [$name, $phone, $gender, $u['id']]);
        if ($newPass !== '') {
            run_query('UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?', [password_hash($newPass, PASSWORD_DEFAULT), $u['id']]);
            // Keep this device logged in. All other devices must log in again.
            login_user(get_one('SELECT * FROM users WHERE id = ?', [$u['id']]));
        }
        flash('Your details were saved.' . ($newPass !== '' ? ' Other devices were logged out.' : ''));
        redirect('/account');
    }
}

show_header('Account');
?>
<section class="hello">
  <div class="avatar-lg"><?= e(mb_substr($u['full_name'], 0, 1)) ?></div>
  <div><h1><?= e($u['full_name']) ?></h1><p class="muted small">Member code <?= e($u['referral_code']) ?></p></div>
</section>
<div class="grid2">
  <a class="promo tech" href="<?= $tech ? '/tech' : '/tech/apply' ?>"><b><?= $tech ? 'Technician portal' : 'Become a technician' ?></b><span><?= $tech ? 'Jobs, earnings and profile' : 'Earn by offering your services' ?></span></a>
  <div class="promo ref"><b>Refer friends</b><span>Share your code <strong><?= e($u['referral_code']) ?></strong></span><button class="link small" data-copy="<?= e(config('base_url') . '/register?ref=' . $u['referral_code']) ?>">Copy invite link</button></div>
</div>
<?php foreach ($errors as $e): ?><div class="flash err"><?= e($e) ?></div><?php endforeach; ?>
<form method="post" class="card form">
  <h2>Personal information</h2>
  <?= csrf_field() ?>
  <label>Full name<input name="full_name" value="<?= e($u['full_name']) ?>" required></label>
  <label>Email<input value="<?= e($u['email']) ?>" disabled></label>
  <label>Mobile number<div class="prefix"><span>+63</span><input name="phone" value="<?= e(substr((string)$u['phone'], 3)) ?>" required inputmode="tel"></div></label>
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
<?php show_footer();
