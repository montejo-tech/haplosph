<?php
declare(strict_types=1);

function page_home(): void
{
    $loc = my_location();
    $counts = rows("SELECT c.group_name, COUNT(DISTINCT t.id) n FROM technicians t JOIN technician_services ts ON ts.technician_id = t.id
                    JOIN services s ON s.id = ts.service_id JOIN service_categories c ON c.id = s.category_id
                    WHERE t.status = 'approved' GROUP BY c.group_name");
    $n = array_column($counts, 'n', 'group_name');
    render('Explore', function () use ($loc, $n) { ?>
      <?php location_bar($loc); ?>
      <h1 class="sr-only">Explore</h1>
      <div class="hero-cards">
        <a class="hero wellness" href="/technicians?group=wellness">
          <div><h2>Wellness at Home</h2><p>Oil, Thai, aroma, foot and neck &amp; shoulder massage</p><span class="muted-light"><?= (int)($n['wellness'] ?? 0) ?> technician<?= (int)($n['wellness'] ?? 0) === 1 ? '' : 's' ?></span></div>
          <span class="arrow">→</span>
        </a>
        <a class="hero beauty" href="/technicians?group=beauty">
          <div><h2>Beauty at Home</h2><p>Nails, waxing and body scrub</p><span class="muted-light"><?= (int)($n['beauty'] ?? 0) ?> technician<?= (int)($n['beauty'] ?? 0) === 1 ? '' : 's' ?></span></div>
          <span class="arrow">→</span>
        </a>
      </div>
      <section class="how card">
        <h2>How HaplosPH works</h2>
        <ol>
          <li><b>Choose a technician</b> near you by service, rating and earliest time.</li>
          <li><b>Book a time</b>. The technician confirms within <?= (int)setting('accept_timeout_minutes', '15') ?> minutes.</li>
          <li><b>Relax at home</b>. Track their arrival and chat inside the app.</li>
          <li><b>Rate your session</b> and add a tip if you like.</li>
        </ol>
      </section>
      <?php if (!current_user()): ?>
        <p class="center"><a href="/register?as=technician">Apply as a technician →</a></p>
      <?php endif; ?>
    <?php });
}

function location_bar(?array $loc): void
{ ?>
    <form class="locbar" method="post" action="/location">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= h($_SERVER['REQUEST_URI']) ?>">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
      <?= area_select('area_id', $loc['area_id'] ?? null, false) ?>
      <input type="hidden" name="lat"><input type="hidden" name="lng">
      <button type="button" class="chip" data-geo>Use my location</button>
    </form>
    <?php if ($loc): ?><p class="small muted loc-status"><?= str_starts_with((string)$loc['label'], 'Near ') ? 'Using your current location (' . h($loc['label']) . ')' : 'Showing technicians near ' . h($loc['label']) ?></p><?php endif; ?>
<?php }

function action_set_location(): never
{
    check_csrf();
    $lat = (float)input('lat');
    $lng = (float)input('lng');
    if ($lat && $lng && abs($lat) <= 90 && abs($lng) <= 180) {
        // Use the closest known area for the booking form.
        $best = null; $bestKm = INF;
        foreach (rows('SELECT * FROM areas WHERE active = 1') as $a) {
            $km = distance_km($lat, $lng, (float)$a['lat'], (float)$a['lng']);
            if ($km < $bestKm) { $bestKm = $km; $best = $a; }
        }
        $_SESSION['loc'] = ['lat' => $lat, 'lng' => $lng, 'area_id' => $best ? (int)$best['id'] : null, 'label' => $best ? 'Near ' . $best['district'] : 'My location'];
    } elseif ($a = row('SELECT * FROM areas WHERE id = ? AND active = 1', [(int)input('area_id')])) {
        $_SESSION['loc'] = ['lat' => (float)$a['lat'], 'lng' => (float)$a['lng'], 'area_id' => (int)$a['id'], 'label' => $a['district']];
    } else {
        unset($_SESSION['loc']);
    }
    $back = input('back', '/');
    redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : '/');
}

