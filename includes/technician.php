<?php
// Finding and showing technicians.

const MAX_GALLERY = 6;

const MAX_CERTS = 2;

function location_bar(?array $loc)
{ ?>
    <form class="locbar" method="post" action="/location">
      <?= csrf_field() ?>
      <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI']) ?>">
      <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
      <?= area_select('area_id', $loc['area_id'] ?? null, false) ?>
      <input type="hidden" name="lat"><input type="hidden" name="lng">
      <button type="button" class="chip" data-geo>Use my location</button>
    </form>
    <?php if ($loc): ?><p class="small muted loc-status"><?= str_starts_with((string)$loc['label'], 'Near ') ? 'Using your current location (' . e($loc['label']) . ')' : 'Showing technicians near ' . e($loc['label']) ?></p><?php endif; ?>
<?php }

// Technician search shared by the list page and favorites.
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
    $list = get_all($sql, $params);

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

// First approved gallery photo per technician id.
function thumbnails(array $techIds): array
{
    if (!$techIds) return [];
    $in = implode(',', array_fill(0, count($techIds), '?'));
    $out = [];
    foreach (get_all("SELECT * FROM technician_files WHERE kind='gallery' AND status='approved' AND technician_id IN ($in) ORDER BY sort_order, id", array_values($techIds)) as $f) {
        $out[(int)$f['technician_id']] ??= $f;
    }
    return $out;
}

function tech_card(array $t, array $favIds)
{
    $tags = [];
    if ($t['approved_at'] && strtotime($t['approved_at']) > strtotime('-30 days')) $tags[] = 'New arrival';
    elseif ($t['profile_updated_at'] && strtotime($t['profile_updated_at']) > strtotime('-14 days')) $tags[] = 'Newly updated'; ?>
    <article class="tcard">
      <a class="tphoto" href="/t/<?= (int)$t['id'] ?>">
        <img src="<?= e(file_url($t['thumb'])) ?>" alt="" loading="lazy">
        <?php foreach ($tags as $tag): ?><span class="tag"><?= e($tag) ?></span><?php endforeach; ?>
      </a>
      <div class="tbody">
        <div class="trow"><a class="tname" href="/t/<?= (int)$t['id'] ?>"><?= e($t['display_name']) ?></a>
          <span class="earliest"><?= $t['earliest'] ? 'Earliest ' . e(date(date('Y-m-d', $t['earliest']) === date('Y-m-d') ? 'H:i' : 'D H:i', $t['earliest'])) : status_badge($t['availability']) ?></span></div>
        <?= stars((float)$t['rating_avg'], (int)$t['rating_count']) ?>
        <div class="trow"><span class="muted small"><?= $t['km'] !== null ? e(number_format($t['km'], $t['km'] < 10 ? 1 : 0)) . ' km · ' : '' ?><?= e($t['district']) ?></span>
          <span class="tact">
            <?php if (current_user()): ?>
            <form method="post" action="/favorite/<?= (int)$t['id'] ?>" class="inline"><?= csrf_field() ?><button class="heart<?= in_array((int)$t['id'], $favIds, true) ? ' on' : '' ?>" aria-label="Favorite"><svg viewBox="0 0 24 24" width="20" height="20"><path d="M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.5-7 10-7 10z"/></svg></button></form>
            <?php endif; ?>
            <a class="btn sm" href="/book/<?= (int)$t['id'] ?>">Book</a>
          </span></div>
      </div>
    </article>
<?php }

function tech_prices(int $techId): array
{
    return get_all('SELECT ts.*, s.name, c.name cat FROM technician_services ts JOIN services s ON s.id = ts.service_id JOIN service_categories c ON c.id = s.category_id
                 WHERE ts.technician_id = ? AND s.active = 1 ORDER BY c.sort_order, s.sort_order, ts.duration_min', [$techId]);
}

function days_label(string $days): string
{
    $names = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $d = array_map('intval', explode(',', $days));
    if (count($d) === 7) return 'every day';
    return implode(', ', array_map(fn($i) => $names[$i] ?? '', $d));
}

function tech_files(int $techId): array
{
    $out = ['gallery' => [], 'certificate' => [], 'id_front' => [], 'selfie' => [], 'clearance' => []];
    foreach (get_all('SELECT * FROM technician_files WHERE technician_id = ? ORDER BY sort_order, id', [$techId]) as $f) $out[$f['kind']][] = $f;
    return $out;
}

// What is still missing before a technician can submit for review.
// ID documents are checked by the admin, so a technician can't swap them after sending the application.
const ID_DOCUMENTS = ['id_front', 'selfie', 'clearance'];
const DOCUMENT_LOCKED_MESSAGE = 'This document was already sent for checking. Please contact support if you need to change it.';

// True if the technician may not replace or delete this file. A rejected document can always be replaced.
function document_locked(array $t, array $file): bool
{
    if (!in_array($file['kind'], ID_DOCUMENTS, true) || $file['status'] === 'rejected') return false;
    return in_array($t['status'], ['pending', 'approved', 'suspended'], true);
}

// Use inside a transaction. Others must wait before they can change this technician's photos or approval.
function lock_technician(int $techId): array
{
    return get_one('SELECT * FROM technicians WHERE id = ? FOR UPDATE', [$techId]);
}

// A short text that changes when any file is added, removed or checked, like "5:pending,6:approved"
function files_version(int $techId): string
{
    $list = [];
    foreach (get_all('SELECT id, status FROM technician_files WHERE technician_id = ? ORDER BY id', [$techId]) as $f) $list[] = $f['id'] . ':' . $f['status'];
    return implode(',', $list);
}

function tech_missing(array $t): array
{
    $f = tech_files((int)$t['id']);
    $miss = [];
    if (count(array_filter($f['gallery'], fn($x) => $x['status'] !== 'rejected')) < 1) $miss[] = 'At least 1 profile photo';
    if (!$f['id_front']) $miss[] = 'A photo of your government ID';
    if (!$f['selfie']) $miss[] = 'A selfie holding your ID';
    if (!$f['clearance']) $miss[] = 'NBI or police clearance';
    if (!get_value('SELECT COUNT(*) FROM technician_services WHERE technician_id = ?', [$t['id']])) $miss[] = 'A price for at least one service';
    if (!$t['gcash_number']) $miss[] = 'GCash details for payouts';
    return $miss;
}

function request_card(array $b)
{ ?>
    <article class="card request">
      <div class="head-row"><b>New booking request</b><span class="badge wait"><span data-countdown="<?= strtotime($b['expires_at']) ?>"></span> to reply</span></div>
      <dl class="dl">
        <dt>Service</dt><dd><?= e($b['service']) ?>, <?= (int)$b['duration_min'] ?> min</dd>
        <dt>When</dt><dd><?= e(show_date($b['scheduled_at'], 'D, M j · g:i A')) ?></dd>
        <dt>Where</dt><dd><?= e($b['district']) ?> · <?= e($b['distance_km']) ?> km <span class="muted small">(full address after you accept)</span></dd>
        <dt>You earn</dt><dd><b><?= peso($b['technician_earning']) ?></b> <span class="muted small">incl. <?= peso($b['travel_fee']) ?> travel · customer pays cash <?= peso($b['total']) ?></span></dd>
      </dl>
      <form method="post" action="/tech/job/<?= e($b['code']) ?>" class="row">
        <?= csrf_field() ?>
        <button class="btn" name="act" value="accepted">Accept booking</button>
        <button class="btn ghost danger" name="act" value="declined" data-confirm="Decline this booking?">Decline</button>
      </form>
    </article>
<?php }
