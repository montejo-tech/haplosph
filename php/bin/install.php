<?php
// Creates the database, all tables and the starter data (services, areas, settings).
// Usage: php php/bin/install.php
// Safe to re-run: uses CREATE TABLE IF NOT EXISTS and INSERT IGNORE. Never creates user accounts.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit("Run this from the command line.\n");

$cfg = require __DIR__ . '/../config/local.php';
$c = $cfg['db'];
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if (!preg_match('/^[a-zA-Z0-9_]+$/', $c['name'])) exit("Bad database name.\n");
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$c['name']}`");

foreach (['schema.sql', 'seed.sql'] as $file) {
    $sql = file_get_contents(__DIR__ . '/../database/' . $file);
    // Strip comments, then run statement by statement.
    $sql = preg_replace('/--[^\n]*\n/', "\n", $sql);
    foreach (array_filter(array_map('trim', preg_split('/;\r?\n/', $sql))) as $stmt) {
        $pdo->exec($stmt);
    }
    echo "Loaded $file\n";
}

foreach (['storage', 'storage/uploads'] as $d) {
    $dir = __DIR__ . '/../' . $d;
    if (!is_dir($dir)) mkdir($dir, 0775, true);
}
echo "Done. Start the site and open /setup to create the first admin.\n";
