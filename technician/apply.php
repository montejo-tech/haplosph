<?php
// Technician application and profile details
// Address: /tech/apply
// Step 1: profile details. Used both for first-time application and editing.

$u = require_login();
if ($u['role'] === 'admin') show_error(403, 'Admin accounts can\'t be technicians. Use a separate account.');
$t = my_technician();
$errors = [];
$v = $t ?? ['display_name' => $u['full_name'], 'gender' => $u['gender'], 'religion' => '', 'area_id' => null, 'about' => '',
            'work_start' => '09:00', 'work_end' => '21:00', 'work_days' => '1,2,3,4,5,6', 'gcash_name' => $u['full_name'], 'gcash_number' => $u['phone']];
if (is_post()) {
    check_csrf();
    $days = array_values(array_intersect(array_map('intval', (array)($_POST['work_days'] ?? [])), [1, 2, 3, 4, 5, 6, 7]));
    $v = [
        'display_name' => clean_name(input('display_name')), 'gender' => input('gender'), 'religion' => mb_substr(input('religion'), 0, 60),
        'area_id' => (int)input('area_id'), 'about' => mb_substr(input('about'), 0, 1500),
        'work_start' => input('work_start'), 'work_end' => input('work_end'), 'work_days' => implode(',', $days),
        'gcash_name' => clean_name(input('gcash_name')), 'gcash_number' => clean_phone(input('gcash_number')),
    ];
    if (mb_strlen($v['display_name']) < 2) $errors[] = 'Please enter your name.';
    if (!in_array($v['gender'], ['male', 'female'], true)) $errors[] = 'Please choose your gender.';
    if (!get_value('SELECT id FROM areas WHERE id = ? AND active = 1', [$v['area_id']])) $errors[] = 'Please choose your service area.';
    if (mb_strlen($v['about']) < 30) $errors[] = 'Tell customers a little more about yourself (at least 30 characters).';
    if (has_contact_info($v['about']) || has_contact_info($v['display_name'])) $errors[] = 'Please remove phone numbers, emails and social links from your profile.';
    if (!preg_match('/^\d\d:\d\d$/', $v['work_start']) || !preg_match('/^\d\d:\d\d$/', $v['work_end'])) $errors[] = 'Please set your working hours.';
    if (!$days) $errors[] = 'Choose at least one working day.';
    if (!$v['gcash_number']) $errors[] = 'Please enter a valid GCash mobile number.';
    if ($v['gcash_name'] && mb_strtolower($v['gcash_name']) !== mb_strtolower(clean_name($u['full_name']))) $errors[] = 'The GCash account name must match your account name (' . $u['full_name'] . ').';
    if (!$errors) {
        if ($t) {
            run_query('UPDATE technicians SET display_name=?, gender=?, religion=?, area_id=?, about=?, work_start=?, work_end=?, work_days=?, gcash_name=?, gcash_number=?, profile_updated_at=NOW() WHERE id=?',
              [$v['display_name'], $v['gender'], $v['religion'] ?: null, $v['area_id'], $v['about'], $v['work_start'], $v['work_end'], $v['work_days'], $v['gcash_name'], $v['gcash_number'], $t['id']]);
            flash('Profile saved.');
            redirect('/tech/profile');
        }
        run_query('INSERT INTO technicians (user_id, display_name, gender, religion, area_id, about, work_start, work_end, work_days, gcash_name, gcash_number) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
          [$u['id'], $v['display_name'], $v['gender'], $v['religion'] ?: null, $v['area_id'], $v['about'], $v['work_start'], $v['work_end'], $v['work_days'], $v['gcash_name'], $v['gcash_number']]);
        flash('Step 1 done. Now add your photos and documents.');
        redirect('/tech/photos');
    }
}

show_header($t ? 'Edit profile' : 'Become a technician', 'tech');
$days = array_map('intval', explode(',', (string)$v['work_days']));
?>
<?php if (!$t): ?><ol class="steps"><li class="on">Profile</li><li>Photos &amp; documents</li><li>Services &amp; prices</li><li>Review</li></ol><?php endif; ?>
<h1><?= $t ? 'Edit profile' : 'Register as a technician' ?></h1>
<?php foreach ($errors as $e): ?><div class="flash err"><?= e($e) ?></div><?php endforeach; ?>
<form method="post" class="card form">
  <?= csrf_field() ?>
  <label>Name shown to customers<input name="display_name" value="<?= e($v['display_name']) ?>" required maxlength="120"></label>
  <fieldset class="seg"><legend>Gender</legend>
    <label><input type="radio" name="gender" value="female" <?= $v['gender'] === 'female' ? 'checked' : '' ?> required> Female</label>
    <label><input type="radio" name="gender" value="male" <?= $v['gender'] === 'male' ? 'checked' : '' ?>> Male</label>
  </fieldset>
  <label>Religion <span class="muted">(optional)</span><select name="religion"><option value="">Prefer not to say</option><?php foreach (['Roman Catholic', 'Christian', 'Iglesia ni Cristo', 'Islam', 'Other'] as $r): ?><option <?= $v['religion'] === $r ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></label>
  <label>Service area (where you're based)<?= area_select('area_id', $v['area_id'] ? (int)$v['area_id'] : null) ?></label>
  <label>About you
    <span class="warn small">Do not include personal information (phone number, social profile, detailed address).</span>
    <textarea name="about" rows="5" maxlength="1500" required placeholder="Tell customers about your work experience, training, personality and strengths."><?= e($v['about']) ?></textarea></label>
  <fieldset><legend>Working hours</legend>
    <div class="row"><label>From<input type="time" name="work_start" value="<?= e(substr((string)$v['work_start'], 0, 5)) ?>" step="1800" required></label>
    <label>To<input type="time" name="work_end" value="<?= e(substr((string)$v['work_end'], 0, 5)) ?>" step="1800" required></label></div>
    <div class="chips-row"><?php foreach ([1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $i => $d): ?><label class="chip-radio"><input type="checkbox" name="work_days[]" value="<?= $i ?>" <?= in_array($i, $days, true) ? 'checked' : '' ?>><span><?= $d ?></span></label><?php endforeach; ?></div>
  </fieldset>
  <fieldset><legend>Payout (GCash)</legend>
    <p class="small muted">The GCash account name must match your HaplosPH account name.</p>
    <label>GCash account name<input name="gcash_name" value="<?= e($v['gcash_name']) ?>" required></label>
    <label>GCash number<div class="prefix"><span>+63</span><input name="gcash_number" value="<?= e(substr((string)$v['gcash_number'], 3)) ?>" required inputmode="tel"></div></label>
  </fieldset>
  <button class="btn full"><?= $t ? 'Save' : 'Continue' ?></button>
</form>
<?php show_footer('tech');
