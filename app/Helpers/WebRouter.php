<?php
declare(strict_types=1);

namespace App\Helpers;

use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\GuestMiddleware;
use App\Services\Session;

final class WebRouter
{
    public function __construct(
        private readonly Session $session,
        private readonly AuthMiddleware $auth,
        private readonly GuestMiddleware $guest,
        private readonly CsrfMiddleware $csrf,
    ) {
    }

    public function dispatch(array $routes, string $environment, bool $https): void
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $path = is_string($uri) ? rtrim($uri, '/') : null;
        $path = $path === '/index.php' || $path === '' ? '/' : $path;
        $route = $routes[$path] ?? null;

        if ($route === null || ($route['environment'] ?? $environment) !== $environment) {
            WebResponse::problem(404, 'Halaman tidak ditemukan.');
            return;
        }

        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $handler = $route['methods'][$method] ?? null;
        if ($handler === null) {
            header('Allow: ' . implode(', ', array_keys($route['methods'])));
            WebResponse::problem(405, 'Metode HTTP tidak diizinkan.');
            return;
        }

        if ($environment === 'production' && !$https) {
            WebResponse::problem(403, 'Gunakan HTTPS untuk membuka aplikasi.');
            return;
        }

        $access = $route['access'] ?? 'auth';
        $account = null;
        if ($access !== 'public' || !in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            $this->session->start();
        }
        if ($access !== 'public') {
            $account = $this->auth->account();
        }
        if (!in_array($access, ['public', 'guest', 'optional'], true) && !$this->auth->allows($account)) {
            return;
        }

        if (!$this->csrf->allows($method)) {
            if (isset($route['csrfFailure']) && !WebResponse::expectsJson()) {
                $route['csrfFailure']();
            } else {
                WebResponse::problem(403, CsrfMiddleware::MESSAGE);
            }
            return;
        }

        if ($access !== 'guest' || $this->guest->allows($account, $method)) {
            $handler($account);
        }
    }
}
