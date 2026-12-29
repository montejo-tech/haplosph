<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Organization
{
    public static function find(int $id): ?array
    {
        return Database::one(
            'SELECT id, name, slug, email, phone, address, currency, timezone, status FROM organizations WHERE id = ?',
            [$id],
        );
    }

    public static function memberCount(int $id): int
    {
        return (int) Database::value(
            'SELECT COUNT(*) FROM organization_users WHERE organization_id = ? AND status = ?',
            [$id, 'active'],
        );
    }

    public static function roleCount(int $id): int
    {
        return (int) Database::value(
            'SELECT COUNT(*) FROM roles WHERE organization_id = ? AND status = ?',
            [$id, 'active'],
        );
    }
}