/** Technician search shared by the list page and favorites. */
function find_technicians(array $f, ?int $onlyFavoritesOf = null): array
{
    $where = ["t.status = 'approved'", "u.status = 'active'"];
    $params = [];
    $join = '';
    if ($onlyFavoritesOf) { $join .= ' JOIN favorites fv ON fv.technician_id = t.id AND fv.user_id = ?'; $params[] = $onlyFavoritesOf; }
    if (!empty($f['group'])) { $where[] = "EXISTS (SELECT 1 FROM technician_services x JOIN services s ON s.id = x.service_id JOIN service_categories c ON c.id = s.category_id WHERE x.technician_id = t.id AND c.group_name = ?)"; $params[] = $f['group']; }
    if (!empty($f['service'])) { $where[] = 'EXISTS (SELECT 1 FROM technician_services x WHERE x.technician_id = t.id AND x.service_id = ?)'; $params[] = (int)$f['service']; }
    if (in_array($f['gender'] ?? '', ['male', 'female'], true)) { $where[] = 't.gender = ?'; $params[] = $f['gender']; }
    if (in_array($f['status'] ?? '', ['ready', 'resting'], true)) { $where[] = 't.availability = ?'; $params[] = $f['status']; }
    if (!empty($f['q'])) { $where[] = 't.display_name LIKE ?'; $params[] = '%' . $f['q'] . '%'; }
    if (!empty($f['tag_new'])) $where[] = 't.approved_at > NOW() - INTERVAL 30 DAY';
    if (!empty($f['tag_updated'])) $where[] = 't.profile_updated_at > NOW() - INTERVAL 14 DAY';
    if (!empty($f['tag_rated'])) $where[] = 't.rating_avg >= 4.5 AND t.rating_count >= 3';
    if (!empty($f['age'])) {
        [$min, $max] = array_map('intval', explode('-', $f['age'] . '-'));
        if ($min) { $where[] = 'u.birth_date <= CURDATE() - INTERVAL ? YEAR'; $params[] = $min; }
        if ($max) { $where[] = 'u.birth_date > CURDATE() - INTERVAL ? YEAR'; $params[] = $max + 1; }
    }
    $sql = "SELECT t.*, a.district, a.province, a.lat, a.lng, u.birth_date FROM technicians t JOIN users u ON u.id = t.user_id JOIN areas a ON a.id = t.area_id $join
            WHERE " . implode(' AND ', $where) . ' LIMIT 300';
    $list = rows($sql, $params);

    $loc = my_location();
    $ids = array_map(fn($t) => (int)$t['id'], $list);
    $busy = busy_slots($ids);
    $thumbs = thumbnails($ids);
    foreach ($list as &$t) {
        $t['km'] = $loc ? distance_km($loc['lat'], $loc['lng'], (float)$t['lat'], (float)$t['lng']) : null;
        $t['earliest'] = $t['availability'] === 'ready' ? earliest_slot($t, $busy[(int)$t['id']] ?? []) : null;
        $t['thumb'] = $thumbs[(int)$t['id']] ?? null;
    }
    unset($t);
    if ($loc) $list = array_values(array_filter($list, fn($t) => $t['km'] <= 60));
    $sort = $f['sort'] ?? 'nearest';
    usort($list, match ($sort) {
        'orders' => fn($a, $b) => $b['orders_count'] <=> $a['orders_count'],
        'rating' => fn($a, $b) => [$b['rating_avg'], $b['rating_count']] <=> [$a['rating_avg'], $a['rating_count']],
        'earliest' => fn($a, $b) => ($a['earliest'] ?? PHP_INT_MAX) <=> ($b['earliest'] ?? PHP_INT_MAX),
        default => fn($a, $b) => [$a['availability'] !== 'ready', $a['km'] ?? 0] <=> [$b['availability'] !== 'ready', $b['km'] ?? 0],
    });
    return $list;
}

function tech_card(array $t, array $favIds): void
{
    $tags = [];
    if ($t['approved_at'] && strtotime($t['approved_at']) > strtotime('-30 days')) $tags[] = 'New arrival';
    elseif ($t['profile_updated_at'] && strtotime($t['profile_updated_at']) > strtotime('-14 days')) $tags[] = 'Newly updated'; ?>
    <article class="tcard">
      <a class="tphoto" href="/t/<?= (int)$t['id'] ?>">
        <img src="<?= h(file_url($t['thumb'])) ?>" alt="" loading="lazy">
        <?php foreach ($tags as $tag): ?><span class="tag"><?= h($tag) ?></span><?php endforeach; ?>
      </a>
      <div class="tbody">
        <div class="trow"><a class="tname" href="/t/<?= (int)$t['id'] ?>"><?= h($t['display_name']) ?></a>
          <span class="earliest"><?= $t['earliest'] ? 'Earliest ' . h(date(date('Y-m-d', $t['earliest']) === date('Y-m-d') ? 'H:i' : 'D H:i', $t['earliest'])) : status_badge($t['availability']) ?></span></div>
        <?= stars((float)$t['rating_avg'], (int)$t['rating_count']) ?>
        <div class="trow"><span class="muted small"><?= $t['km'] !== null ? h(number_format($t['km'], $t['km'] < 10 ? 1 : 0)) . ' km · ' : '' ?><?= h($t['district']) ?></span>
          <span class="tact">
            <?php if (current_user()): ?>
            <form method="post" action="/favorite/<?= (int)$t['id'] ?>" class="inline"><?= csrf_field() ?><button class="heart<?= in_array((int)$t['id'], $favIds, true) ? ' on' : '' ?>" aria-label="Favorite"><svg viewBox="0 0 24 24" width="20" height="20"><path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.5-7 10-7 10z"/></svg></button></form>
            <?php endif; ?>
            <a class="btn sm" href="/book/<?= (int)$t['id'] ?>">Book</a>
          </span></div>
      </div>
    </article>
<?php }

