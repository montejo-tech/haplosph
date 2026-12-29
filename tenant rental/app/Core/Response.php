<?php

declare(strict_types=1);

namespace App\Core;

/** An HTTP response. Security headers are added to every page sent. */
final class Response
{
    /** @var array<string, string> */
    private array $headers;

    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        array $headers = [],
    ) {
        $this->headers = $headers + ['Content-Type' => 'text/html; charset=utf-8'];
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status);
    }

    public static function redirect(string $location, int $status = 302): self
    {
        return new self('', $status, ['Location' => $location, 'Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'],
        );
    }

    /** A standard error page for the given HTTP status. */
    public static function abort(int $status): self
    {
        return View::render('errors/error', [
            'title' => (string) $status,
            'status' => $status,
            'message' => self::messageFor($status),
        ], 'layouts/guest', $status);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function send(): void
    {
        if (headers_sent()) {
            echo $this->body;

            return;
        }

        http_response_code($this->status);
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
        header('Cache-Control: no-store, private');
        foreach ($this->headers as $name => $value) {
            header($name.': '.$value);
        }
        echo $this->body;
    }

    private static function messageFor(int $status): string
    {
        return match ($status) {
            403 => 'You do not have permission to open this page. Ask an administrator if you need access.',
            404 => 'We could not find the page you asked for.',
            405 => 'This action is not allowed here.',
            419 => 'Your form has expired. Go back, refresh the page and try again.',
            429 => 'Too many requests. Wait a few minutes and try again.',
            default => 'Something went wrong. Please try again. If it keeps happening, contact your administrator.',
        };
    }
}
