<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Services\Csrf;

final class CsrfMiddleware
{
    public const MESSAGE = 'Formulir tidak dapat diverifikasi. Muat ulang halaman dan coba lagi.';

    public function __construct(private readonly Csrf $csrf)
    {
    }

    public function allows(string $method): bool
    {
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }
        return $this->csrf->matches($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['_csrf'] ?? null);
    }
}
