<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/** Entry point called by public/index.php: starts the session, checks CSRF, routes and sends the response. */
final class Application
{
    public static function run(): void
    {
        $request = Request::capture();

        try {
            Session::start();
            $router = new Router();
            require BASE_PATH.'/routes/web.php';

            if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
                && !Csrf::verify(self::submittedToken($request))) {
                $response = Response::abort(419);
            } else {
                $response = $router->dispatch($request);
            }
        } catch (Throwable $e) {
            Logger::error('Unhandled exception', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'location' => $e->getFile().':'.$e->getLine(),
            ]);

            $response = Config::get('app.debug')
                ? Response::html('<pre>'.e($e->getMessage()).'</pre>', 500)
                : Response::abort(500);
        }

        $response->send();
    }

    private static function submittedToken(Request $request): ?string
    {
        $token = $request->input('_token') ?? $request->header('x-csrf-token');

        return is_string($token) ? $token : null;
    }
}
