<?php
// Cities we serve
// Address: /admin/areas

require_admin();
if (is_post()) {
    check_csrf();
    if (input('act') === 'toggle') {
        run_query('UPDATE areas SET active = 1 - active WHERE id = ?', [(int)input('id')]);
        admin_log('area.toggle', 'area:' . (int)input('id'));
    } else {
        $prov = clean_name(input('province'));
        $dist = clean_name(input('district'));
        $lat = (float)input('lat');
        $lng = (float)input('lng');
        if ($prov && $dist && $lat >= 4 && $lat <= 22 && $lng >= 116 && $lng <= 127) {
            try {
                run_query('INSERT INTO areas (province, district, lat, lng) VALUES (?,?,?,?)', [$prov, $dist, $lat, $lng]);
                admin_log('area.create', "$dist, $prov");
                flash('Area added.');
            } catch (PDOException) { flash('That area already exists.', 'err'); }
        } else {
            flash('Enter province, city and coordinates inside the Philippines (copy them from Google Maps).', 'err');
        }
    }
    redirect('/admin/areas');
}
$list = get_all('SELECT a.*, (SELECT COUNT(*) FROM technicians t WHERE t.area_id = a.id) techs FROM areas a ORDER BY province, district');

show_header('Service areas', 'admin');
?>
<h1>Service areas</h1>
<form method="post" class="card filters"><?= csrf_field() ?>
  <input name="province" placeholder="Province" required><input name="district" placeholder="City / municipality" required>
  <input name="lat" placeholder="Latitude e.g. 13.94" required class="tiny"><input name="lng" placeholder="Longitude e.g. 121.16" required class="tiny"><button class="btn sm">Add area</button>
</form>
<div class="table-wrap"><table class="table">
  <thead><tr><th>Province</th><th>City / municipality</th><th>Coordinates</th><th class="num">Technicians</th><th>Status</th><th></th></tr></thead>
  <tbody><?php foreach ($list as $a): ?><tr><td><?= e($a['province']) ?></td><td><?= e($a['district']) ?></td><td class="small"><?= e($a['lat']) ?>, <?= e($a['lng']) ?></td><td class="num"><?= (int)$a['techs'] ?></td><td><?= status_badge($a['active'] ? 'active' : 'suspended') ?></td>
    <td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="link small"><?= $a['active'] ? 'Turn off' : 'Turn on' ?></button></form></td></tr><?php endforeach; ?></tbody>
</table></div>
<?php show_footer('admin');
