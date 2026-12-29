<?php
// Saves the customer's city, then goes back
// Address: /location

if (!is_post()) show_error(404);
check_csrf();
$lat = (float)input('lat');
$lng = (float)input('lng');
if ($lat && $lng && abs($lat) <= 90 && abs($lng) <= 180) {
    // Use the closest known area for the booking form.
    $best = null; $bestKm = INF;
    foreach (get_all('SELECT * FROM areas WHERE active = 1') as $a) {
        $km = distance_km($lat, $lng, (float)$a['lat'], (float)$a['lng']);
        if ($km < $bestKm) { $bestKm = $km; $best = $a; }
    }
    $_SESSION['loc'] = ['lat' => $lat, 'lng' => $lng, 'area_id' => $best ? (int)$best['id'] : null, 'label' => $best ? 'Near ' . $best['district'] : 'My location'];
} elseif ($a = get_one('SELECT * FROM areas WHERE id = ? AND active = 1', [(int)input('area_id')])) {
    $_SESSION['loc'] = ['lat' => (float)$a['lat'], 'lng' => (float)$a['lng'], 'area_id' => (int)$a['id'], 'label' => $a['district']];
} else {
    unset($_SESSION['loc']);
}
$back = input('back', '/');
redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : '/');
