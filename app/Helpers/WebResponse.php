<?php
declare(strict_types=1);

namespace App\Helpers;

final class WebResponse
{
    public static function redirect(string $path, int $status = 302): void
    {
        header('Location: ' . $path, true, $status);
    }

    public static function problem(int $status, string $message): void
    {
        http_response_code($status);
        if (self::expectsJson()) {
            self::json(['message' => $message], $status);
            return;
        }
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>',
            View::e($status), '</title><p>', View::e($message), '</p><p><a href="/">Kembali ke beranda</a></p></html>';
    }

    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($data, JSON_THROW_ON_ERROR);
    }

    public static function expectsJson(): bool
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        $accept = strtolower($_SERVER['HTTP_ACCEPT'] ?? '');
        return $type === 'application/json' || str_contains($accept, 'application/json');
    }
}
