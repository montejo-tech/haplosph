<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'Tenant Rental Management System'),
    'version' => '0.1.0',
    'env' => (string) env('APP_ENV', 'local'),
    'debug' => (bool) env('APP_DEBUG', false),
    'timezone' => (string) env('APP_TIMEZONE', 'Asia/Manila'),

    // White-label defaults. Administrators will change these from System Settings in a later phase.
    'brand' => [
        'primary' => '#1F5F4B',
        'accent' => '#C8962E',
    ],
];
