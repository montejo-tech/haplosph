<?php
// Home page: available technicians in rows, with a search bar above. Filters switch the rows to one grid.
// Address: /

const HOME_PER_PAGE = 12;
const HOME_ROW_SIZE = 12;

$f = [
    'group' => in_array(input('group'), ['wellness', 'beauty'], true) ? input('group') : '',
    'service' => (int)input('service'),
    'when' => in_array(input('when'), ['now', 'today', 'upcoming'], true) ? input('when') : '',
    'min_rating' => in_array(input('rating'), ['4', '4.5'], true) ? (float)input('rating') : 0,
    'price_max' => in_array(input('price'), ['500', '800', '1000', '1500'], true) ? (float)input('price') : 0,
    'gender' => in_array(input('gender'), ['male', 'female'], true) ? input('gender') : '',
    'sort' => in_array(input('sort'), ['nearest', 'rating', 'price', 'earliest'], true) ? input('sort') : 'nearest',
    'q' => mb_substr(input('q'), 0, 60),
];
$page = max(1, (int)input('page', '1'));

$list = find_technicians($f);
$total = count($list);
$readyNow = count(array_filter($list, fn($t) => in_array($t['state'], ['now', 'today'], true)));
$u = current_user();
$favIds = $u ? array_map('intval', array_column(get_all('SELECT technician_id FROM favorites WHERE user_id = ?', [$u['id']]), 'technician_id')) : [];
$services = get_all('SELECT s.id, s.name, c.group_name FROM services s JOIN service_categories c ON c.id = s.category_id WHERE s.active = 1 ORDER BY c.sort_order, s.sort_order');
$accept_minutes = (int)setting('accept_timeout_minutes', '15');

// With any filter (other than the category tab) the page shows one grid. Without filters it shows rows.
$filtered = $f['service'] || $f['when'] || $f['min_rating'] || $f['price_max'] || $f['gender'] || $f['q'] || $f['sort'] !== 'nearest';

// Rows, all built from the same real list.
$rows = [];
if (!$filtered) {
    $rows['Available now'] = array_values(array_filter($list, fn($t) => $t['state'] === 'now'));
    $rows['Available today'] = array_values(array_filter($list, fn($t) => $t['state'] === 'today'));
    $rows['Upcoming schedule'] = array_values(array_filter($list, fn($t) => $t['state'] === 'next'));
    $rated = array_values(array_filter($list, fn($t) => (int)$t['rating_count'] > 0));
    usort($rated, fn($a, $b) => [$b['rating_avg'], $b['rating_count']] <=> [$a['rating_avg'], $a['rating_count']]);
    $rows['Top rated'] = $rated;
    $priced = array_values(array_filter($list, fn($t) => $t['start_price'] !== null));
    usort($priced, fn($a, $b) => $a['start_price'] <=> $b['start_price']);
    $rows['Lowest prices'] = $priced;
    foreach ($rows as $k => $rowList) $rows[$k] = array_slice($rowList, 0, HOME_ROW_SIZE);
    $rows = array_filter($rows, fn($r) => $r);
}
$shown = array_slice($list, 0, $page * HOME_PER_PAGE);
$anyFilter = array_filter($_GET, fn($v, $k) => $v !== '' && $v !== null && $k !== 'page', ARRAY_FILTER_USE_BOTH);

// Links that keep the current filters and change one thing.
function home_link(array $change): string
{
    $qs = array_merge($_GET, $change);
    unset($qs['page']);
    foreach ($qs as $k => $v) if ($v === '' || $v === null) unset($qs[$k]);
    return '/' . ($qs ? '?' . http_build_query($qs) : '');
}

show_header('Explore', 'customer', 'is-home');
?>
<script>try { if (sessionStorage.getItem('haplosLoaderSeen')) document.documentElement.classList.add('loader-skip'); } catch (e) {}</script>
<div class="loader" id="loader" role="status" aria-live="polite">
  <div class="loader-mark">
    <img class="loader-logo" src="/assets/logo-leaf.png" alt="HaplosPH logo" width="384" height="384">
  </div>
  <p class="loader-brand">HaplosPH</p>
  <div class="loader-track" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
  <p class="loader-text">Preparing your wellness experience…</p>
