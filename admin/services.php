<?php
// Services and prices
// Address: /admin/services

require_admin();
if (is_post()) {
    check_csrf();
    $id = (int)input('id');
    $name = mb_substr(input('name'), 0, 100);
    $min = (float)input('min_price');
    $max = (float)input('max_price');
    $cat = (int)input('category_id');
    if ($name === '' || $min < 0 || $max < $min || !get_value('SELECT id FROM service_categories WHERE id = ?', [$cat])) {
        flash('Check the name, category and price range (max must be at least min).', 'err');
    } elseif ($id) {
        run_query('UPDATE services SET category_id = ?, name = ?, description = ?, min_price = ?, max_price = ?, active = ?, sort_order = ? WHERE id = ?', [$cat, $name, input('description') ?: null, $min, $max, input('active') ? 1 : 0, (int)input('sort_order'), $id]);
        admin_log('service.update', "service:$id", "$name $min-$max");
        flash('Service saved.');
    } else {
        try {
            run_query('INSERT INTO services (category_id, name, description, min_price, max_price, sort_order) VALUES (?,?,?,?,?,?)', [$cat, $name, input('description') ?: null, $min, $max, (int)input('sort_order')]);
            admin_log('service.create', $name);
            flash('Service added.');
        } catch (PDOException) {
            flash('A service with that name already exists.', 'err');
        }
    }
    redirect('/admin/services');
}
$cats = get_all('SELECT * FROM service_categories ORDER BY sort_order');
$list = get_all('SELECT s.*, c.name cat, (SELECT COUNT(DISTINCT technician_id) FROM technician_services ts WHERE ts.service_id = s.id) techs FROM services s JOIN service_categories c ON c.id = s.category_id ORDER BY c.sort_order, s.sort_order');

show_header('Services', 'admin');
// A <form> can't sit inside a <tr>, so each row's inputs point at a form outside the table with form="...".
$catSel = function (int $sel, string $f) use ($cats) { $o = '<select name="category_id" form="' . $f . '">'; foreach ($cats as $c) $o .= '<option value="' . (int)$c['id'] . '"' . ((int)$c['id'] === $sel ? ' selected' : '') . '>' . e($c['name']) . '</option>'; return $o . '</select>'; };
?>
<h1>Services &amp; price ranges</h1>
<p class="muted">Technicians set their own price within each range.</p>
<?php foreach ($list as $s): ?><form method="post" id="svc<?= (int)$s['id'] ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"></form><?php endforeach; ?>
<form method="post" id="svcnew"><?= csrf_field() ?></form>
<div class="table-wrap"><table class="table edit">
  <thead><tr><th>Category</th><th>Name</th><th>Description</th><th class="num">Min ₱</th><th class="num">Max ₱</th><th>Order</th><th>On</th><th>Techs</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($list as $s): $f = 'svc' . (int)$s['id']; ?>
    <tr><td><?= $catSel((int)$s['category_id'], $f) ?></td><td><input form="<?= $f ?>" name="name" value="<?= e($s['name']) ?>" required></td><td><input form="<?= $f ?>" name="description" value="<?= e($s['description']) ?>"></td>
      <td><input form="<?= $f ?>" type="number" name="min_price" value="<?= e((float)$s['min_price']) ?>" step="10" class="tiny"></td><td><input form="<?= $f ?>" type="number" name="max_price" value="<?= e((float)$s['max_price']) ?>" step="10" class="tiny"></td>
      <td><input form="<?= $f ?>" type="number" name="sort_order" value="<?= (int)$s['sort_order'] ?>" class="tiny"></td><td><input form="<?= $f ?>" type="checkbox" name="active" value="1" <?= $s['active'] ? 'checked' : '' ?>></td><td class="num"><?= (int)$s['techs'] ?></td><td><button form="<?= $f ?>" class="btn sm">Save</button></td></tr>
  <?php endforeach; ?>
    <tr class="new"><td><?= $catSel(0, 'svcnew') ?></td><td><input form="svcnew" name="name" placeholder="New service" required></td><td><input form="svcnew" name="description"></td>
      <td><input form="svcnew" type="number" name="min_price" value="300" step="10" class="tiny"></td><td><input form="svcnew" type="number" name="max_price" value="2000" step="10" class="tiny"></td><td><input form="svcnew" type="number" name="sort_order" value="99" class="tiny"></td><td></td><td></td><td><button form="svcnew" class="btn sm">Add</button></td></tr>
  </tbody>
</table></div>
<?php show_footer('admin');
