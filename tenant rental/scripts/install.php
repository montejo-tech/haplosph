<?php

declare(strict_types=1);

// Creates the database if needed, applies pending migrations, and optionally loads demo data.
// Safe to run again: applied migrations are skipped and seed rows are inserted only once.
//
// Usage (from the project folder):
//   php scripts/install.php            apply migrations only
//   php scripts/install.php --seed     apply migrations and load development demo data

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script runs from the command line only.\n");
}

require dirname(__DIR__).'/app/bootstrap.php';

use App\Core\Config;
use App\Core\Installer;

$seed = in_array('--seed', $argv, true);

try {
    $database = (string) Config::get('database.database');
    Installer::createDatabase($database);
    echo "Database ready: {$database}\n";

    $applied = Installer::migrate();
    echo $applied === []
        ? "Migrations: nothing new to apply.\n"
        : 'Migrations applied: '.implode(', ', $applied)."\n";

    if ($seed) {
        Installer::seedDemo();
        echo "Demo data loaded. Demo password: ".Installer::DEMO_PASSWORD."\n";
        echo "Demo accounts are refused when APP_ENV is production.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Install failed: '.$e->getMessage()."\n");
    exit(1);
}

exit(0);
