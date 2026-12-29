<?php

declare(strict_types=1);

namespace App\Core;

/** CSRF protection: every POST, PUT, PATCH and DELETE must carry the session token. */
final class Csrf
{
    public static function token(): string
    {
        $token = Session::get('_csrf');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::put('_csrf', $token);
        }

        return $token;
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_token" value="'.e(self::token()).'">';
    }

    public static function verify(?string $token): bool
    {
        $expected = Session::get('_csrf');

        return is_string($expected) && $expected !== ''
            && is_string($token) && $token !== ''
            && hash_equals($expected, $token);
    }

    public static function rotate(): void
    {
        Session::forget('_csrf');
    }
}
