<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Auth;
use RuntimeException;

/** Route guards. Each returns a Response to stop the request, or null to let it continue. */
final class Middleware
{
    public static function handle(string $spec, Request $request): ?Response
    {
        [$name, $argument] = array_pad(explode(':', $spec, 2), 2, null);

        return match ($name) {
            'auth' => Auth::check() ? null : self::unauthenticated($request),
            'can' => Auth::can((string) $argument) ? null : Response::abort(403),
            default => throw new RuntimeException("Unknown middleware [{$name}]."),
        };
    }

    private static function unauthenticated(Request $request): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['error' => 'Unauthenticated.'], 401);
        }

        Session::flash('warning', 'Please sign in to continue.');

        return Response::redirect(url('/login'));
    }
}
