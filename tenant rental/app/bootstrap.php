<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = BASE_PATH.'/app/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_PATH.'/app/Core/helpers.php';

use App\Core\Config;
use App\Core\Env;
use App\Core\Logger;

Env::load(BASE_PATH.'/.env');
date_default_timezone_set((string) Config::get('app.timezone', 'Asia/Manila'));

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Turn PHP warnings and errors into exceptions so they are logged and handled in one place.
// Deprecations and notices are logged only.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    if (in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED, E_NOTICE, E_USER_NOTICE], true)) {
        Logger::warning('PHP notice', ['message' => $message, 'file' => $file.':'.$line]);

        return true;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
