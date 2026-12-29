<?php
// Helpers for the admin pages.

const EDITABLE_SETTINGS = [
    'commission_rate' => ['Commission (% of service price)', 0, 60],
    'travel_base_fee' => ['Base travel fee (₱)', 0, 1000],
    'travel_fee_per_km' => ['Travel fee per km after 2 km (₱)', 0, 200],
    'accept_timeout_minutes' => ['Minutes a technician has to accept', 3, 120],
    'auto_resting_after_missed' => ['Set technician to Resting after this many missed requests (0 = never)', 0, 20],
    'min_booking_lead_minutes' => ['Earliest booking, minutes from now', 0, 600],
    'first_booking_discount' => ['First-booking discount (₱, 0 = off)', 0, 2000],
];

function date_range(): array
{
    $from = input('from', date('Y-m-d', strtotime('-6 days')));
    $to = input('to', date('Y-m-d'));
    if (!strtotime($from)) $from = date('Y-m-d', strtotime('-6 days'));
    if (!strtotime($to)) $to = date('Y-m-d');
    return [$from, $to];
}

function range_form(string $from, string $to, string $extra = '')
{ ?>
    <form class="filters" method="get">
      <label>From<input type="date" name="from" value="<?= e($from) ?>"></label>
      <label>To<input type="date" name="to" value="<?= e($to) ?>"></label>
      <?= $extra ?>
      <button class="btn sm">Apply</button>
      <span class="quick"><a href="?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">Today</a> · <a href="?from=<?= date('Y-m-d', strtotime('-6 days')) ?>&to=<?= date('Y-m-d') ?>">7 days</a> · <a href="?from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-d') ?>">This month</a></span>
    </form>
<?php }
