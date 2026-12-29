<?php
// Earnings, with a CSV download
// Address: /tech/earnings

$t = require_tech(true);
$from = input('from', date('Y-m-01'));
$to = input('to', date('Y-m-d'));
if (!strtotime($from)) $from = date('Y-m-01');
if (!strtotime($to)) $to = date('Y-m-d');
$list = get_all("SELECT b.*, s.name service FROM bookings b JOIN services s ON s.id = b.service_id WHERE b.technician_id = ? AND b.status = 'completed' AND DATE(b.completed_at) BETWEEN ? AND ? ORDER BY b.completed_at DESC", [$t['id'], $from, $to]);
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
foreach (get_all("SELECT * FROM bookings WHERE technician_id = ? AND status = 'completed' AND payout_id IS NULL", [$t['id']]) as $b) $balance += settlement_amount($b);

show_header('Earnings', 'tech');
?>
<h1>Earnings</h1>
<form class="filters" method="get"><label>From<input type="date" name="from" value="<?= e($from) ?>"></label><label>To<input type="date" name="to" value="<?= e($to) ?>"></label><button class="btn sm">Show</button>
  <a class="chip" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export=csv">Download CSV</a></form>
<div class="stats">
  <div class="stat"><span>You earned</span><b><?= peso($sum['earned']) ?></b><small><?= plural($sum['jobs'], 'job') ?></small></div>
  <div class="stat"><span>Tips</span><b><?= peso($sum['tips']) ?></b></div>
  <div class="stat"><span>HaplosPH commission</span><b><?= peso($sum['commission']) ?></b><small><?= e(setting('commission_rate')) ?>% of service price</small></div>
  <div class="stat <?= $balance < 0 ? 'bad' : 'good' ?>"><span><?= $balance < 0 ? 'You owe HaplosPH' : 'HaplosPH owes you' ?></span><b><?= peso(abs($balance)) ?></b><small>unsettled, all time</small></div>
</div>
<p class="small muted">Customers pay you in cash, so the commission (minus any discount HaplosPH funded) is settled with HaplosPH each week via GCash.</p>
<div class="table-wrap"><table class="table">
  <thead><tr><th>Date</th><th>Service</th><th class="num">Price</th><th class="num">Commission</th><th class="num">Travel</th><th class="num">Tip</th><th class="num">You earn</th></tr></thead>
  <tbody><?php foreach ($list as $b): ?><tr><td><a href="/tech/job/<?= e($b['code']) ?>"><?= e(show_date($b['completed_at'], 'M j')) ?></a></td><td><?= e($b['service']) ?> <span class="muted"><?= (int)$b['duration_min'] ?>m</span></td><td class="num"><?= peso($b['service_price']) ?></td><td class="num">−<?= peso($b['commission']) ?></td><td class="num"><?= peso($b['travel_fee']) ?></td><td class="num"><?= peso($b['tip']) ?></td><td class="num"><b><?= peso($b['technician_earning'] + $b['tip']) ?></b></td></tr><?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="7" class="muted center">No completed jobs in this period.</td></tr><?php endif; ?></tbody>
</table></div>
<?php show_footer('tech');
