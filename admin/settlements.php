<?php
// Weekly money owed between HaplosPH and technicians
// Address: /admin/settlements
// Weekly cash settlements: what each technician owes HaplosPH (or is owed) for completed, unsettled bookings.

$admin = require_admin();
$until = input('until', date('Y-m-d', strtotime('last sunday')));
if (!strtotime($until)) $until = date('Y-m-d');
if (is_post()) {
    check_csrf();
    if (input('act') === 'create') {
        $tid = (int)input('technician_id');
        $books = get_all("SELECT * FROM bookings WHERE technician_id = ? AND status = 'completed' AND payout_id IS NULL AND DATE(completed_at) <= ?", [$tid, $until]);
        if ($books) {
            $amount = array_sum(array_map('settlement_amount', $books));
            db()->beginTransaction();
            run_query('INSERT INTO payouts (technician_id, period_start, period_end, bookings_count, amount, created_by) VALUES (?,?,?,?,?,?)', [$tid, substr(min(array_column($books, 'completed_at')), 0, 10), $until, count($books), $amount, $admin['id']]);
            $pid = (int)db()->lastInsertId();
            run_query("UPDATE bookings SET payout_id = ? WHERE technician_id = ? AND status = 'completed' AND payout_id IS NULL AND DATE(completed_at) <= ?", [$pid, $tid, $until]);
            db()->commit();
            admin_log('settlement.create', "payout:$pid", peso($amount));
            flash('Settlement #' . $pid . ' created.');
        }
    } elseif (input('act') === 'paid') {
        $p = get_one("SELECT * FROM payouts WHERE id = ? AND status = 'pending'", [(int)input('id')]);
        $ref = mb_substr(input('reference'), 0, 80);
        if ($p && $ref !== '') {
            run_query("UPDATE payouts SET status = 'paid', reference = ?, paid_at = NOW() WHERE id = ?", [$ref, $p['id']]);
            $tu = (int)get_value('SELECT user_id FROM technicians WHERE id = ?', [$p['technician_id']]);
            notify($tu, 'Weekly settlement done', ((float)$p['amount'] >= 0 ? 'HaplosPH sent you ' : 'Your payment to HaplosPH was received: ') . peso(abs((float)$p['amount'])) . ' · ref ' . $ref, '/tech/earnings');
            admin_log('settlement.paid', "payout:{$p['id']}", $ref);
            flash('Settlement marked as settled.');
        } else {
            flash('Enter the GCash reference number.', 'err');
        }
    }
    redirect('/admin/settlements?until=' . urlencode($until));
}
$open = [];
foreach (get_all("SELECT b.*, t.display_name, t.gcash_number, t.gcash_name FROM bookings b JOIN technicians t ON t.id = b.technician_id WHERE b.status = 'completed' AND b.payout_id IS NULL AND DATE(b.completed_at) <= ?", [$until]) as $b) {
    $id = (int)$b['technician_id'];
    $open[$id] ??= ['name' => $b['display_name'], 'gcash' => $b['gcash_number'], 'gname' => $b['gcash_name'], 'n' => 0, 'amount' => 0.0, 'gross' => 0.0];
    $open[$id]['n']++;
    $open[$id]['amount'] += settlement_amount($b);
    $open[$id]['gross'] += $b['total'] + $b['tip'];
}
$recent = get_all('SELECT p.*, t.display_name FROM payouts p JOIN technicians t ON t.id = p.technician_id ORDER BY p.status = \'paid\', p.id DESC LIMIT 100');

show_header('Settlements', 'admin');
?>
<h1>Settlements</h1>
<p class="muted">Customers pay technicians in cash, so each technician sends HaplosPH its commission minus any HaplosPH-funded discount. A positive amount means HaplosPH pays the technician.</p>
<form class="filters" method="get"><label>Completed up to<input type="date" name="until" value="<?= e($until) ?>"></label><button class="btn sm">Show</button></form>
<section class="card"><h2>Not yet settled</h2>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Technician</th><th>GCash</th><th class="num">Jobs</th><th class="num">Collected from customers</th><th class="num">Balance</th><th></th></tr></thead>
    <tbody><?php foreach ($open as $tid => $o): ?>
      <tr><td><a href="/admin/technician/<?= $tid ?>"><?= e($o['name']) ?></a></td><td class="small"><?= e($o['gname']) ?><br><?= e($o['gcash']) ?></td><td class="num"><?= $o['n'] ?></td><td class="num"><?= peso($o['gross']) ?></td>
        <td class="num"><b class="<?= $o['amount'] < 0 ? 'err-text' : 'good-text' ?>"><?= $o['amount'] < 0 ? 'Owes ' . peso(-$o['amount']) : 'Pay ' . peso($o['amount']) ?></b></td>
        <td><form method="post"><?= csrf_field() ?><input type="hidden" name="act" value="create"><input type="hidden" name="technician_id" value="<?= $tid ?>"><button class="btn sm">Create settlement</button></form></td></tr>
    <?php endforeach; ?><?php if (!$open): ?><tr><td colspan="6" class="muted center">Everything up to this date is settled.</td></tr><?php endif; ?></tbody>
  </table></div>
</section>
<section class="card"><h2>Settlements</h2>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>#</th><th>Technician</th><th>Period</th><th class="num">Jobs</th><th class="num">Amount</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($recent as $p): ?>
      <tr><td><?= (int)$p['id'] ?></td><td><?= e($p['display_name']) ?></td><td class="small"><?= e($p['period_start']) ?> → <?= e($p['period_end']) ?></td><td class="num"><?= (int)$p['bookings_count'] ?></td>
        <td class="num"><?= (float)$p['amount'] < 0 ? 'Tech owes ' . peso(-$p['amount']) : 'Pay ' . peso($p['amount']) ?></td><td><?= status_badge($p['status'] === 'paid' ? 'paid' : 'pending') ?><?= $p['reference'] ? '<br><span class="small muted">ref ' . e($p['reference']) . '</span>' : '' ?></td>
        <td><?php if ($p['status'] === 'pending'): ?><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="act" value="paid"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input name="reference" placeholder="GCash ref no." required class="tiny"><button class="btn sm">Settled</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?><?php if (!$recent): ?><tr><td colspan="7" class="muted center">No settlements yet.</td></tr><?php endif; ?></tbody>
  </table></div>
</section>
<?php show_footer('admin');