function page_technicians(): void
{
    $f = [
        'group' => in_array(input('group'), ['wellness', 'beauty'], true) ? input('group') : '',
        'service' => (int)input('service'), 'gender' => input('gender'), 'status' => input('status'),
        'q' => mb_substr(input('q'), 0, 60), 'sort' => input('sort', 'nearest'), 'age' => preg_match('/^\d{2}-\d{0,2}$/', input('age')) ? input('age') : '',
        'tag_new' => input('tag_new'), 'tag_updated' => input('tag_updated'), 'tag_rated' => input('tag_rated'),
    ];
    $list = find_technicians($f);
    $u = current_user();
    $favIds = $u ? array_map('intval', array_column(rows('SELECT technician_id FROM favorites WHERE user_id = ?', [$u['id']]), 'technician_id')) : [];
    $services = rows('SELECT s.id, s.name, c.name cat, c.group_name FROM services s JOIN service_categories c ON c.id = s.category_id WHERE s.active = 1 ORDER BY c.sort_order, s.sort_order');
    $title = ['wellness' => 'Wellness at Home', 'beauty' => 'Beauty at Home'][$f['group']] ?? 'All technicians';
    render($title, function () use ($f, $list, $favIds, $services, $title) { ?>
      <?php location_bar(my_location()); ?>
      <h1><?= h($title) ?></h1>
      <form class="filters" method="get" data-autosubmit>
        <input type="hidden" name="group" value="<?= h($f['group']) ?>">
        <input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Search technician name">
        <select name="service" aria-label="Service type"><option value="">All services</option>
          <?php foreach ($services as $s): if ($f['group'] && $s['group_name'] !== $f['group']) continue; ?>
            <option value="<?= (int)$s['id'] ?>" <?= $f['service'] === (int)$s['id'] ? 'selected' : '' ?>><?= h($s['name']) ?></option>
          <?php endforeach; ?></select>
        <select name="sort" aria-label="Sort"><?php foreach (['nearest' => 'Nearest', 'earliest' => 'Earliest available', 'rating' => 'Best rated', 'orders' => 'Most orders'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
        <details class="more"><summary class="chip">Filters</summary>
          <div class="filter-panel">
            <fieldset class="seg"><legend>Gender</legend><?php foreach (['' => 'All', 'female' => 'Female', 'male' => 'Male'] as $k => $l): ?><label><input type="radio" name="gender" value="<?= $k ?>" <?= $f['gender'] === $k ? 'checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></fieldset>
            <fieldset class="seg"><legend>Status</legend><?php foreach (['' => 'All', 'ready' => 'Ready', 'resting' => 'Resting'] as $k => $l): ?><label><input type="radio" name="status" value="<?= $k ?>" <?= $f['status'] === $k ? 'checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></fieldset>
            <fieldset class="seg"><legend>Age</legend><?php foreach (['' => 'Any', '18-29' => '18–29', '30-39' => '30–39', '40-' => '40+'] as $k => $l): ?><label><input type="radio" name="age" value="<?= $k ?>" <?= $f['age'] === $k ? 'checked' : '' ?>> <?= $l ?></label><?php endforeach; ?></fieldset>
            <fieldset><legend>Tags</legend>
              <label class="check"><input type="checkbox" name="tag_updated" value="1" <?= $f['tag_updated'] ? 'checked' : '' ?>> Newly updated</label>
              <label class="check"><input type="checkbox" name="tag_new" value="1" <?= $f['tag_new'] ? 'checked' : '' ?>> New arrival</label>
              <label class="check"><input type="checkbox" name="tag_rated" value="1" <?= $f['tag_rated'] ? 'checked' : '' ?>> Well rated</label>
            </fieldset>
            <div class="row"><a class="btn ghost" href="?group=<?= h($f['group']) ?>">Reset</a><button class="btn">Apply</button></div>
          </div>
        </details>
      </form>
      <?php if (!my_location()): ?><p class="hint">Choose your city above to see distance and nearby technicians first.</p><?php endif; ?>
      <?php if (!$list): ?><div class="empty"><p>No technicians match these filters yet.</p><a class="btn ghost" href="?group=<?= h($f['group']) ?>">Clear filters</a></div><?php endif; ?>
      <div class="tlist"><?php foreach ($list as $t) tech_card($t, $favIds); ?></div>
    <?php });
}

function page_favorites(): void
{
    $u = require_login();
    $list = find_technicians([], (int)$u['id']);
    $favIds = array_map(fn($t) => (int)$t['id'], $list);
    render('Favorites', function () use ($list, $favIds) { ?>
      <h1>Favorites</h1>
      <?php if (!$list): ?><div class="empty"><p>Tap the heart on a technician to save them here.</p><a class="btn" href="/technicians">Browse technicians</a></div><?php endif; ?>
      <div class="tlist"><?php foreach ($list as $t) tech_card($t, $favIds); ?></div>
    <?php });
}

function action_favorite(int $techId): never
{
    $u = require_login();
    check_csrf();
    if (val('SELECT 1 FROM favorites WHERE user_id = ? AND technician_id = ?', [$u['id'], $techId])) {
        q('DELETE FROM favorites WHERE user_id = ? AND technician_id = ?', [$u['id'], $techId]);
    } elseif (val("SELECT id FROM technicians WHERE id = ? AND status = 'approved'", [$techId])) {
        q('INSERT INTO favorites (user_id, technician_id) VALUES (?,?)', [$u['id'], $techId]);
    }
    redirect($_SERVER['HTTP_REFERER'] ?? '/favorites');
}

function tech_prices(int $techId): array
{
    return rows('SELECT ts.*, s.name, c.name cat FROM technician_services ts JOIN services s ON s.id = ts.service_id JOIN service_categories c ON c.id = s.category_id
                 WHERE ts.technician_id = ? AND s.active = 1 ORDER BY c.sort_order, s.sort_order, ts.duration_min', [$techId]);
}

function page_tech_profile_public(int $id): void
{
    $t = row("SELECT t.*, a.district, a.province, a.lat, a.lng FROM technicians t JOIN areas a ON a.id = t.area_id JOIN users u ON u.id = t.user_id WHERE t.id = ? AND t.status = 'approved' AND u.status = 'active'", [$id]) ?? abort(404);
    $photos = rows("SELECT * FROM technician_files WHERE technician_id = ? AND kind = 'gallery' AND status = 'approved' ORDER BY sort_order, id", [$id]);
    $certs = rows("SELECT * FROM technician_files WHERE technician_id = ? AND kind = 'certificate' AND status = 'approved'", [$id]);
    $prices = tech_prices($id);
    $reviews = rows("SELECT rv.*, u.full_name, s.name service FROM reviews rv JOIN bookings b ON b.id = rv.booking_id JOIN users u ON u.id = rv.reviewer_id JOIN services s ON s.id = b.service_id
                     WHERE b.technician_id = ? AND rv.direction = 'customer_to_tech' AND rv.hidden = 0 ORDER BY rv.id DESC LIMIT 20", [$id]);
    $earliest = $t['availability'] === 'ready' ? earliest_slot($t, busy_slots([$id])[$id] ?? []) : null;
    $loc = my_location();
    $km = $loc ? distance_km($loc['lat'], $loc['lng'], (float)$t['lat'], (float)$t['lng']) : null;
    render($t['display_name'], function () use ($t, $photos, $certs, $prices, $reviews, $earliest, $km) { ?>
      <a class="back" href="javascript:history.back()">← Back</a>
      <div class="profile">
        <div class="gallery">
          <?php foreach ($photos ?: [null] as $p): ?><img src="<?= h(file_url($p)) ?>" alt="Photo of <?= h($t['display_name']) ?>"><?php endforeach; ?>
        </div>
        <div class="pinfo">
          <h1><?= h($t['display_name']) ?></h1>
          <p><?= stars((float)$t['rating_avg'], (int)$t['rating_count']) ?> · <?= (int)$t['orders_count'] ?> orders</p>
          <p class="muted"><?= h($t['district'] . ', ' . $t['province']) ?><?= $km !== null ? ' · ' . h(number_format($km, 1)) . ' km away' : '' ?> · <?= $t['gender'] === 'female' ? 'Female' : 'Male' ?></p>
          <p><?= status_badge($t['availability']) ?> <?= $earliest ? 'Earliest ' . h(date('D, M j g:i A', $earliest)) : '' ?></p>
          <p class="small muted">Works <?= h(date('g:i A', strtotime($t['work_start']))) ?>–<?= h(date('g:i A', strtotime($t['work_end']))) ?>, <?= h(days_label($t['work_days'])) ?></p>
          <?php if ($t['availability'] === 'ready'): ?><a class="btn full" href="/book/<?= (int)$t['id'] ?>">Book <?= h(explode(' ', $t['display_name'])[0]) ?></a>
          <?php else: ?><p class="hint">Resting right now. Save them to Favorites and check back later.</p><?php endif; ?>
        </div>
      </div>
      <section class="card"><h2>About</h2><p class="pre"><?= h($t['about']) ?></p>
        <?php if ($certs): ?><h3>Certificates</h3><div class="thumbs"><?php foreach ($certs as $c): ?><a href="<?= h(file_url($c)) ?>" target="_blank"><img src="<?= h(file_url($c)) ?>" alt="Certificate"></a><?php endforeach; ?></div><?php endif; ?>
      </section>
      <section class="card"><h2>Services &amp; prices</h2>
        <table class="prices"><?php $last = ''; foreach ($prices as $p): ?>
          <?php if ($p['cat'] !== $last): $last = $p['cat']; ?><tr><th colspan="2"><?= h($p['cat']) ?></th></tr><?php endif; ?>
          <tr><td><?= h($p['name']) ?> <span class="muted"><?= (int)$p['duration_min'] ?> min</span></td><td class="num"><?= peso($p['price']) ?></td></tr>
        <?php endforeach; ?></table>
        <p class="small muted">A travel fee is added based on distance.</p>
      </section>
      <section class="card"><h2>Reviews</h2>
        <?php if (!$reviews): ?><p class="muted">No reviews yet.</p><?php endif; ?>
        <?php foreach ($reviews as $r): ?>
          <div class="review"><?= stars((float)$r['rating']) ?> <b><?= h(explode(' ', $r['full_name'])[0]) ?></b> <span class="muted small"><?= h($r['service']) ?> · <?= h(fmt_dt($r['created_at'], 'M j, Y')) ?></span>
            <?php if ($r['comment']): ?><p><?= h($r['comment']) ?></p><?php endif; ?></div>
        <?php endforeach; ?>
      </section>
    <?php });
}

function days_label(string $days): string
{
    $names = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $d = array_map('intval', explode(',', $days));
    if (count($d) === 7) return 'every day';
    return implode(', ', array_map(fn($i) => $names[$i] ?? '', $d));
}

function page_book(int $techId): void
{
    $u = require_login();
    $t = row("SELECT t.*, a.lat, a.lng, a.district FROM technicians t JOIN areas a ON a.id = t.area_id JOIN users u ON u.id = t.user_id WHERE t.id = ? AND t.status = 'approved' AND u.status = 'active'", [$techId]) ?? abort(404);
    if ((int)$t['user_id'] === (int)$u['id']) abort(403, 'You can\'t book yourself.');
    $prices = tech_prices($techId);
    $loc = my_location();
    $errors = [];
    $v = [
        'price_id' => (int)input('price_id'), 'day' => input('day', date('Y-m-d', first_bookable_time())), 'time' => input('time'),
        'area_id' => (int)input('area_id', (string)($loc['area_id'] ?? 0)), 'address' => input('address'), 'notes' => input('notes'),
    ];
    $chosen = null;
    foreach ($prices as $p) if ((int)$p['id'] === $v['price_id']) $chosen = $p;
    $chosen ??= $prices[0] ?? null;
    if (!$chosen) abort(404, 'This technician has no services yet.');
    $busy = busy_slots([$techId])[$techId] ?? [];
    $slots = day_slots($t, $v['day'], (int)$chosen['duration_min'], $busy);
    $area = $v['area_id'] ? row('SELECT * FROM areas WHERE id = ? AND active = 1', [$v['area_id']]) : null;
    $km = 0.0;
    if ($area) {
        $useGps = $loc && $loc['area_id'] === (int)$area['id'];
        $km = distance_km($useGps ? $loc['lat'] : (float)$area['lat'], $useGps ? $loc['lng'] : (float)$area['lng'], (float)$t['lat'], (float)$t['lng']);
    }
    $quote = quote((float)$chosen['price'], $km, (int)$u['id']);

    if (is_post() && input('confirm')) {
        check_csrf();
        $start = strtotime($v['day'] . ' ' . $v['time']);
        if ($t['availability'] !== 'ready') $errors[] = 'This technician is resting right now.';
        if (!$area) $errors[] = 'Please choose the city where the service will happen.';
        elseif ($km > 60) $errors[] = 'That address is too far from this technician (' . round($km) . ' km).';
        if (mb_strlen($v['address']) < 8) $errors[] = 'Please enter your full address (building, unit, street, landmark).';
        if (!$start || !slot_fits($t, $start, (int)$chosen['duration_min'], $busy) || $start < first_bookable_time()) $errors[] = 'That time is no longer available. Please choose another.';
        if (has_contact_info($v['notes'])) $errors[] = 'Please don\'t put phone numbers or social links in the notes. Use the in-app chat.';
        if ((int)val("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND status = 'pending'", [$u['id']]) >= 2) $errors[] = 'You already have bookings waiting for confirmation. Please wait for them first.';
        if (!$errors) {
            db()->beginTransaction();
            // Lock the technician row so two customers can't take the same slot at once.
            val('SELECT id FROM technicians WHERE id = ? FOR UPDATE', [$techId]);
            if (!slot_fits($t, $start, (int)$chosen['duration_min'], busy_slots([$techId])[$techId] ?? [])) {
                db()->rollBack();
                $errors[] = 'Someone just booked that time. Please choose another.';
            } else {
                do { $code = new_code(8); } while (val('SELECT id FROM bookings WHERE code = ?', [$code]));
                q('INSERT INTO bookings (code, customer_id, technician_id, service_id, duration_min, scheduled_at, area_id, address, notes, distance_km, service_price, travel_fee, discount, discount_label, total, commission_rate, commission, technician_earning, payment_method, expires_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, NOW() + INTERVAL ? MINUTE)', [
                    $code, $u['id'], $techId, $chosen['service_id'], $chosen['duration_min'], date('Y-m-d H:i:s', $start), $area['id'], $v['address'], $v['notes'] ?: null, round($km, 1),
                    $quote['service_price'], $quote['travel_fee'], $quote['discount'], $quote['discount_label'], $quote['total'], $quote['commission_rate'], $quote['commission'], $quote['technician_earning'],
                    'cash', (int)setting('accept_timeout_minutes', '15'),
                ]);
                $bid = (int)db()->lastInsertId();
                booking_event($bid, (int)$u['id'], 'created');
                db()->commit();
                notify((int)$t['user_id'], 'New booking request!', $chosen['name'] . ' · ' . date('M j g:i A', $start) . ' · ' . $area['district'] . ' · earn ' . peso($quote['technician_earning']), '/tech/job/' . $code);
                flash('Booking sent! ' . explode(' ', $t['display_name'])[0] . ' has ' . setting('accept_timeout_minutes', '15') . ' minutes to confirm.');
                redirect('/booking/' . $code);
            }
        }
    }

    render('Book ' . $t['display_name'], function () use ($t, $prices, $chosen, $v, $slots, $quote, $errors, $km, $area) { ?>
      <a class="back" href="/t/<?= (int)$t['id'] ?>">← <?= h($t['display_name']) ?></a>
      <h1>Book <?= h(explode(' ', $t['display_name'])[0]) ?></h1>
      <?php foreach ($errors as $e): ?><div class="flash err"><?= h($e) ?></div><?php endforeach; ?>
      <form method="post" class="form book" data-reload-on-change>
        <?= csrf_field() ?>
        <section class="card"><h2>1. Service</h2>
          <div class="options">
          <?php $last = ''; foreach ($prices as $p): ?>
            <?php if ($p['cat'] !== $last): $last = $p['cat']; ?><p class="opt-head"><?= h($p['cat']) ?></p><?php endif; ?>
            <label class="opt"><input type="radio" name="price_id" value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === (int)$chosen['id'] ? 'checked' : '' ?> data-reload>
              <span><?= h($p['name']) ?> <span class="muted"><?= (int)$p['duration_min'] ?> min</span></span><b><?= peso($p['price']) ?></b></label>
          <?php endforeach; ?>
          </div>
        </section>
        <section class="card"><h2>2. Date &amp; time</h2>
          <div class="days">
            <?php for ($i = 0; $i < 7; $i++): $d = date('Y-m-d', strtotime(date('Y-m-d', first_bookable_time()) . " +$i day")); ?>
              <label class="day"><input type="radio" name="day" value="<?= $d ?>" <?= $v['day'] === $d ? 'checked' : '' ?> data-reload><span><?= date('D', strtotime($d)) ?><b><?= date('j', strtotime($d)) ?></b><?= date('M', strtotime($d)) ?></span></label>
            <?php endfor; ?>
          </div>
          <?php if (!$slots): ?><p class="hint">No free times on this day. Try another day.</p><?php endif; ?>
          <div class="slots">
            <?php foreach ($slots as $s): $hm = date('H:i', $s); ?>
              <label class="slot"><input type="radio" name="time" value="<?= $hm ?>" <?= $v['time'] === $hm ? 'checked' : '' ?> required><span><?= date('g:i A', $s) ?></span></label>
            <?php endforeach; ?>
          </div>
        </section>
        <section class="card"><h2>3. Where</h2>
          <label>City / municipality<?= str_replace('<select', '<select data-reload', area_select('area_id', $v['area_id'] ?: null)) ?></label>
          <label>Full address<input name="address" value="<?= h($v['address']) ?>" maxlength="255" placeholder="Building, unit no., street, barangay, landmark"></label>
          <p class="small muted">Your technician sees only your city until they confirm. Then they see the full address.</p>
          <label>Notes for the technician <span class="muted">(optional)</span><textarea name="notes" maxlength="500" placeholder="Gate code, parking, pressure preference, allergies…"><?= h($v['notes']) ?></textarea></label>
        </section>
        <section class="card"><h2>4. Payment</h2>
          <label class="opt"><input type="radio" name="pay" value="cash" checked><span>Cash to the technician after the session</span></label>
          <label class="opt disabled"><input type="radio" disabled><span>GCash / Maya / card <span class="muted">(coming soon)</span></span></label>
          <table class="summary">
            <tr><td><?= h($chosen['name']) ?>, <?= (int)$chosen['duration_min'] ?> min</td><td class="num"><?= peso($quote['service_price']) ?></td></tr>
            <tr><td>Travel fee<?= $area ? ' (' . h(number_format($km, 1)) . ' km)' : '' ?></td><td class="num"><?= $area ? peso($quote['travel_fee']) : '—' ?></td></tr>
            <?php if ($quote['discount'] > 0): ?><tr class="good"><td><?= h($quote['discount_label']) ?></td><td class="num">−<?= peso($quote['discount']) ?></td></tr><?php endif; ?>
            <tr class="total"><td>Total</td><td class="num"><?= peso($quote['total']) ?></td></tr>
          </table>
        </section>
        <button class="btn full big" name="confirm" value="1">Request booking</button>
        <p class="small muted center">You won't pay anything until the session is done. If <?= h(explode(' ', $t['display_name'])[0]) ?> doesn't confirm in <?= (int)setting('accept_timeout_minutes', '15') ?> minutes, the request is cancelled.</p>
      </form>
    <?php });
}

function page_activity(): void
{
    $u = require_login();
    $tab = input('tab', 'upcoming');
    $cond = $tab === 'past' ? "b.status NOT IN ('pending','accepted','on_the_way','arrived','in_session')" : "b.status IN ('pending','accepted','on_the_way','arrived','in_session')";
    $list = rows("SELECT b.*, s.name service, t.display_name tech FROM bookings b JOIN services s ON s.id = b.service_id JOIN technicians t ON t.id = b.technician_id
                  WHERE b.customer_id = ? AND $cond ORDER BY b.scheduled_at " . ($tab === 'past' ? 'DESC' : 'ASC') . ' LIMIT 100', [$u['id']]);
    render('Activity', function () use ($list, $tab) { ?>
      <div class="head-row"><h1>Activity history</h1><a class="chip" href="/report">Report a problem</a></div>
      <nav class="tabs"><a href="?tab=upcoming"<?= $tab !== 'past' ? ' class="on"' : '' ?>>Upcoming</a><a href="?tab=past"<?= $tab === 'past' ? ' class="on"' : '' ?>>Past</a></nav>
      <?php if (!$list): ?><div class="empty"><p>You don't have any <?= $tab === 'past' ? 'past' : 'upcoming' ?> bookings.</p><a class="btn" href="/">Book a service</a></div><?php endif; ?>
      <div class="stack">
      <?php foreach ($list as $b): ?>
        <a class="card booking-row" href="/booking/<?= h($b['code']) ?>">
          <div><b><?= h($b['service']) ?></b> with <?= h($b['tech']) ?><br><span class="muted small"><?= h(fmt_dt($b['scheduled_at'], 'D, M j · g:i A')) ?> · <?= (int)$b['duration_min'] ?> min</span></div>
          <div class="right"><?= status_badge($b['status']) ?><br><b><?= peso($b['total'] + $b['tip']) ?></b></div>
        </a>
      <?php endforeach; ?>
      </div>
    <?php });
}

function page_booking(string $code): void
{
    $u = require_login();
    $b = load_booking($code) ?? abort(404);
    if ((int)$b['customer_id'] !== (int)$u['id']) abort(404);
    if (is_post()) {
        check_csrf();
        $act = input('act');
        if ($act === 'cancel') {
            $err = transition($b, 'cancelled', 'customer', (int)$u['id'], mb_substr(input('reason', 'Cancelled by customer'), 0, 200));
            flash($err ?? 'Booking cancelled.', $err ? 'err' : 'ok');
        } elseif ($act === 'review' && $b['status'] === 'completed') {
            $rating = max(1, min(5, (int)input('rating')));
            $comment = mb_substr(input('comment'), 0, 500);
            $tip = max(0, min(5000, round((float)input('tip'), 2)));
            if (val("SELECT id FROM reviews WHERE booking_id = ? AND direction = 'customer_to_tech'", [$b['id']])) {
                flash('You already rated this booking.', 'err');
            } else {
                q("INSERT INTO reviews (booking_id, direction, reviewer_id, rating, comment) VALUES (?, 'customer_to_tech', ?, ?, ?)", [$b['id'], $u['id'], $rating, $comment ?: null]);
                recompute_rating((int)$b['technician_id']);
                if ($tip > 0) {
                    q('UPDATE bookings SET tip = ? WHERE id = ?', [$tip, $b['id']]);
                    booking_event((int)$b['id'], (int)$u['id'], 'tip', peso($tip) . ' (cash)');
                }
                notify((int)$b['tech_user_id'], 'You got a ' . $rating . '-star rating', $tip > 0 ? 'Plus a ' . peso($tip) . ' tip!' : ($comment ?: ''), '/tech/job/' . $code);
                flash('Thanks for your feedback!');
            }
        }
        redirect('/booking/' . $code);
    }
    $review = row("SELECT * FROM reviews WHERE booking_id = ? AND direction = 'customer_to_tech'", [$b['id']]);
    $thumb = thumbnails([(int)$b['technician_id']])[(int)$b['technician_id']] ?? null;
    render('Booking ' . $code, function () use ($b, $u, $review, $thumb) {
        $steps = ['pending' => 0, 'accepted' => 1, 'on_the_way' => 2, 'arrived' => 3, 'in_session' => 4, 'completed' => 5];
        $step = $steps[$b['status']] ?? -1; ?>
      <a class="back" href="/activity">← Activity</a>
      <div class="head-row"><h1><?= h($b['service_name']) ?></h1><?= status_badge($b['status']) ?></div>
      <?php if ($b['status'] === 'pending'): ?>
        <div class="flash info" data-refresh="20">Waiting for <?= h($b['tech_name']) ?> to confirm · <span data-countdown="<?= strtotime($b['expires_at']) ?>"></span> left</div>
      <?php elseif (in_array($b['status'], ['declined', 'expired'], true)): ?>
        <div class="flash err"><?= h($b['cancel_reason'] ?: 'This booking was not accepted.') ?> You were not charged. <a href="/technicians">Choose another technician →</a></div>
      <?php elseif ($b['status'] === 'cancelled'): ?>
        <div class="flash err">Cancelled<?= $b['cancel_reason'] ? ': ' . h($b['cancel_reason']) : '' ?></div>
      <?php endif; ?>
      <?php if ($step >= 0): ?>
        <ol class="progress"><?php foreach (['Requested', 'Confirmed', 'On the way', 'Arrived', 'In session', 'Done'] as $i => $l): ?><li class="<?= $i <= $step ? 'done' : '' ?>"><?= $l ?></li><?php endforeach; ?></ol>
      <?php endif; ?>
      <div class="grid2">
        <section class="card">
          <div class="who"><img src="<?= h(file_url($thumb)) ?>" alt=""><div><b><?= h($b['tech_name']) ?></b><br><a class="small" href="/t/<?= (int)$b['technician_id'] ?>">View profile</a></div></div>
          <dl class="dl">
            <dt>When</dt><dd><?= h(fmt_dt($b['scheduled_at'], 'l, M j · g:i A')) ?> (<?= (int)$b['duration_min'] ?> min)</dd>
            <dt>Where</dt><dd><?= h($b['address']) ?><br><span class="muted"><?= h($b['district'] . ', ' . $b['province']) ?></span></dd>
            <?php if ($b['notes']): ?><dt>Notes</dt><dd><?= h($b['notes']) ?></dd><?php endif; ?>
            <dt>Booking code</dt><dd><code><?= h($b['code']) ?></code></dd>
          </dl>
          <?php if (in_array($b['status'], ['pending', 'accepted'], true)): ?>
            <form method="post" data-confirm="Cancel this booking?"><?= csrf_field() ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="reason" value="Cancelled by customer"><button class="btn ghost danger">Cancel booking</button></form>
          <?php endif; ?>
        </section>
        <section class="card">
          <h3>Payment</h3>
          <table class="summary">
            <tr><td>Service</td><td class="num"><?= peso($b['service_price']) ?></td></tr>
            <tr><td>Travel fee (<?= h($b['distance_km']) ?> km)</td><td class="num"><?= peso($b['travel_fee']) ?></td></tr>
            <?php if ($b['discount'] > 0): ?><tr class="good"><td><?= h($b['discount_label']) ?></td><td class="num">−<?= peso($b['discount']) ?></td></tr><?php endif; ?>
            <?php if ($b['tip'] > 0): ?><tr><td>Tip</td><td class="num"><?= peso($b['tip']) ?></td></tr><?php endif; ?>
            <tr class="total"><td>Total</td><td class="num"><?= peso($b['total'] + $b['tip']) ?></td></tr>
          </table>
          <p class="small muted">Cash · <?= status_badge($b['payment_status']) ?></p>
        </section>
      </div>
      <?php if ($b['status'] === 'completed' && !$review): ?>
        <form method="post" class="card form">
          <?= csrf_field() ?><input type="hidden" name="act" value="review">
          <h2>How was your session with <?= h(explode(' ', $b['tech_name'])[0]) ?>?</h2>
          <div class="rate"><?php for ($i = 5; $i >= 1; $i--): ?><input type="radio" id="r<?= $i ?>" name="rating" value="<?= $i ?>" required><label for="r<?= $i ?>" title="<?= $i ?> stars">★</label><?php endfor; ?></div>
          <label>Comment <span class="muted">(optional)</span><textarea name="comment" maxlength="500"></textarea></label>
          <label>Tip in cash <span class="muted">(optional, goes 100% to your technician)</span>
            <div class="chips-row"><?php foreach ([0, 50, 100, 200] as $tp): ?><label class="chip-radio"><input type="radio" name="tip" value="<?= $tp ?>" <?= $tp === 0 ? 'checked' : '' ?>><span><?= $tp ? peso($tp) : 'No tip' ?></span></label><?php endforeach; ?></div></label>
          <button class="btn">Submit rating</button>
        </form>
      <?php elseif ($review): ?>
        <section class="card"><h3>Your rating</h3><?= stars((float)$review['rating']) ?><?php if ($review['comment']): ?><p><?= h($review['comment']) ?></p><?php endif; ?></section>
      <?php endif; ?>
      <?php if (in_array($b['status'], ['in_session', 'arrived', 'on_the_way'], true)): ?>
        <a class="sos" href="/report?booking=<?= h($b['code']) ?>&sos=1">SOS · I need help</a>
      <?php endif; ?>
      <?php chat_box($b, (int)$u['id'], in_array($b['status'], ACTIVE_STATUSES, true) && $b['status'] !== 'pending'); ?>
      <section class="card"><h3>Timeline</h3><?php timeline($b); ?></section>
    <?php });
}

function page_report(): void
{
    $u = require_login();
    $code = input('booking');
    $b = $code ? row('SELECT b.id, b.code FROM bookings b LEFT JOIN technicians t ON t.id = b.technician_id WHERE b.code = ? AND (b.customer_id = ? OR t.user_id = ?)', [$code, $u['id'], $u['id']]) : null;
    $sos = (bool)input('sos');
    if (is_post()) {
        check_csrf();
        $body = mb_substr(input('body'), 0, 2000);
        if (mb_strlen($body) < 5 && !$sos) {
            flash('Please describe the problem.', 'err');
        } else {
            q('INSERT INTO reports (user_id, booking_id, body) VALUES (?,?,?)', [$u['id'], $b['id'] ?? null, ($sos ? '[SOS] ' : '') . ($body ?: 'SOS pressed')]);
            foreach (rows("SELECT id FROM users WHERE role = 'admin' AND status = 'active'") as $a) {
                notify((int)$a['id'], $sos ? 'SOS ALERT' : 'New problem report', mb_substr($body, 0, 100) . ($b ? ' · booking ' . $b['code'] : ''), '/admin/reports');
            }
            if ($b) booking_event((int)$b['id'], (int)$u['id'], 'note', ($sos ? 'SOS: ' : 'Report: ') . mb_substr($body, 0, 200));
            flash($sos ? 'HaplosPH support has been alerted. If you are in danger, call 911 now.' : 'Thanks. Our team will look into it and get back to you.');
            redirect($b ? (my_technician() && str_contains($_SERVER['HTTP_REFERER'] ?? '', '/tech') ? '/tech/job/' . $b['code'] : '/booking/' . $b['code']) : '/activity');
        }
    }
    render($sos ? 'SOS' : 'Report a problem', function () use ($b, $sos) { ?>
      <form method="post" class="card form narrow">
        <?= csrf_field() ?>
        <h1><?= $sos ? 'Get help now' : 'Report a problem' ?></h1>
        <?php if ($sos): ?><div class="flash err"><b>If you are in danger, call 911 first.</b> This alerts HaplosPH staff with your booking details.</div><?php endif; ?>
        <?php if ($b): ?><p class="muted">About booking <code><?= h($b['code']) ?></code></p><?php endif; ?>
        <label>Describe the problem you are experiencing<?= $sos ? '' : ' (required)' ?><textarea name="body" rows="5" <?= $sos ? '' : 'required minlength="5"' ?> maxlength="2000"></textarea></label>
        <button class="btn <?= $sos ? 'danger' : '' ?> full"><?= $sos ? 'Send SOS alert' : 'Submit report' ?></button>
        <a class="btn ghost full" href="javascript:history.back()">Cancel</a>
      </form>
    <?php });
}
