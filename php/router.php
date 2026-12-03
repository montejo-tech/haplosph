<?php
// PHP's built-in dev server: php -S 127.0.0.1:8090 -t php/public php/router.php
// Serves files in public/assets directly; sends everything else to index.php.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = realpath(__DIR__ . '/public' . $path);
$assets = realpath(__DIR__ . '/public/assets');
if (is_string($path) && str_starts_with($path, '/assets/') && $file && $assets && str_starts_with($file, $assets . DIRECTORY_SEPARATOR) && is_file($file)) {
    return false;
}
require __DIR__ . '/public/index.php';
