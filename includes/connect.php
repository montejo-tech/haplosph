<?php
// Reads config/local.php, connects to the database and has the short database functions.

// The folder where uploaded photos are saved.
const UPLOAD_DIR = __DIR__ . '/../uploads';

// One value from config/local.php. Example: config('app_name')
function config(?string $key = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/../config/local.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('Missing config/local.php. Copy config/example.php to config/local.php and fill it in.');
        }
        $cfg = require $file;
    }
    return $key === null ? $cfg : ($cfg[$key] ?? null);
}

// The database connection. It is opened once and reused.
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config('db');
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
    }
    return $pdo;
}

// Runs any query. Always use ? for values so nobody can inject SQL.
// Example: run_query('DELETE FROM favorites WHERE user_id = ?', [$user_id]);
function run_query(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

// Gets one row, or null if there is none.
function get_one(string $sql, array $params = []): ?array
{
    $r = run_query($sql, $params)->fetch();
    return $r === false ? null : $r;
}

// Gets a list of rows.
function get_all(string $sql, array $params = []): array
{
    return run_query($sql, $params)->fetchAll();
}

// Gets a single value, such as a COUNT(*).
function get_value(string $sql, array $params = [])
{
    $v = run_query($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

// One value from the settings table (Admin > Settings).
function setting(string $name, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (get_all('SELECT name, value FROM settings') as $r) {
            $cache[$r['name']] = $r['value'];
        }
    }
    return $cache[$name] ?? $default;
}
