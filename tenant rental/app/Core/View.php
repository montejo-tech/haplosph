<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

/** Renders PHP templates from app/Views inside a layout. */
final class View
{
    /** @param array<string, mixed> $data */
    public static function render(string $view, array $data = [], string $layout = 'layouts/app', int $status = 200): Response
    {
        $content = self::capture($view, $data);
        $html = $layout === ''
            ? $content
            : self::capture($layout, $data + ['content' => $content]);

        return Response::html($html, $status);
    }

    /** Returns the output of one template (used for layouts and partials). @param array<string, mixed> $data */
    public static function capture(string $view, array $data = []): string
    {
        $file = BASE_PATH.'/app/Views/'.$view.'.php';
        if (!is_file($file)) {
            throw new RuntimeException("View not found: {$view}");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return (string) ob_get_clean();
    }
}
