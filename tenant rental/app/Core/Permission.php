<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Permissions a user holds inside one organization, through their roles.
 * Roles from another organization never count: both joins check the organization.
 */
final class Permission
{
    /** @var array<string, string[]> */
    private static array $cache = [];

    /** @return string[] Permission keys, sorted. */
    public static function keys(int $userId, int $orgId): array
    {
        $cacheKey = $userId.':'.$orgId;
        if (!isset(self::$cache[$cacheKey])) {
            $rows = Database::all(
                'SELECT DISTINCT p.permission_key
                   FROM user_roles ur
                   JOIN roles r ON r.id = ur.role_id AND r.organization_id = ur.organization_id AND r.status = ?
                   JOIN role_permissions rp ON rp.role_id = r.id
                   JOIN permissions p ON p.id = rp.permission_id
                  WHERE ur.user_id = ? AND ur.organization_id = ?
               ORDER BY p.permission_key',
                ['active', $userId, $orgId],
            );
            self::$cache[$cacheKey] = array_column($rows, 'permission_key');
        }

        return self::$cache[$cacheKey];
    }

    public static function has(int $userId, int $orgId, string $permission): bool
    {
        return in_array($permission, self::keys($userId, $orgId), true);
    }

    /** @return string[] */
    public static function roleNames(int $userId, int $orgId): array
    {
        $rows = Database::all(
            'SELECT r.name
               FROM user_roles ur
               JOIN roles r ON r.id = ur.role_id AND r.organization_id = ur.organization_id
              WHERE ur.user_id = ? AND ur.organization_id = ? AND r.status = ?
           ORDER BY r.name',
            [$userId, $orgId, 'active'],
        );

        return array_column($rows, 'name');
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
