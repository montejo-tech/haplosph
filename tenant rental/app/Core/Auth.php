<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\User;

/**
 * Sign-in, sign-out and the current user.
 * The signed-in user is bound to one organization; every permission check uses that organization.
 */
final class Auth
{
    /** @var array<string, mixed>|null */
    private static ?array $user = null;
    private static ?string $dummyHash = null;

    /** Returns 'ok' or a reason: invalid, throttled, disabled, demo_blocked, no_organization. */
    public static function attempt(string $email, string $password, string $ip): string
    {
        $email = strtolower(trim($email));

        if (LoginThrottle::blocked($email, $ip)) {
            return 'throttled';
        }

        $user = User::findByEmail($email);
        // Verify against a dummy hash when the email is unknown, so response time does not reveal which emails exist.
        $valid = password_verify($password, $user['password_hash'] ?? self::dummyHash());

        if ($user === null || !$valid) {
            LoginThrottle::record($email, $ip, false);
            $userId = $user !== null ? (int) $user['id'] : null;
            Audit::record('auth.login_failed', 'users', $userId, null, null, null, $userId);

            return 'invalid';
        }

        $userId = (int) $user['id'];
        if ($user['status'] !== 'active') {
            LoginThrottle::record($email, $ip, false);

            return 'disabled';
        }
        if ((int) $user['is_demo'] === 1 && Config::get('app.env') === 'production') {
            return 'demo_blocked';
        }

        $orgId = User::primaryOrganizationId($userId);
        if ($orgId === null) {
            return 'no_organization';
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            User::setPasswordHash($userId, password_hash($password, PASSWORD_DEFAULT));
        }

        LoginThrottle::record($email, $ip, true);
        Session::regenerate();
        Csrf::rotate();
        Session::put('auth.user_id', $userId);
        Session::put('auth.organization_id', $orgId);
        self::$user = null;
        User::touchLogin($userId);
        Audit::record('auth.login', 'users', $userId, null, null, $orgId, $userId);

        return 'ok';
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** @return array<string, mixed>|null */
    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }

        $id = Session::get('auth.user_id');
        if (!is_int($id) || Session::get('auth.organization_id') === null) {
            return null;
        }

        $user = User::find($id);
        if ($user === null || $user['status'] !== 'active') {
            Session::forget('auth.user_id');
            Session::forget('auth.organization_id');

            return null;
        }

        return self::$user = $user;
    }

    public static function organizationId(): ?int
    {
        $orgId = Session::get('auth.organization_id');

        return is_int($orgId) ? $orgId : null;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        $orgId = self::organizationId();

        return $user !== null && $orgId !== null && Permission::has((int) $user['id'], $orgId, $permission);
    }

    public static function logout(): void
    {
        $user = self::user();
        if ($user !== null) {
            Audit::record('auth.logout', 'users', (int) $user['id'], null, null, self::organizationId(), (int) $user['id']);
        }

        self::$user = null;
        Session::destroy();
        Session::start();
    }

    /** Clears the per-request cache (used by tests). */
    public static function reset(): void
    {
        self::$user = null;
    }

    private static function dummyHash(): string
    {
        return self::$dummyHash ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    }
}
