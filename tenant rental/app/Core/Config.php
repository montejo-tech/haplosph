<?php

declare(strict_types=1);

namespace App\Core;

/** Reads values from config/*.php using dot notation, for example Config::get('database.host'). */
final class Config
{
    /** @var array<string, array<mixed>> */
    private static array $loaded = [];

    public static function get(string $key, mixed $default = null): mixed
    {
        [$file, $path] = array_pad(explode('.', $key, 2), 2, null);

        if (!isset(self::$loaded[$file])) {
            $config = BASE_PATH.'/config/'.$file.'.php';
            self::$loaded[$file] = is_file($config) ? require $config : [];
        }

        if ($path === null) {
            return self::$loaded[$file];
        }

        $value = self::$loaded[$file];
        foreach (explode('.', $path) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }

        return $value;
    }
}
