<?php

declare(strict_types=1);

namespace App\Core;

/** Writes one JSON line per event to storage/logs. Secrets are redacted before writing. */
final class Logger
{
    /** @param array<string, mixed> $context */
    public static function info(string $message, array $context = []): void
    {
        self::write('info', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::write('warning', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::write('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private static function write(string $level, string $message, array $context): void
    {
        $dir = BASE_PATH.'/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        foreach ($context as $key => $value) {
            if (preg_match('/pass|token|secret|key|hash/i', (string) $key)) {
                $context[$key] = '[redacted]';
            }
        }

        $line = json_encode([
            'time' => date('c'),
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        @file_put_contents($dir.'/app-'.date('Y-m-d').'.log', $line."\n", FILE_APPEND | LOCK_EX);
    }
}
