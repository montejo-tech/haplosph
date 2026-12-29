<?php

declare(strict_types=1);

namespace App\Core;

/** Limits failed sign-ins per email address and per IP address inside a rolling window. */
final class LoginThrottle
{
    public static function blocked(string $email, string $ip): bool
    {
        $config = Config::get('auth.throttle');
        $since = date('Y-m-d H:i:s', time() - ((int) $config['decay_minutes'] * 60));

        $byEmail = (int) Database::value(
            'SELECT COUNT(*) FROM login_attempts WHERE email = ? AND is_successful = 0 AND attempted_at >= ?',
            [$email, $since],
        );
        $byIp = (int) Database::value(
            'SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND is_successful = 0 AND attempted_at >= ?',
            [$ip, $since],
        );

        return $byEmail >= (int) $config['max_attempts'] || $byIp >= (int) $config['max_ip_attempts'];
    }

    public static function record(string $email, string $ip, bool $successful): void
    {
        Database::run(
            'INSERT INTO login_attempts (email, ip_address, attempted_at, is_successful) VALUES (?, ?, ?, ?)',
            [$email, $ip, date('Y-m-d H:i:s'), $successful ? 1 : 0],
        );
    }
}
