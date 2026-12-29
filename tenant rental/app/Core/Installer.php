<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

/**
 * Creates the database, applies versioned SQL migrations once each, and loads demo data.
 * Never drops a database except a test database whose name ends in _test.
 */
final class Installer
{
    /** Shown to the developer after seeding. Demo accounts are refused in production. */
    public const DEMO_PASSWORD = 'DemoPass2026!';

    public static function serverConnection(): PDO
    {
        $config = Config::get('database');

        return new PDO(
            sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $config['host'], (int) $config['port']),
            $config['username'],
            $config['password'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ],
        );
    }

    public static function createDatabase(string $name): void
    {
        self::assertSafeName($name);
        self::serverConnection()->exec(
            "CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci",
        );
        Database::disconnect();
    }

    public static function recreateTestDatabase(string $name): void
    {
        if (!str_ends_with($name, '_test')) {
            throw new RuntimeException('Only a database whose name ends in _test can be recreated.');
        }
        self::assertSafeName($name);

        $server = self::serverConnection();
        $server->exec("DROP DATABASE IF EXISTS `{$name}`");
        $server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        Database::disconnect();
    }

    /** @return string[] Names of the migrations applied in this run. */
    public static function migrate(): array
    {
        Database::connection()->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                migration_name VARCHAR(190) NOT NULL,
                executed_at DATETIME NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_schema_migrations_name (migration_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        );

        $applied = array_column(Database::all('SELECT migration_name FROM schema_migrations'), 'migration_name');
        $ran = [];

        foreach (glob(BASE_PATH.'/database/migrations/*.sql') ?: [] as $file) {
            $name = basename($file);
            if (in_array($name, $applied, true)) {
                continue;
            }

            foreach (self::statements((string) file_get_contents($file)) as $statement) {
                Database::connection()->exec($statement);
            }
            Database::run('INSERT INTO schema_migrations (migration_name, executed_at) VALUES (?, ?)', [$name, date('Y-m-d H:i:s')]);
            $ran[] = $name;
        }

        return $ran;
    }

    public static function seedDemo(): void
    {
        if (Config::get('app.env') === 'production') {
            throw new RuntimeException('Demo data is not loaded when APP_ENV is production.');
        }

        $hash = password_hash(self::DEMO_PASSWORD, PASSWORD_DEFAULT);
        $sql = str_replace('{{DEMO_PASSWORD_HASH}}', $hash, (string) file_get_contents(BASE_PATH.'/database/seed.sql'));

        foreach (self::statements($sql) as $statement) {
            Database::connection()->exec($statement);
        }
    }

    /**
     * Splits a SQL file into single statements. Each statement must end with ";" followed by a line break,
     * and no statement may contain that sequence inside a string.
     *
     * @return string[]
     */
    public static function statements(string $sql): array
    {
        $statements = [];
        foreach (preg_split('/;[ \t]*\r?\n/', $sql) ?: [] as $part) {
            $clean = trim((string) preg_replace('/^\s*--.*$/m', '', $part));
            if ($clean !== '') {
                $statements[] = rtrim($clean, ';');
            }
        }

        return $statements;
    }

    private static function assertSafeName(string $name): void
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
            throw new RuntimeException('The database name may only contain letters, numbers and underscores.');
        }
    }
}
