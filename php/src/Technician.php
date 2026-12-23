<?php
declare(strict_types=1);

const MAX_GALLERY = 6;
const MAX_CERTS = 2;

function require_tech(bool $approvedOnly = false): array
{
    require_login();
    $t = my_technician();
    if (!$t) redirect('/tech/apply');
    if ($approvedOnly && $t['status'] !== 'approved') redirect('/tech/profile');
    return $t;
}

function tech_files(int $techId): array
{
    $out = ['gallery' => [], 'certificate' => [], 'id_front' => [], 'selfie' => [], 'clearance' => []];
    foreach (rows('SELECT * FROM technician_files WHERE technician_id = ? ORDER BY sort_order, id', [$techId]) as $f) $out[$f['kind']][] = $f;
    return $out;
}

/** What is still missing before a technician can submit for review. */
function tech_missing(array $t): array
{
    $f = tech_files((int)$t['id']);
    $miss = [];
    if (count(array_filter($f['gallery'], fn($x) => $x['status'] !== 'rejected')) < 1) $miss[] = 'At least 1 profile photo';
    if (!$f['id_front']) $miss[] = 'A photo of your government ID';
    if (!$f['selfie']) $miss[] = 'A selfie holding your ID';
    if (!$f['clearance']) $miss[] = 'NBI or police clearance';
    if (!val('SELECT COUNT(*) FROM technician_services WHERE technician_id = ?', [$t['id']])) $miss[] = 'A price for at least one service';
    if (!$t['gcash_number']) $miss[] = 'GCash details for payouts';
    return $miss;
}

