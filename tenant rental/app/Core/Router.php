<?php

declare(strict_types=1);

namespace App\Core;

use Closure;

/**
 * Maps method and path to a controller action. Paths may contain {name} placeholders.
 * Middleware is listed per route, for example ['auth', 'can:dashboard.view'].
 */
final class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: mixed, middleware: array<int, string>}> */
    private array $routes = [];

    /** @param array<int, string> $middleware */
    public function get(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('GET', $path, $handler, $middleware);
    }

    /** @param array<int, string> $middleware */
    public function post(string $path, mixed $handler, array $middleware = []): void
    {
        $this->add('POST', $path, $handler, $middleware);
    }

    /** @param array<int, string> $middleware */
    private function add(string $method, string $path, mixed $handler, array $middleware): void
    {
        $regex = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $path);
        $this->routes[] = [
            'method' => $method,
            'pattern' => '#^'.$regex.'$#',
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (preg_match($route['pattern'], $request->path(), $matches) !== 1) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $request->method()) {
                continue;
            }

            foreach ($route['middleware'] as $spec) {
                $blocked = Middleware::handle($spec, $request);
                if ($blocked !== null) {
                    return $blocked;
                }
            }

            $params = array_values(array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY));
            $result = $this->invoke($route['handler'], $request, $params);

            return $result instanceof Response ? $result : Response::html((string) $result);
        }

        return Response::abort($pathMatched ? 405 : 404);
    }

    /** @param array<int, string> $params */
    private function invoke(mixed $handler, Request $request, array $params): mixed
    {
        if ($handler instanceof Closure) {
            return $handler($request, ...$params);
        }

        [$class, $method] = $handler;

        return (new $class())->{$method}($request, ...$params);
    }
}
