<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User
{
    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT id, name, email, phone, avatar, status, is_demo, last_login_at FROM users WHERE id = ?',
            [$id],
        );
    }

    /** Includes the password hash, which is only used for sign-in. */
    public static function findByEmail(string $email): ?array
    {
        return Database::one(
            'SELECT id, name, email, password_hash, status, is_demo FROM users WHERE email = ?',
            [$email],
        );
    }

    /** The first active organization this user belongs to, or null. */
    public static function primaryOrganizationId(int $userId): ?int
    {
        $id = Database::value(
            'SELECT ou.organization_id
               FROM organization_users ou
               JOIN organizations o ON o.id = ou.organization_id
              WHERE ou.user_id = ? AND ou.status = ? AND o.status = ?
           ORDER BY ou.id
              LIMIT 1',
            [$userId, 'active', 'active'],
        );

        return ($id === false || $id === null) ? null : (int) $id;
    }

    public static function touchLogin(int $id): void
    {
        Database::run('UPDATE users SET last_login_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $id]);
    }

    public static function setPasswordHash(int $id, string $hash): void
    {
        Database::run('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?', [$hash, date('Y-m-d H:i:s'), $id]);
    }
}