/** Step 1: profile details. Used both for first-time application and editing. */
function page_tech_apply(): void
{
    $u = require_login();
    if ($u['role'] === 'admin') abort(403, 'Admin accounts can\'t be technicians. Use a separate account.');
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
        if (!val('SELECT id FROM areas WHERE id = ? AND active = 1', [$v['area_id']])) $errors[] = 'Please choose your service area.';
        if (mb_strlen($v['about']) < 30) $errors[] = 'Tell customers a little more about yourself (at least 30 characters).';
        if (has_contact_info($v['about']) || has_contact_info($v['display_name'])) $errors[] = 'Please remove phone numbers, emails and social links from your profile.';
        if (!preg_match('/^\d\d:\d\d$/', $v['work_start']) || !preg_match('/^\d\d:\d\d$/', $v['work_end'])) $errors[] = 'Please set your working hours.';
        if (!$days) $errors[] = 'Choose at least one working day.';
        if (!$v['gcash_number']) $errors[] = 'Please enter a valid GCash mobile number.';
        if ($v['gcash_name'] && mb_strtolower($v['gcash_name']) !== mb_strtolower(clean_name($u['full_name']))) $errors[] = 'The GCash account name must match your account name (' . $u['full_name'] . ').';
        if (!$errors) {
            if ($t) {
                q('UPDATE technicians SET display_name=?, gender=?, religion=?, area_id=?, about=?, work_start=?, work_end=?, work_days=?, gcash_name=?, gcash_number=?, profile_updated_at=NOW() WHERE id=?',
                  [$v['display_name'], $v['gender'], $v['religion'] ?: null, $v['area_id'], $v['about'], $v['work_start'], $v['work_end'], $v['work_days'], $v['gcash_name'], $v['gcash_number'], $t['id']]);
                flash('Profile saved.');
                redirect('/tech/profile');
            }
            q('INSERT INTO technicians (user_id, display_name, gender, religion, area_id, about, work_start, work_end, work_days, gcash_name, gcash_number) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
              [$u['id'], $v['display_name'], $v['gender'], $v['religion'] ?: null, $v['area_id'], $v['about'], $v['work_start'], $v['work_end'], $v['work_days'], $v['gcash_name'], $v['gcash_number']]);
            flash('Step 1 done. Now add your photos and documents.');
            redirect('/tech/photos');
        }
    }
    render($t ? 'Edit profile' : 'Become a technician', function () use ($t, $v, $errors) {
        $days = array_map('intval', explode(',', (string)$v['work_days'])); ?>
      <?php if (!$t): ?><ol class="steps"><li class="on">Profile</li><li>Photos &amp; documents</li><li>Services &amp; prices</li><li>Review</li></ol><?php endif; ?>
      <h1><?= $t ? 'Edit profile' : 'Register as a technician' ?></h1>
      <?php foreach ($errors as $e): ?><div class="flash err"><?= h($e) ?></div><?php endforeach; ?>
      <form method="post" class="card form">
        <?= csrf_field() ?>
        <label>Name shown to customers<input name="display_name" value="<?= h($v['display_name']) ?>" required maxlength="120"></label>
        <fieldset class="seg"><legend>Gender</legend>
          <label><input type="radio" name="gender" value="female" <?= $v['gender'] === 'female' ? 'checked' : '' ?> required> Female</label>
          <label><input type="radio" name="gender" value="male" <?= $v['gender'] === 'male' ? 'checked' : '' ?>> Male</label>
        </fieldset>
        <label>Religion <span class="muted">(optional)</span><select name="religion"><option value="">Prefer not to say</option><?php foreach (['Roman Catholic', 'Christian', 'Iglesia ni Cristo', 'Islam', 'Other'] as $r): ?><option <?= $v['religion'] === $r ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></label>
        <label>Service area (where you're based)<?= area_select('area_id', $v['area_id'] ? (int)$v['area_id'] : null) ?></label>
        <label>About you
          <span class="warn small">Do not include personal information (phone number, social profile, detailed address).</span>
          <textarea name="about" rows="5" maxlength="1500" required placeholder="Tell customers about your work experience, training, personality and strengths."><?= h($v['about']) ?></textarea></label>
        <fieldset><legend>Working hours</legend>
          <div class="row"><label>From<input type="time" name="work_start" value="<?= h(substr((string)$v['work_start'], 0, 5)) ?>" step="1800" required></label>
          <label>To<input type="time" name="work_end" value="<?= h(substr((string)$v['work_end'], 0, 5)) ?>" step="1800" required></label></div>
          <div class="chips-row"><?php foreach ([1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $i => $d): ?><label class="chip-radio"><input type="checkbox" name="work_days[]" value="<?= $i ?>" <?= in_array($i, $days, true) ? 'checked' : '' ?>><span><?= $d ?></span></label><?php endforeach; ?></div>
        </fieldset>
        <fieldset><legend>Payout (GCash)</legend>
          <p class="small muted">The GCash account name must match your HaplosPH account name.</p>
          <label>GCash account name<input name="gcash_name" value="<?= h($v['gcash_name']) ?>" required></label>
          <label>GCash number<div class="prefix"><span>+63</span><input name="gcash_number" value="<?= h(substr((string)$v['gcash_number'], 3)) ?>" required inputmode="tel"></div></label>
        </fieldset>
        <button class="btn full"><?= $t ? 'Save' : 'Continue' ?></button>
      </form>
    <?php }, 'tech');
}

/** Step 2: gallery photos (first approved one is the thumbnail), certificates and private ID documents. */
function page_tech_photos(): void
{
    $t = require_tech();
    if (is_post()) {
        check_csrf();
        $act = input('act');
        try {
            if ($act === 'upload') {
                $kind = input('kind');
                if (!in_array($kind, ['gallery', 'certificate', 'id_front', 'selfie', 'clearance'], true)) throw new RuntimeException('Unknown upload type.');
                $files = uploaded_files('files');
                if (!$files) throw new RuntimeException('Please choose a photo first.');
                $have = (int)val("SELECT COUNT(*) FROM technician_files WHERE technician_id = ? AND kind = ? AND status <> 'rejected'", [$t['id'], $kind]);
                $max = ['gallery' => MAX_GALLERY, 'certificate' => MAX_CERTS][$kind] ?? 1;
                if (in_array($kind, ['id_front', 'selfie', 'clearance'], true)) {
                    // Replace the old document.
                    foreach (rows('SELECT * FROM technician_files WHERE technician_id = ? AND kind = ?', [$t['id'], $kind]) as $old) {
                        @unlink(UPLOAD_DIR . '/' . $old['path']);
                        q('DELETE FROM technician_files WHERE id = ?', [$old['id']]);
                    }
                    $have = 0;
                }
                if ($have + count($files) > $max) throw new RuntimeException("You can have up to $max " . ($kind === 'gallery' ? 'profile photos' : 'files') . ' here. Delete one first.');
                $sort = (int)val('SELECT COALESCE(MAX(sort_order), 0) FROM technician_files WHERE technician_id = ? AND kind = ?', [$t['id'], $kind]);
                foreach ($files as $f) {
                    q('INSERT INTO technician_files (technician_id, kind, path, sort_order) VALUES (?,?,?,?)', [$t['id'], $kind, save_image($f), ++$sort]);
                }
                if ($t['status'] === 'approved' && $kind === 'gallery') q('UPDATE technicians SET profile_updated_at = NOW() WHERE id = ?', [$t['id']]);
                flash(count($files) . ' photo' . (count($files) > 1 ? 's' : '') . ' uploaded. ' . (in_array($kind, ['gallery', 'certificate'], true) ? 'Customers see them after our team approves them.' : ''));
            } elseif ($act === 'delete') {
                $f = row('SELECT * FROM technician_files WHERE id = ? AND technician_id = ?', [(int)input('id'), $t['id']]);
                if ($f) { @unlink(UPLOAD_DIR . '/' . $f['path']); q('DELETE FROM technician_files WHERE id = ?', [$f['id']]); flash('Photo deleted.'); }
            } elseif ($act === 'first') {
                $f = row("SELECT * FROM technician_files WHERE id = ? AND technician_id = ? AND kind = 'gallery'", [(int)input('id'), $t['id']]);
                if ($f) { q("UPDATE technician_files SET sort_order = sort_order + 1 WHERE technician_id = ? AND kind = 'gallery'", [$t['id']]); q('UPDATE technician_files SET sort_order = 0 WHERE id = ?', [$f['id']]); flash('Thumbnail changed.'); }
            }
        } catch (RuntimeException $e) {
            flash($e->getMessage(), 'err');
        }
        redirect('/tech/photos');
    }
    $files = tech_files((int)$t['id']);
    render('Photos & documents', function () use ($t, $files) { ?>
      <?php if ($t['status'] === 'draft'): ?><ol class="steps"><li class="done">Profile</li><li class="on">Photos &amp; documents</li><li>Services &amp; prices</li><li>Review</li></ol><?php endif; ?>
      <h1>Photos &amp; documents</h1>
      <section class="card">
        <h2>Profile photos <span class="muted small">(<?= count($files['gallery']) ?>/<?= MAX_GALLERY ?>)</span></h2>
        <p class="warn small">Clear, front-facing photo. Neat and modest, no third-party logos. No personal information (phone number, social profile, address). <b>Your first photo is your thumbnail.</b></p>
        <div class="file-grid">
          <?php foreach ($files['gallery'] as $i => $f) file_tile($f, $i === 0 ? 'Thumbnail' : '', true); ?>
          <?php if (count($files['gallery']) < MAX_GALLERY) upload_tile('gallery', true); ?>
        </div>
      </section>
      <section class="card">
        <h2>Certificates <span class="muted small">(optional, up to <?= MAX_CERTS ?>)</span></h2>
        <p class="small muted">TESDA or training certificates. Customers can see these once approved.</p>
        <div class="file-grid"><?php foreach ($files['certificate'] as $f) file_tile($f); ?><?php if (count($files['certificate']) < MAX_CERTS) upload_tile('certificate', true); ?></div>
      </section>
      <section class="card">
        <h2>Verification documents</h2>
        <p class="small muted">Private. Only HaplosPH staff can see these.</p>
        <div class="file-grid">
          <?php foreach (['id_front' => 'Government ID', 'selfie' => 'Selfie holding your ID', 'clearance' => 'NBI / police clearance'] as $k => $label): ?>
            <div><p class="small"><b><?= $label ?></b></p><?php if ($files[$k]) file_tile($files[$k][0]); else upload_tile($k, false); ?></div>
          <?php endforeach; ?>
        </div>
      </section>
      <a class="btn full" href="<?= $t['status'] === 'draft' ? '/tech/pricing' : '/tech/profile' ?>"><?= $t['status'] === 'draft' ? 'Continue' : 'Done' ?></a>
    <?php }, 'tech');
}

function file_tile(array $f, string $label = '', bool $canMakeFirst = false): void
{ ?>
    <div class="file-tile">
      <img src="/file/<?= (int)$f['id'] ?>" alt="">
      <?php if ($label): ?><span class="tag"><?= h($label) ?></span><?php endif; ?>
      <div class="file-meta"><?= status_badge($f['status']) ?><?php if ($f['reject_reason']): ?><span class="small err-text"><?= h($f['reject_reason']) ?></span><?php endif; ?></div>
      <div class="file-actions">
        <?php if ($canMakeFirst && !$label && $f['kind'] === 'gallery'): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="act" value="first"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="link small">Make thumbnail</button></form>
        <?php endif; ?>
        <form method="post" class="inline" data-confirm="Delete this photo?"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="link small danger">Delete</button></form>
      </div>
    </div>
<?php }

function upload_tile(string $kind, bool $multiple): void
{ ?>
    <form method="post" enctype="multipart/form-data" class="upload-tile">
      <?= csrf_field() ?><input type="hidden" name="act" value="upload"><input type="hidden" name="kind" value="<?= h($kind) ?>">
      <label><input type="file" name="files[]" accept="image/jpeg,image/png,image/webp" <?= $multiple ? 'multiple' : '' ?> data-autoupload><span>＋<br>Add image</span></label>
    </form>
<?php }

/** Step 3: choose services and set a price per duration. */
function page_tech_pricing(): void
{
    $t = require_tech();
    $services = rows('SELECT s.*, c.name cat FROM services s JOIN service_categories c ON c.id = s.category_id WHERE s.active = 1 ORDER BY c.sort_order, s.sort_order');
    $mine = [];
    foreach (rows('SELECT * FROM technician_services WHERE technician_id = ?', [$t['id']]) as $r) $mine[(int)$r['service_id']][(int)$r['duration_min']] = $r['price'];
    $errors = [];
    if (is_post()) {
        check_csrf();
        $new = [];
        foreach ($services as $s) {
            if (empty($_POST['on'][$s['id']])) continue;
            foreach (DURATIONS as $d) {
                $p = trim((string)($_POST['price'][$s['id']][$d] ?? ''));
                if ($p === '') continue;
                $p = (float)$p;
                if ($p < (float)$s['min_price'] || $p > (float)$s['max_price']) {
                    $errors[] = "{$s['name']} ($d min) must be between " . peso($s['min_price']) . ' and ' . peso($s['max_price']) . '.';
                    continue;
                }
                $new[] = [(int)$s['id'], $d, $p];
            }
        }
        if (!$new && !$errors) $errors[] = 'Add at least one service: please set a price for at least one service you provide.';
        if (!$errors) {
            db()->beginTransaction();
            q('DELETE FROM technician_services WHERE technician_id = ?', [$t['id']]);
            foreach ($new as [$sid, $d, $p]) q('INSERT INTO technician_services (technician_id, service_id, duration_min, price) VALUES (?,?,?,?)', [$t['id'], $sid, $d, $p]);
            if ($t['status'] === 'approved') q('UPDATE technicians SET profile_updated_at = NOW() WHERE id = ?', [$t['id']]);
            db()->commit();
            flash('Prices saved.');
            redirect($t['status'] === 'draft' ? '/tech/profile' : '/tech/pricing');
        }
        $mine = [];
        foreach ($services as $s) if (!empty($_POST['on'][$s['id']])) foreach (DURATIONS as $d) if (($_POST['price'][$s['id']][$d] ?? '') !== '') $mine[(int)$s['id']][$d] = $_POST['price'][$s['id']][$d];
    }
    render('Services & prices', function () use ($t, $services, $mine, $errors) { ?>
      <?php if ($t['status'] === 'draft'): ?><ol class="steps"><li class="done">Profile</li><li class="done">Photos &amp; documents</li><li class="on">Services &amp; prices</li><li>Review</li></ol><?php endif; ?>
      <h1>Pricing &amp; services</h1>
      <p class="muted">Tick each service you offer and set a price for the lengths you offer. HaplosPH keeps <?= h(setting('commission_rate')) ?>% of the service price. The travel fee goes fully to you.</p>
      <?php foreach ($errors as $e): ?><div class="flash err"><?= h($e) ?></div><?php endforeach; ?>
      <form method="post" class="form">
        <?= csrf_field() ?>
        <?php $last = ''; foreach ($services as $s): $on = isset($mine[(int)$s['id']]); ?>
          <?php if ($s['cat'] !== $last): $last = $s['cat']; ?><h2><?= h($s['cat']) ?></h2><?php endif; ?>
          <details class="card svc" <?= $on ? 'open' : '' ?>>
            <summary><label class="check" onclick="event.stopPropagation()"><input type="checkbox" name="on[<?= (int)$s['id'] ?>]" value="1" <?= $on ? 'checked' : '' ?>> <?= h($s['name']) ?></label><span class="muted small"><?= peso($s['min_price']) ?>–<?= peso($s['max_price']) ?></span></summary>
            <div class="price-grid">
              <?php foreach (DURATIONS as $d): ?>
                <label><?= $d ?> min<div class="prefix"><span>₱</span><input type="number" name="price[<?= (int)$s['id'] ?>][<?= $d ?>]" value="<?= h($mine[(int)$s['id']][$d] ?? '') ?>" min="<?= (float)$s['min_price'] ?>" max="<?= (float)$s['max_price'] ?>" step="10" placeholder="—"></div></label>
              <?php endforeach; ?>
            </div>
          </details>
        <?php endforeach; ?>
        <button class="btn full big">Complete quote</button>
      </form>
    <?php }, 'tech');
}

/** Profile overview, application status and submit-for-review. */
function page_tech_profile(): void
{
    $t = require_tech();
    if (is_post()) {
        check_csrf();
        if (input('act') === 'submit' && in_array($t['status'], ['draft', 'changes_requested', 'rejected'], true)) {
            $missing = tech_missing($t);
            if ($missing) {
                flash('Still missing: ' . implode(', ', $missing) . '.', 'err');
            } else {
                q("UPDATE technicians SET status = 'pending', admin_note = NULL WHERE id = ?", [$t['id']]);
                foreach (rows("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $a) notify((int)$a['id'], 'New technician application', $t['display_name'], '/admin/technician/' . $t['id']);
                flash('Sent for review! We usually reply within 1–2 working days.');
            }
        }
        redirect('/tech/profile');
    }
    $t = my_technician();
    $files = tech_files((int)$t['id']);
    $prices = tech_prices((int)$t['id']);
    $missing = tech_missing($t);
    $area = row('SELECT * FROM areas WHERE id = ?', [$t['area_id']]);
    render('My profile', function () use ($t, $files, $prices, $missing, $area) { ?>
      <?php if ($t['status'] === 'draft'): ?><ol class="steps"><li class="done">Profile</li><li class="done">Photos &amp; documents</li><li class="done">Services &amp; prices</li><li class="on">Review</li></ol><?php endif; ?>
      <div class="head-row"><h1>My profile</h1><?= status_badge($t['status']) ?></div>
      <?php if ($t['status'] === 'pending'): ?><div class="flash info">Your application is with our team. We'll notify you here.</div>
      <?php elseif ($t['status'] === 'changes_requested'): ?><div class="flash err"><b>Please update your profile:</b> <?= h($t['admin_note']) ?></div>
      <?php elseif ($t['status'] === 'rejected'): ?><div class="flash err"><b>Application not approved.</b> <?= h($t['admin_note']) ?></div>
      <?php elseif ($t['status'] === 'suspended'): ?><div class="flash err"><b>Your technician account is suspended.</b> <?= h($t['admin_note']) ?> Contact support.</div><?php endif; ?>
      <?php if (in_array($t['status'], ['draft', 'changes_requested', 'rejected'], true)): ?>
        <section class="card">
          <h2>Ready to submit?</h2>
          <?php if ($missing): ?><p>Still needed:</p><ul class="checklist"><?php foreach ($missing as $m): ?><li><?= h($m) ?></li><?php endforeach; ?></ul>
          <?php else: ?><p>Everything's in. Send your profile to the HaplosPH team for review.</p><?php endif; ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="submit"><button class="btn full" <?= $missing ? 'disabled' : '' ?>>Submit for review</button></form>
        </section>
      <?php endif; ?>
      <section class="card">
        <div class="head-row"><h2>Details</h2><a class="chip" href="/tech/apply">Edit</a></div>
        <dl class="dl">
          <dt>Name</dt><dd><?= h($t['display_name']) ?> · <?= $t['gender'] === 'female' ? 'Female' : 'Male' ?></dd>
          <dt>Area</dt><dd><?= h($area['district'] . ', ' . $area['province']) ?></dd>
          <dt>Hours</dt><dd><?= h(date('g:i A', strtotime($t['work_start']))) ?>–<?= h(date('g:i A', strtotime($t['work_end']))) ?>, <?= h(days_label($t['work_days'])) ?></dd>
          <dt>GCash</dt><dd><?= h($t['gcash_name']) ?> · <?= h($t['gcash_number']) ?></dd>
          <dt>About</dt><dd class="pre"><?= h($t['about']) ?></dd>
        </dl>
      </section>
      <section class="card">
        <div class="head-row"><h2>Photos</h2><a class="chip" href="/tech/photos">Manage</a></div>
        <div class="thumbs"><?php foreach ($files['gallery'] as $f): ?><div class="thumb-s"><img src="/file/<?= (int)$f['id'] ?>" alt=""><?= status_badge($f['status']) ?></div><?php endforeach; ?></div>
      </section>
      <section class="card">
        <div class="head-row"><h2>Services &amp; prices</h2><a class="chip" href="/tech/pricing">Edit</a></div>
        <table class="prices"><?php foreach ($prices as $p): ?><tr><td><?= h($p['name']) ?> <span class="muted"><?= (int)$p['duration_min'] ?> min</span></td><td class="num"><?= peso($p['price']) ?></td></tr><?php endforeach; ?></table>
      </section>
      <section class="card list-links">
        <a href="/tech/manual">Work manual &amp; rules</a>
        <a href="/report">Report a problem</a>
        <a href="/">Want a massage? Open the customer site</a>
      </section>
    <?php }, 'tech');
}

function page_tech_dashboard(): void
{
    $t = require_tech();
    if ($t['status'] !== 'approved') redirect('/tech/profile');
    if (is_post()) {
        check_csrf();
        if (input('act') === 'availability') {
            $to = input('to') === 'ready' ? 'ready' : 'resting';
            q('UPDATE technicians SET availability = ?, missed_in_row = 0 WHERE id = ?', [$to, $t['id']]);
            flash($to === 'ready' ? 'You are Ready. New requests will ring here.' : 'You are Resting. You won\'t get new requests.');
        }
        redirect('/tech');
    }
    $pending = rows("SELECT b.*, s.name service, a.district FROM bookings b JOIN services s ON s.id = b.service_id JOIN areas a ON a.id = b.area_id WHERE b.technician_id = ? AND b.status = 'pending' ORDER BY b.created_at", [$t['id']]);
    $upcoming = rows("SELECT b.*, s.name service, a.district FROM bookings b JOIN services s ON s.id = b.service_id JOIN areas a ON a.id = b.area_id WHERE b.technician_id = ? AND b.status IN ('accepted','on_the_way','arrived','in_session') ORDER BY b.scheduled_at", [$t['id']]);
    $week = row("SELECT COUNT(*) n, COALESCE(SUM(technician_earning + tip), 0) earned FROM bookings WHERE technician_id = ? AND status = 'completed' AND completed_at >= CURDATE() - INTERVAL WEEKDAY(CURDATE()) DAY", [$t['id']]);
    $month = row("SELECT COUNT(*) n, COALESCE(SUM(technician_earning + tip), 0) earned FROM bookings WHERE technician_id = ? AND status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')", [$t['id']]);
    render('Dashboard', function () use ($t, $pending, $upcoming, $week, $month) { ?>
      <section class="hello">
        <div><p class="muted">Hello,</p><h1><?= h($t['display_name']) ?></h1></div>
        <form method="post" class="avail"><?= csrf_field() ?><input type="hidden" name="act" value="availability">
          <button name="to" value="<?= $t['availability'] === 'ready' ? 'resting' : 'ready' ?>" class="switch <?= $t['availability'] ?>" aria-pressed="<?= $t['availability'] === 'ready' ? 'true' : 'false' ?>"><span></span><?= $t['availability'] === 'ready' ? 'Ready' : 'Resting' ?></button>
        </form>
      </section>
      <div class="stats">
        <div class="stat"><span>This week</span><b><?= peso($week['earned']) ?></b><small><?= plural((int)$week['n'], 'job') ?></small></div>
        <div class="stat"><span>This month</span><b><?= peso($month['earned']) ?></b><small><?= plural((int)$month['n'], 'job') ?></small></div>
        <div class="stat"><span>Rating</span><b><?= $t['rating_count'] ? number_format((float)$t['rating_avg'], 1) . ' ★' : 'New' ?></b><small><?= plural((int)$t['rating_count'], 'review') ?></small></div>
      </div>
      <h2>New requests</h2>
      <div data-requests="<?= count($pending) ?>" data-refresh="15">
      <?php if (!$pending): ?><p class="muted"><?= $t['availability'] === 'ready' ? 'No requests right now. Keep this page open, it rings when one arrives.' : 'You are Resting. Switch to Ready to get requests.' ?></p><?php endif; ?>
      <?php foreach ($pending as $b) request_card($b); ?>
      </div>
      <h2>Upcoming jobs</h2>
      <?php if (!$upcoming): ?><p class="muted">No upcoming jobs.</p><?php endif; ?>
      <div class="stack"><?php foreach ($upcoming as $b): ?>
        <a class="card booking-row" href="/tech/job/<?= h($b['code']) ?>"><div><b><?= h($b['service']) ?></b> · <?= (int)$b['duration_min'] ?> min<br><span class="muted small"><?= h(fmt_dt($b['scheduled_at'], 'D, M j · g:i A')) ?> · <?= h($b['district']) ?></span></div><div class="right"><?= status_badge($b['status']) ?><br><b><?= peso($b['technician_earning']) ?></b></div></a>
      <?php endforeach; ?></div>
    <?php }, 'tech');
}

function request_card(array $b): void
{ ?>
    <article class="card request">
      <div class="head-row"><b>New booking request</b><span class="badge wait"><span data-countdown="<?= strtotime($b['expires_at']) ?>"></span> to reply</span></div>
      <dl class="dl">
        <dt>Service</dt><dd><?= h($b['service']) ?>, <?= (int)$b['duration_min'] ?> min</dd>
        <dt>When</dt><dd><?= h(fmt_dt($b['scheduled_at'], 'D, M j · g:i A')) ?></dd>
        <dt>Where</dt><dd><?= h($b['district']) ?> · <?= h($b['distance_km']) ?> km <span class="muted small">(full address after you accept)</span></dd>
        <dt>You earn</dt><dd><b><?= peso($b['technician_earning']) ?></b> <span class="muted small">incl. <?= peso($b['travel_fee']) ?> travel · customer pays cash <?= peso($b['total']) ?></span></dd>
      </dl>
      <form method="post" action="/tech/job/<?= h($b['code']) ?>" class="row">
        <?= csrf_field() ?>
        <button class="btn" name="act" value="accepted">Accept booking</button>
        <button class="btn ghost danger" name="act" value="declined" data-confirm="Decline this booking?">Decline</button>
      </form>
    </article>
<?php }

function page_tech_jobs(): void
{
    $t = require_tech(true);
    $tab = input('tab', 'active');
    $cond = match ($tab) {
        'done' => "b.status = 'completed'",
        'other' => "b.status IN ('declined','expired','cancelled')",
        default => "b.status IN ('pending','accepted','on_the_way','arrived','in_session')",
    };
    $list = rows("SELECT b.*, s.name service, a.district FROM bookings b JOIN services s ON s.id = b.service_id JOIN areas a ON a.id = b.area_id WHERE b.technician_id = ? AND $cond ORDER BY b.scheduled_at " . ($tab === 'active' ? 'ASC' : 'DESC') . ' LIMIT 200', [$t['id']]);
    render('Jobs', function () use ($list, $tab) { ?>
      <h1>Jobs</h1>
      <nav class="tabs"><?php foreach (['active' => 'Active', 'done' => 'Completed', 'other' => 'Cancelled / missed'] as $k => $l): ?><a href="?tab=<?= $k ?>"<?= $tab === $k ? ' class="on"' : '' ?>><?= $l ?></a><?php endforeach; ?></nav>
      <?php if (!$list): ?><div class="empty"><p>Nothing here yet.</p></div><?php endif; ?>
      <div class="stack"><?php foreach ($list as $b): ?>
        <a class="card booking-row" href="/tech/job/<?= h($b['code']) ?>"><div><b><?= h($b['service']) ?></b> · <?= (int)$b['duration_min'] ?> min<br><span class="muted small"><?= h(fmt_dt($b['scheduled_at'], 'D, M j · g:i A')) ?> · <?= h($b['district']) ?> · <?= h($b['code']) ?></span></div><div class="right"><?= status_badge($b['status']) ?><br><b><?= peso($b['technician_earning'] + $b['tip']) ?></b></div></a>
      <?php endforeach; ?></div>
    <?php }, 'tech');
}

function page_tech_job(string $code): void
{
    $t = require_tech(true);
    $b = load_booking($code) ?? abort(404);
    if ((int)$b['technician_id'] !== (int)$t['id']) abort(404);
    if (is_post()) {
        check_csrf();
        $act = input('act');
        if ($act === 'review' && $b['status'] === 'completed') {
            if (!val("SELECT id FROM reviews WHERE booking_id = ? AND direction = 'tech_to_customer'", [$b['id']])) {
                q("INSERT INTO reviews (booking_id, direction, reviewer_id, rating, comment) VALUES (?, 'tech_to_customer', ?, ?, ?)", [$b['id'], $t['user_id'], max(1, min(5, (int)input('rating'))), mb_substr(input('comment'), 0, 500) ?: null]);
                flash('Thanks for rating the customer.');
            }
        } elseif (in_array($act, ['accepted', 'declined', 'on_the_way', 'arrived', 'in_session', 'completed', 'cancelled'], true)) {
            $note = $act === 'cancelled' ? mb_substr(input('reason', 'Cancelled by technician'), 0, 200) : ($act === 'declined' ? 'Technician declined' : '');
            $err = transition($b, $act, 'technician', (int)$t['user_id'], $note);
            flash($err ?? ['accepted' => 'Booking accepted! The full address is now shown.', 'declined' => 'Booking declined.', 'on_the_way' => 'Customer notified that you are on the way.', 'arrived' => 'Customer notified that you arrived.', 'in_session' => 'Session started. Timer is running.', 'completed' => 'Session complete. Collect the cash payment.', 'cancelled' => 'Booking cancelled.'][$act], $err ? 'err' : 'ok');
        }
        redirect(str_contains($_SERVER['HTTP_REFERER'] ?? '', '/tech/job/') ? '/tech/job/' . $code : (in_array($act, ['accepted'], true) ? '/tech/job/' . $code : '/tech'));
    }
    $review = row("SELECT * FROM reviews WHERE booking_id = ? AND direction = 'tech_to_customer'", [$b['id']]);
    $custReview = row("SELECT * FROM reviews WHERE booking_id = ? AND direction = 'customer_to_tech'", [$b['id']]);
    $custStats = row("SELECT COUNT(*) n, AVG(rv.rating) r FROM bookings b2 LEFT JOIN reviews rv ON rv.booking_id = b2.id AND rv.direction = 'tech_to_customer' WHERE b2.customer_id = ? AND b2.status = 'completed'", [$b['customer_id']]);
    render('Job ' . $code, function () use ($b, $t, $review, $custReview, $custStats) {
        $show = address_visible_to_tech($b) || $b['status'] === 'completed'; ?>
      <a class="back" href="/tech/jobs">← Jobs</a>
      <div class="head-row"><h1><?= h($b['service_name']) ?> · <?= (int)$b['duration_min'] ?> min</h1><?= status_badge($b['status']) ?></div>
      <?php if ($b['status'] === 'pending') request_card(['service' => $b['service_name']] + $b); ?>
      <?php if ($b['status'] === 'in_session'): ?>
        <div class="timer card" data-timer-start="<?= strtotime($b['started_at']) ?>" data-timer-minutes="<?= (int)$b['duration_min'] ?>"><span class="muted">Session time</span><b data-timer>0:00</b><span class="small muted">of <?= (int)$b['duration_min'] ?>:00</span></div>
      <?php endif; ?>
      <section class="card">
        <dl class="dl">
          <dt>Customer</dt><dd><?= h(explode(' ', $b['customer_name'])[0]) ?> <span class="muted small"><?= (int)$custStats['n'] ?> completed bookings<?= $custStats['r'] ? ' · ' . number_format((float)$custStats['r'], 1) . '★ from technicians' : '' ?></span></dd>
          <dt>When</dt><dd><?= h(fmt_dt($b['scheduled_at'], 'l, M j · g:i A')) ?></dd>
          <dt>Where</dt><dd><?php if ($show): ?><?= h($b['address']) ?><br><?php endif; ?><span class="muted"><?= h($b['district'] . ', ' . $b['province']) ?> · <?= h($b['distance_km']) ?> km</span>
            <?php if ($show && $b['status'] !== 'completed'): ?><br><a class="small" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= urlencode($b['address'] . ', ' . $b['district'] . ', ' . $b['province']) ?>">Open in Google Maps</a><?php endif; ?></dd>
          <?php if ($b['notes']): ?><dt>Notes</dt><dd><?= h($b['notes']) ?></dd><?php endif; ?>
          <dt>Collect in cash</dt><dd><b><?= peso($b['total']) ?></b><?= $b['tip'] > 0 ? ' + ' . peso($b['tip']) . ' tip' : '' ?></dd>
          <dt>You earn</dt><dd><?= peso($b['technician_earning'] + $b['tip']) ?> <span class="muted small">(service <?= peso($b['service_price']) ?> − <?= h((float)$b['commission_rate']) ?>% commission <?= peso($b['commission']) ?> + travel <?= peso($b['travel_fee']) ?><?= $b['tip'] > 0 ? ' + tip' : '' ?>)</span></dd>
          <?php if ($b['discount'] > 0): ?><dt>Discount</dt><dd><?= peso($b['discount']) ?> <span class="muted small">paid by HaplosPH, deducted from what you owe us</span></dd><?php endif; ?>
        </dl>
        <form method="post" class="actions"><?= csrf_field() ?>
          <?php if ($b['status'] === 'accepted'): ?><button class="btn big" name="act" value="on_the_way">I'm on the way</button>
            <button class="btn ghost danger" name="act" value="cancelled" data-confirm="Cancel this confirmed booking? Frequent cancellations lead to violations.">Cancel</button>
          <?php elseif ($b['status'] === 'on_the_way'): ?><button class="btn big" name="act" value="arrived">I've arrived</button>
          <?php elseif ($b['status'] === 'arrived'): ?><button class="btn big" name="act" value="in_session">Start session</button>
          <?php elseif ($b['status'] === 'in_session'): ?><button class="btn big" name="act" value="completed" data-confirm="Mark the session as complete and confirm you collected <?= h(peso($b['total'])) ?> in cash?">Complete session</button><?php endif; ?>
        </form>
      </section>
      <?php if (in_array($b['status'], ['on_the_way', 'arrived', 'in_session'], true)): ?><a class="sos" href="/report?booking=<?= h($b['code']) ?>&sos=1">SOS · I need help</a><?php endif; ?>
      <?php if ($b['status'] === 'completed'): ?>
        <?php if ($custReview): ?><section class="card"><h3>Customer's rating</h3><?= stars((float)$custReview['rating']) ?><?php if ($custReview['comment']): ?><p><?= h($custReview['comment']) ?></p><?php endif; ?></section><?php endif; ?>
        <?php if (!$review): ?>
          <form method="post" class="card form"><?= csrf_field() ?><input type="hidden" name="act" value="review">
            <h2>Rate the customer</h2><p class="small muted">Only HaplosPH and other technicians see this. It helps keep everyone safe.</p>
            <div class="rate"><?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="r<?= $i ?>" name="rating" value="<?= $i ?>" required><label for="r<?= $i ?>">★</label><?php endfor; ?></div>
            <label>Comment <span class="muted">(optional)</span><textarea name="comment" maxlength="500"></textarea></label>
            <button class="btn">Submit</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($b['status'] !== 'pending') chat_box($b, (int)$t['user_id'], in_array($b['status'], ACTIVE_STATUSES, true)); ?>
      <section class="card"><h3>Timeline</h3><?php timeline($b); ?></section>
    <?php }, 'tech');
}

function page_tech_earnings(): void
{
    $t = require_tech(true);
    $from = input('from', date('Y-m-01'));
    $to = input('to', date('Y-m-d'));
    if (!strtotime($from)) $from = date('Y-m-01');
    if (!strtotime($to)) $to = date('Y-m-d');
    $list = rows("SELECT b.*, s.name service FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.technician_id = ? AND b.status = 'completed' AND DATE(b.completed_at) BETWEEN ? AND ? ORDER BY b.completed_at DESC", [$t['id'], $from, $to]);
    if (input('export') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="haplosph-earnings-' . $from . '-to-' . $to . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Completed', 'Booking', 'Service', 'Minutes', 'Service price', 'Commission', 'Travel fee', 'Tip', 'Your earning', 'Customer paid', 'Payment']);
        foreach ($list as $b) fputcsv($out, [$b['completed_at'], $b['code'], $b['service'], $b['duration_min'], $b['service_price'], $b['commission'], $b['travel_fee'], $b['tip'], $b['technician_earning'] + $b['tip'], $b['total'] + $b['tip'], $b['payment_method']]);
        exit;
    }
    $sum = ['jobs' => count($list), 'earned' => 0.0, 'commission' => 0.0, 'tips' => 0.0, 'owed' => 0.0];
    foreach ($list as $b) {
        $sum['earned'] += $b['technician_earning'] + $b['tip'];
        $sum['commission'] += $b['commission'];
        $sum['tips'] += $b['tip'];
    }
    $balance = 0.0;
    foreach (rows("SELECT * FROM bookings WHERE technician_id = ? AND status = 'completed' AND payout_id IS NULL", [$t['id']]) as $b) $balance += settlement_amount($b);
    render('Earnings', function () use ($list, $sum, $from, $to, $balance) { ?>
      <h1>Earnings</h1>
      <form class="filters" method="get"><label>From<input type="date" name="from" value="<?= h($from) ?>"></label><label>To<input type="date" name="to" value="<?= h($to) ?>"></label><button class="btn sm">Show</button>
        <a class="chip" href="?from=<?= h($from) ?>&to=<?= h($to) ?>&export=csv">Download CSV</a></form>
      <div class="stats">
        <div class="stat"><span>You earned</span><b><?= peso($sum['earned']) ?></b><small><?= plural($sum['jobs'], 'job') ?></small></div>
        <div class="stat"><span>Tips</span><b><?= peso($sum['tips']) ?></b></div>
        <div class="stat"><span>HaplosPH commission</span><b><?= peso($sum['commission']) ?></b><small><?= h(setting('commission_rate')) ?>% of service price</small></div>
        <div class="stat <?= $balance < 0 ? 'bad' : 'good' ?>"><span><?= $balance < 0 ? 'You owe HaplosPH' : 'HaplosPH owes you' ?></span><b><?= peso(abs($balance)) ?></b><small>unsettled, all time</small></div>
      </div>
      <p class="small muted">Customers pay you in cash, so the commission (minus any discount HaplosPH funded) is settled with HaplosPH each week via GCash.</p>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Date</th><th>Service</th><th class="num">Price</th><th class="num">Commission</th><th class="num">Travel</th><th class="num">Tip</th><th class="num">You earn</th></tr></thead>
        <tbody><?php foreach ($list as $b): ?><tr><td><a href="/tech/job/<?= h($b['code']) ?>"><?= h(fmt_dt($b['completed_at'], 'M j')) ?></a></td><td><?= h($b['service']) ?> <span class="muted"><?= (int)$b['duration_min'] ?>m</span></td><td class="num"><?= peso($b['service_price']) ?></td><td class="num">−<?= peso($b['commission']) ?></td><td class="num"><?= peso($b['travel_fee']) ?></td><td class="num"><?= peso($b['tip']) ?></td><td class="num"><b><?= peso($b['technician_earning'] + $b['tip']) ?></b></td></tr><?php endforeach; ?>
        <?php if (!$list): ?><tr><td colspan="7" class="muted center">No completed jobs in this period.</td></tr><?php endif; ?></tbody>
      </table></div>
    <?php }, 'tech');
}

function page_tech_manual(): void
{
    require_tech();
    render('Work manual', function () { ?>
      <article class="card prose">
        <h1>Work manual &amp; rules</h1>
        <ol>
          <li><b>Reply fast.</b> Requests expire after <?= (int)setting('accept_timeout_minutes', '15') ?> minutes. After <?= (int)setting('auto_resting_after_missed', '3') ?> missed requests in a row you are set to Resting.</li>
          <li><b>Keep it in the app.</b> Don't share your number or social accounts, and don't take bookings outside HaplosPH.</li>
          <li><b>Tap each step.</b> On the way → Arrived → Start session → Complete. The customer sees each update and it protects you in disputes.</li>
          <li><b>Be on time</b> and bring your own clean towels, oils and tools.</li>
          <li><b>Professional services only.</b> End the session and press SOS if a customer asks for anything inappropriate or you feel unsafe.</li>
          <li><b>Collect payment</b> in cash after the session. The amount is shown on the job page.</li>
          <li><b>Settle weekly.</b> HaplosPH's commission is settled every Monday by GCash.</li>
          <li><b>Photos</b> must be clear, front-facing, neat and modest, with no logos or contact details.</li>
        </ol>
      </article>
    <?php }, 'tech');
}
