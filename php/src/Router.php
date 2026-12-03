<?php
declare(strict_types=1);

function dispatch(): void
{
    date_default_timezone_set(config('timezone') ?: 'Asia/Manila');
    if (config('debug')) {
        ini_set('display_errors', '1');
        error_reporting(E_ALL);
    } else {
        ini_set('display_errors', '0');
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    start_session();
    expire_stale_bookings();

    $path = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/') ?: '/';
    $post = is_post();

    // Exact routes
    $routes = [
        '/' => 'page_home',
        '/technicians' => 'page_technicians',
        '/favorites' => 'page_favorites',
        '/activity' => 'page_activity',
        '/account' => 'page_account',
        '/notifications' => 'page_notifications',
        '/report' => 'page_report',
        '/login' => 'page_login',
        '/register' => 'page_register',
        '/setup' => 'page_setup',
        '/terms' => 'page_terms',
        '/about' => 'page_about',
        '/api/ping' => 'api_ping',
        '/tech' => 'page_tech_dashboard',
        '/tech/apply' => 'page_tech_apply',
        '/tech/photos' => 'page_tech_photos',
        '/tech/pricing' => 'page_tech_pricing',
        '/tech/profile' => 'page_tech_profile',
        '/tech/jobs' => 'page_tech_jobs',
        '/tech/earnings' => 'page_tech_earnings',
        '/tech/manual' => 'page_tech_manual',
        '/admin' => 'page_admin_dashboard',
        '/admin/technicians' => 'page_admin_technicians',
        '/admin/customers' => 'page_admin_customers',
        '/admin/bookings' => 'page_admin_bookings',
        '/admin/reports' => 'page_admin_reports',
        '/admin/settlements' => 'page_admin_settlements',
        '/admin/services' => 'page_admin_services',
        '/admin/areas' => 'page_admin_areas',
        '/admin/settings' => 'page_admin_settings',
        '/admin/log' => 'page_admin_log',
    ];
    if (isset($routes[$path])) {
        $routes[$path]();
        return;
    }
    if ($path === '/logout' && $post) page_logout();
    if ($path === '/location' && $post) action_set_location();

    // Pattern routes
    $patterns = [
        '#^/t/(\d+)$#' => fn($m) => page_tech_profile_public((int)$m[1]),
        '#^/book/(\d+)$#' => fn($m) => page_book((int)$m[1]),
        '#^/favorite/(\d+)$#' => fn($m) => $post ? action_favorite((int)$m[1]) : abort(404),
        '#^/booking/([A-Z0-9]{8})$#' => fn($m) => page_booking($m[1]),
        '#^/booking/([A-Z0-9]{8})/messages$#' => fn($m) => chat_endpoint($m[1]),
        '#^/tech/job/([A-Z0-9]{8})$#' => fn($m) => page_tech_job($m[1]),
        '#^/file/(\d+)$#' => fn($m) => serve_file((int)$m[1]),
        '#^/admin/technician/(\d+)$#' => fn($m) => page_admin_technician((int)$m[1]),
        '#^/admin/customer/(\d+)$#' => fn($m) => page_admin_customer((int)$m[1]),
        '#^/admin/booking/([A-Z0-9]{8})$#' => fn($m) => page_admin_booking($m[1]),
    ];
    foreach ($patterns as $re => $fn) {
        if (preg_match($re, $path, $m)) {
            $fn($m);
            return;
        }
    }
    abort(404);
}
