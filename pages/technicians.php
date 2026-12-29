<?php
// List of technicians, with search and filters
// Address: /technicians

$f = [
    'group' => in_array(input('group'), ['wellness', 'beauty'], true) ? input('group') : '',
    'service' => (int)input('service'), 'gender' => input('gender'), 'status' => input('status'),
    'q' => mb_substr(input('q'), 0, 60), 'sort' => input('sort', 'nearest'), 'age' => preg_match('/^\d{2}-\d{0,2}$/', input('age')) ? input('age') : '',
    'tag_new' => input('tag_new'), 'tag_updated' => input('tag_updated'), 'tag_rated' => input('tag_rated'),
];
$list = find_technicians($f);
$u = current_user();
$favIds = $u ? array_map('intval', array_column(get_all('SELECT technician_id FROM favorites WHERE user_id = ?', [$u['id']]), 'technician_id')) : [];
$services = get_all('SELECT s.id, s.name, c.name cat, c.group_name FROM services s JOIN service_categories c ON c.id = s.category_id WHERE s.active = 1 ORDER BY c.sort_order, s.sort_order');
$title = ['wellness' => 'Wellness at Home', 'beauty' => 'Beauty at Home'][$f['group']] ?? 'All technicians';

show_header($title);
?>
<?php location_bar(my_location()); ?>
<h1><?= e($title) ?></h1>
<form class="filters" method="get" data-autosubmit>
  <input type="hidden" name="group" value="<?= e($f['group']) ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Search technician name">
  <select name="service" aria-label="Service type"><option value="">All services</option>
    <?php foreach ($services as $s): if ($f['group'] && $s['group_name'] !== $f['group']) continue; ?>
      <option value="<?= (int)$s['id'] ?>" <?= $f['service'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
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
      <div class="row"><a class="btn ghost" href="?group=<?= e($f['group']) ?>">Reset</a><button class="btn">Apply</button></div>
    </div>
  </details>
</form>
<?php if (!my_location()): ?><p class="hint">Choose your city above to see distance and nearby technicians first.</p><?php endif; ?>
<?php if (!$list): ?><div class="empty"><p>No technicians match these filters yet.</p><a class="btn ghost" href="?group=<?= e($f['group']) ?>">Clear filters</a></div><?php endif; ?>
<div class="tlist"><?php foreach ($list as $t) tech_card($t, $favIds); ?></div>
<?php show_footer();
