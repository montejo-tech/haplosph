<?php
// Every address on the website starts here.
// This file looks at the address and opens the matching file in pages/, technician/ or admin/.
// To add a page: make the file, then add one line to the $pages list below.

$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/') ?: '/';

// On your own PC, let PHP send the css, js and logo files by itself.
if (PHP_SAPI === 'cli-server' && preg_match('#^/assets/[a-z0-9_-]+\.[a-z0-9]+$#', $path) && is_file(__DIR__ . $path)) {
    return false;
}

require __DIR__ . '/includes/connect.php';
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/login.php';
require __DIR__ . '/includes/upload.php';
require __DIR__ . '/includes/booking.php';
require __DIR__ . '/includes/technician.php';
require __DIR__ . '/includes/admin.php';

// Show errors on your PC, hide them on the live website.
error_reporting(E_ALL);
ini_set('display_errors', config('debug') ? '1' : '0');
date_default_timezone_set(config('timezone') ?: 'Asia/Manila');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

start_session();
expire_stale_bookings();

// {id}, {techId} and {code} are the parts that change. The page can use them as $id, $techId and $code.
$pages = [
    // Customer
    '/'                        => 'pages/home.php',
    '/technicians'             => 'pages/technicians.php',
    '/t/{id}'                  => 'pages/technician.php',
    '/book/{techId}'           => 'pages/book.php',
    '/activity'                => 'pages/activity.php',
    '/booking/{code}'          => 'pages/booking.php',
    '/booking/{code}/messages' => 'pages/messages.php',
    '/favorites'               => 'pages/favorites.php',
    '/favorite/{techId}'       => 'pages/favorite_save.php',
    '/location'                => 'pages/location_save.php',
    '/report'                  => 'pages/report.php',

    // Accounts and other pages
    '/login'                   => 'pages/login.php',
    '/register'                => 'pages/register.php',
    '/logout'                  => 'pages/logout.php',
    '/setup'                   => 'pages/setup.php',
    '/account'                 => 'pages/account.php',
    '/notifications'           => 'pages/notifications.php',
    '/api/ping'                => 'pages/check_new.php',
    '/file/{id}'               => 'pages/file.php',
    '/terms'                   => 'pages/terms.php',
    '/about'                   => 'pages/about.php',

    // Technician
    '/tech'                    => 'technician/dashboard.php',
    '/tech/apply'              => 'technician/apply.php',
    '/tech/photos'             => 'technician/photos.php',
    '/tech/pricing'            => 'technician/pricing.php',
    '/tech/profile'            => 'technician/profile.php',
    '/tech/jobs'               => 'technician/jobs.php',
    '/tech/job/{code}'         => 'technician/job.php',
    '/tech/earnings'           => 'technician/earnings.php',
    '/tech/manual'             => 'technician/manual.php',

    // Admin
    '/admin'                   => 'admin/dashboard.php',
    '/admin/technicians'       => 'admin/technicians.php',
    '/admin/technician/{id}'   => 'admin/technician.php',
    '/admin/customers'         => 'admin/customers.php',
    '/admin/customer/{id}'     => 'admin/customer.php',
    '/admin/bookings'          => 'admin/bookings.php',
    '/admin/booking/{code}'    => 'admin/booking.php',
    '/admin/reports'           => 'admin/reports.php',
    '/admin/settlements'       => 'admin/settlements.php',
    '/admin/services'          => 'admin/services.php',
    '/admin/areas'             => 'admin/areas.php',
    '/admin/settings'          => 'admin/settings.php',
    '/admin/log'               => 'admin/log.php',
];

foreach ($pages as $address => $file) {
    // Turn '/t/{id}' into a pattern: ids are numbers, booking codes are 8 letters or numbers.
    $pattern = str_replace(
        ['{id}', '{techId}', '{code}'],
        ['(?<id>\d+)', '(?<techId>\d+)', '(?<code>[A-Z0-9]{8})'],
        $address
    );
    if (preg_match('#^' . $pattern . '$#', $path, $found)) {
        $id = (int)($found['id'] ?? 0);
        $techId = (int)($found['techId'] ?? 0);
        $code = $found['code'] ?? '';
        require __DIR__ . '/' . $file;
        exit;
    }
}
show_error(404);
