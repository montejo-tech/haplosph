<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Activity log. Records who did what to which record, with old and new values.
 * Passwords, tokens and similar fields are removed before they are stored.
 */
final class Audit
{
    /**
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     */
    public static function record(
        string $action,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?array $old = null,
        ?array $new = null,
        ?int $organizationId = null,
        ?int $userId = null,
    ): void {
        try {
            Database::run(
                'INSERT INTO activity_logs
                    (organization_id, user_id, action, subject_type, subject_id, old_values, new_values, ip_address, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $organizationId,
                    $userId,
                    $action,
                    $subjectType,
                    $subjectId,
                    self::encode($old),
                    self::encode($new),
                    $_SERVER['REMOTE_ADDR'] ?? null,
                    date('Y-m-d H:i:s'),
                ],
            );
        } catch (Throwable $e) {
            // A failed audit write is logged, but it must not block the user's action.
            Logger::error('Audit write failed', ['action' => $action, 'message' => $e->getMessage()]);
        }
    }

    /** @param array<string, mixed>|null $values */
    private static function encode(?array $values): ?string
    {
        if ($values === null) {
            return null;
        }

        $safe = array_filter(
            $values,
            static fn (string|int $key): bool => preg_match('/pass|token|secret|hash|card/i', (string) $key) !== 1,
            ARRAY_FILTER_USE_KEY,
        );

        return json_encode($safe, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
