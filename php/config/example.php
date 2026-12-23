<?php
// Copy this file to config/local.php and fill in your own values. local.php is never committed.
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'hagodph_booking',
        'user' => 'root',
        'pass' => '',
    ],
    'app_name' => 'HaplosPH',
    'base_url' => 'http://127.0.0.1:8090',
    'timezone' => 'Asia/Manila',
    'debug' => true, // set false on the live server
    'setup_key' => '', // live server only: long random text; create the first admin at /setup?key=...
];
