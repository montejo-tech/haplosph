<?php
// One technician's public profile
// Address: /t/5  (5 is $id, the technician)

$t = get_one("SELECT t.*, a.district, a.province, a.lat, a.lng FROM technicians t JOIN areas a ON a.id = t.area_id JOIN users u ON u.id = t.user_id WHERE t.id = ? AND t.status = 'approved' AND u.status = 'active'", [$id]) ?? show_error(404);
$photos = get_all("SELECT * FROM technician_files WHERE technician_id = ? AND kind = 'gallery' AND status = 'approved' ORDER BY sort_order, id", [$id]);
$certs = get_all("SELECT * FROM technician_files WHERE technician_id = ? AND kind = 'certificate' AND status = 'approved'", [$id]);
$prices = tech_prices($id);
$reviews = get_all("SELECT rv.*, u.full_name, s.name service FROM reviews rv JOIN bookings b ON b.id = rv.booking_id JOIN users u ON u.id = rv.reviewer_id JOIN services s ON s.id = b.service_id
                 WHERE b.technician_id = ? AND rv.direction = 'customer_to_tech' AND rv.hidden = 0 ORDER BY rv.id DESC LIMIT 20", [$id]);
$earliest = $t['availability'] === 'ready' ? earliest_slot($t, busy_slots([$id])[$id] ?? []) : null;
$loc = my_location();
$km = $loc ? distance_km($loc['lat'], $loc['lng'], (float)$t['lat'], (float)$t['lng']) : null;

show_header($t['display_name']);
?>
<a class="back" href="javascript:history.back()">← Back</a>
<div class="profile">
  <div class="gallery">
    <?php foreach ($photos ?: [null] as $p): ?><img src="<?= e(file_url($p)) ?>" alt="Photo of <?= e($t['display_name']) ?>"><?php endforeach; ?>
  </div>
  <div class="pinfo">
    <h1><?= e($t['display_name']) ?></h1>
    <p><?= stars((float)$t['rating_avg'], (int)$t['rating_count']) ?> · <?= (int)$t['orders_count'] ?> orders</p>
    <p class="muted"><?= e($t['district'] . ', ' . $t['province']) ?><?= $km !== null ? ' · ' . e(number_format($km, 1)) . ' km away' : '' ?> · <?= $t['gender'] === 'female' ? 'Female' : 'Male' ?></p>
    <p><?= status_badge($t['availability']) ?> <?= $earliest ? 'Earliest ' . e(date('D, M j g:i A', $earliest)) : '' ?></p>
    <p class="small muted">Works <?= e(date('g:i A', strtotime($t['work_start']))) ?>–<?= e(date('g:i A', strtotime($t['work_end']))) ?>, <?= e(days_label($t['work_days'])) ?></p>
    <?php if ($t['availability'] === 'ready'): ?><a class="btn full" href="/book/<?= (int)$t['id'] ?>">Book <?= e(explode(' ', $t['display_name'])[0]) ?></a>
    <?php else: ?><p class="hint">Resting right now. Save them to Favorites and check back later.</p><?php endif; ?>
  </div>
</div>
<section class="card"><h2>About</h2><p class="pre"><?= e($t['about']) ?></p>
  <?php if ($certs): ?><h3>Certificates</h3><div class="thumbs"><?php foreach ($certs as $c): ?><a href="<?= e(file_url($c)) ?>" target="_blank"><img src="<?= e(file_url($c)) ?>" alt="Certificate"></a><?php endforeach; ?></div><?php endif; ?>
</section>
<section class="card"><h2>Services &amp; prices</h2>
  <table class="prices"><?php $last = ''; foreach ($prices as $p): ?>
    <?php if ($p['cat'] !== $last): $last = $p['cat']; ?><tr><th colspan="2"><?= e($p['cat']) ?></th></tr><?php endif; ?>
    <tr><td><?= e($p['name']) ?> <span class="muted"><?= (int)$p['duration_min'] ?> min</span></td><td class="num"><?= peso($p['price']) ?></td></tr>
  <?php endforeach; ?></table>
  <p class="small muted">A travel fee is added based on distance.</p>
</section>
<section class="card"><h2>Reviews</h2>
  <?php if (!$reviews): ?><p class="muted">No reviews yet.</p><?php endif; ?>
  <?php foreach ($reviews as $r): ?>
    <div class="review"><?= stars((float)$r['rating']) ?> <b><?= e(explode(' ', $r['full_name'])[0]) ?></b> <span class="muted small"><?= e($r['service']) ?> · <?= e(show_date($r['created_at'], 'M j, Y')) ?></span>
      <?php if ($r['comment']): ?><p><?= e($r['comment']) ?></p><?php endif; ?></div>
  <?php endforeach; ?>
</section>
<?php show_footer();
