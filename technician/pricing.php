<?php
// Services and prices
// Address: /tech/pricing
// Step 3: choose services and set a price per duration.

$t = require_tech();
$services = get_all('SELECT s.*, c.name cat FROM services s JOIN service_categories c ON c.id = s.category_id WHERE s.active = 1 ORDER BY c.sort_order, s.sort_order');
$mine = [];
foreach (get_all('SELECT * FROM technician_services WHERE technician_id = ?', [$t['id']]) as $r) $mine[(int)$r['service_id']][(int)$r['duration_min']] = $r['price'];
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
        run_query('DELETE FROM technician_services WHERE technician_id = ?', [$t['id']]);
        foreach ($new as [$sid, $d, $p]) run_query('INSERT INTO technician_services (technician_id, service_id, duration_min, price) VALUES (?,?,?,?)', [$t['id'], $sid, $d, $p]);
        if ($t['status'] === 'approved') run_query('UPDATE technicians SET profile_updated_at = NOW() WHERE id = ?', [$t['id']]);
        db()->commit();
        flash('Prices saved.');
        redirect($t['status'] === 'draft' ? '/tech/profile' : '/tech/pricing');
    }
    $mine = [];
    foreach ($services as $s) if (!empty($_POST['on'][$s['id']])) foreach (DURATIONS as $d) if (($_POST['price'][$s['id']][$d] ?? '') !== '') $mine[(int)$s['id']][$d] = $_POST['price'][$s['id']][$d];
}

show_header('Services & prices', 'tech');
?>
<?php if ($t['status'] === 'draft'): ?><ol class="steps"><li class="done">Profile</li><li class="done">Photos &amp; documents</li><li class="on">Services &amp; prices</li><li>Review</li></ol><?php endif; ?>
<h1>Pricing &amp; services</h1>
<p class="muted">Tick each service you offer and set a price for the lengths you offer. HaplosPH keeps <?= e(setting('commission_rate')) ?>% of the service price. The travel fee goes fully to you.</p>
<?php foreach ($errors as $e): ?><div class="flash err"><?= e($e) ?></div><?php endforeach; ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <?php $last = ''; foreach ($services as $s): $on = isset($mine[(int)$s['id']]); ?>
    <?php if ($s['cat'] !== $last): $last = $s['cat']; ?><h2><?= e($s['cat']) ?></h2><?php endif; ?>
    <details class="card svc" <?= $on ? 'open' : '' ?>>
      <summary><label class="check" onclick="event.stopPropagation()"><input type="checkbox" name="on[<?= (int)$s['id'] ?>]" value="1" <?= $on ? 'checked' : '' ?>> <?= e($s['name']) ?></label><span class="muted small"><?= peso($s['min_price']) ?>–<?= peso($s['max_price']) ?></span></summary>
      <div class="price-grid">
        <?php foreach (DURATIONS as $d): ?>
          <label><?= $d ?> min<div class="prefix"><span>₱</span><input type="number" name="price[<?= (int)$s['id'] ?>][<?= $d ?>]" value="<?= e($mine[(int)$s['id']][$d] ?? '') ?>" min="<?= (float)$s['min_price'] ?>" max="<?= (float)$s['max_price'] ?>" step="10" placeholder="—"></div></label>
        <?php endforeach; ?>
      </div>
    </details>
  <?php endforeach; ?>
  <button class="btn full big">Complete quote</button>
</form>
<?php show_footer('tech');