</div>
<div class="home">
  <div class="home-top">
    <?php location_bar(my_location()); ?>

    <form class="sbar" method="get" data-autosubmit>
      <?php if ($f['group']): ?><input type="hidden" name="group" value="<?= e($f['group']) ?>"><?php endif; ?>
      <label class="sb-seg"><span>Service</span>
        <select name="service"><option value="">Any service</option>
          <?php foreach ($services as $s): if ($f['group'] && $s['group_name'] !== $f['group']) continue; ?>
            <option value="<?= (int)$s['id'] ?>" <?= $f['service'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
          <?php endforeach; ?></select></label>
      <label class="sb-seg"><span>Availability</span>
        <select name="when"><?php foreach (['' => 'Any time', 'now' => 'Available now', 'today' => 'Available today', 'upcoming' => 'Upcoming'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['when'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      <label class="sb-seg"><span>Rating</span>
        <select name="rating"><?php foreach (['' => 'Any rating', '4' => '4.0 and up', '4.5' => '4.5 and up'] as $k => $l): ?><option value="<?= $k ?>" <?= (string)($f['min_rating'] ? rtrim(rtrim(number_format($f['min_rating'], 1), '0'), '.') : '') === (string)$k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      <label class="sb-seg"><span>Price</span>
        <select name="price"><?php foreach (['' => 'Any price', '500' => 'Up to ₱500', '800' => 'Up to ₱800', '1000' => 'Up to ₱1,000', '1500' => 'Up to ₱1,500'] as $k => $l): ?><option value="<?= $k ?>" <?= (string)($f['price_max'] ? (int)$f['price_max'] : '') === (string)$k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      <label class="sb-seg sb-name"><span>Name</span>
        <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Search technicians"></label>
      <button class="sb-go" type="submit" aria-label="Search"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg></button>
      <div class="sbar-sub">
        <label>Sort by
          <select name="sort"><?php foreach (['nearest' => 'Relevance', 'rating' => 'Highest rated', 'price' => 'Lowest price', 'earliest' => 'Earliest available'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['sort'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
        <label>Gender
          <select name="gender"><?php foreach (['' => 'Any', 'female' => 'Female', 'male' => 'Male'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['gender'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
        <?php if ($anyFilter): ?><a class="sbar-clear" href="/">Clear all</a><?php endif; ?>
      </div>
    </form>

    <nav class="home-tabs" aria-label="Service categories">
      <a href="<?= e(home_link(['group' => ''])) ?>" class="<?= $f['group'] === '' ? 'on' : '' ?>">All</a>
      <a href="<?= e(home_link(['group' => 'wellness'])) ?>" class="<?= $f['group'] === 'wellness' ? 'on' : '' ?>">Wellness at Home</a>
      <a href="<?= e(home_link(['group' => 'beauty'])) ?>" class="<?= $f['group'] === 'beauty' ? 'on' : '' ?>">Beauty at Home</a>
    </nav>
  </div>

  <section class="home-intro">
    <h1><?= $readyNow ? e(plural($readyNow, 'technician')) . ' ready to book' : 'Technicians' ?></h1>
    <p class="muted">
      <?php if (!$total): ?><?= $anyFilter ? 'No technicians match these filters.' : 'No technicians on HaplosPH yet.' ?>
      <?php elseif ($filtered): ?>Showing <?= min($total, $page * HOME_PER_PAGE) ?> of <?= e(plural($total, 'technician')) ?>.
      <?php else: ?><?= e(plural($total, 'technician')) ?> on HaplosPH. Available technicians are shown first.<?php endif; ?>
    </p>
  </section>

  <?php if (!$total): ?>
    <div class="empty home-empty">
      <p><?= $anyFilter ? 'No technicians match these filters yet. Try a different time, rating or price.' : 'No technicians are available right now. Check back soon.' ?></p>
      <?php if ($anyFilter): ?><a class="btn ghost" href="/">Clear filters</a><?php endif; ?>
    </div>
  <?php elseif (!$filtered): ?>
    <?php foreach ($rows as $title => $rowList): ?>
      <section class="hrow">
        <div class="hrow-head">
          <h2><?= e($title) ?></h2>
          <div class="hrow-arrows">
            <button type="button" class="arrow-btn" data-scroll="-1" aria-label="Scroll left">‹</button>
            <button type="button" class="arrow-btn" data-scroll="1" aria-label="Scroll right">›</button>
          </div>
        </div>
        <div class="hrow-track"><?php foreach ($rowList as $t) listing_card($t, $favIds); ?></div>
      </section>
    <?php endforeach; ?>
    <p class="hrow-more"><a href="<?= e(home_link(['sort' => 'nearest', 'when' => 'today'])) ?>">See all technicians →</a></p>
  <?php else: ?>
    <div class="home-list"><?php foreach ($shown as $t) listing_card($t, $favIds); ?></div>
    <?php if ($total > count($shown)): ?>
      <div class="load-more"><a class="btn ghost" href="<?= e(home_link(['page' => $page + 1])) ?>">Show more technicians</a></div>
    <?php endif; ?>
  <?php endif; ?>

  <section class="home-steps" aria-label="How HaplosPH works">
    <div class="steps-side">
      <p class="steps-label">How HaplosPH works</p>
      <?php if (!current_user()): ?>
        <a class="apply-link" href="/register?as=technician">Apply as a technician <span aria-hidden="true">→</span></a>
      <?php endif; ?>
    </div>
    <ol>
      <li><span class="step-n">1</span><span><b>Choose a technician</b> near you by service, rating and earliest time.</span></li>
      <li><span class="step-n">2</span><span><b>Book a time.</b> The technician confirms within <?= $accept_minutes ?> minutes.</span></li>
      <li><span class="step-n">3</span><span><b>Relax at home.</b> Track their arrival and chat inside the app.</span></li>
      <li><span class="step-n">4</span><span><b>Rate your session</b> and add a tip if you like.</span></li>
    </ol>
  </section>
  <div class="become-row">
    <div class="become-text">
      <p>Want to offer your services? <a href="/register?as=technician">Become a technician</a></p>
      <small>Set your own services and prices. Customers pay you in cash, and HaplosPH keeps a commission on each completed session.</small>
    </div>
    <a class="btn" href="/register?as=technician">Apply now</a>
  </div>
</div>
<?php show_footer();
