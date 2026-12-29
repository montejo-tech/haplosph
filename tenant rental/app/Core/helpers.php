<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\Permission;

/** Read an environment value, converting "true", "false" and "null" to PHP values. */
function env(string $key, mixed $default = null): mixed
{
    $value = Env::get($key, $default);
    if (is_string($value)) {
        return match (strtolower($value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            default => $value,
        };
    }

    return $value;
}

/** Escape a value for HTML output. Every value shown in a view goes through this. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** The URL path of the folder that holds index.php, encoded for use in links. */
function base_url_path(): string
{
    $base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))), '/');

    return implode('/', array_map('rawurlencode', explode('/', $base)));
}

/** A link to an application page, for example url('/dashboard'). */
function url(string $path = '/'): string
{
    return base_url_path().'/'.ltrim($path, '/');
}

/** A link to a file in public/assets, for example asset('css/app.css'). */
function asset(string $path): string
{
    return url('assets/'.ltrim($path, '/'));
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return Csrf::field();
}

function app_name(): string
{
    return (string) Config::get('app.name', 'Tenant Rental Management System');
}

/** @return array{primary: string, accent: string} */
function brand(): array
{
    return Config::get('app.brand', ['primary' => '#1F5F4B', 'accent' => '#C8962E']);
}

function auth_user(): ?array
{
    return Auth::user();
}

function can(string $permission): bool
{
    return Auth::can($permission);
}

/** @return string[] */
function current_role_names(): array
{
    $user = Auth::user();
    $orgId = Auth::organizationId();

    return ($user !== null && $orgId !== null) ? Permission::roleNames((int) $user['id'], $orgId) : [];
}

function initials(string $name): string
{
    $letters = '';
    foreach (array_slice(preg_split('/\s+/', trim($name)) ?: [], 0, 2) as $part) {
        $letters .= mb_strtoupper(mb_substr($part, 0, 1));
    }

    return $letters !== '' ? $letters : '?';
}
