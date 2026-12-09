<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\View;
use App\Helpers\WebResponse;
use App\Middleware\CsrfMiddleware;
use App\Services\AuthService;
use App\Services\Csrf;
use App\Services\LoginRateLimited;
use App\Services\Session;

final class AuthController
{
    private const INVALID = 'Username atau kata sandi salah.';

    public function __construct(
        private readonly string $appName,
        private readonly Session $session,
        private readonly AuthService $auth,
        private readonly Csrf $csrf,
    ) {
    }

    public function show(): void
    {
        $feedback = $this->session->pull('loginFeedback') ?? [];
        if ($this->session->pull('signInRequired')) {
            $feedback['alert'] ??= [
                'tone' => 'warning', 'title' => 'Sesi berakhir. Silakan masuk kembali.', 'urgent' => true,
            ];
        }
        $this->renderLogin($feedback);
    }

    public function csrfFailure(): void
    {
        $this->renderLogin([
            'alert' => ['tone' => 'danger', 'title' => CsrfMiddleware::MESSAGE, 'urgent' => true],
        ], 403);
    }

    public function login(): void
    {
        $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $errors = [];
        if ($username === '') {
            $errors['username'] = 'Masukkan username.';
        } elseif (!preg_match('/\A[a-zA-Z0-9_.-]{1,50}\z/', $username)) {
            $errors['username'] = 'Gunakan maksimal 50 huruf, angka, titik, garis bawah, atau tanda hubung.';
        }
        if ($password === '') {
            $errors['password'] = 'Masukkan kata sandi.';
        } elseif (strlen($password) > 72 || str_contains($password, "\0")) {
            $errors['password'] = 'Kata sandi tidak valid.';
        }

        $feedback = ['username' => substr($username, 0, 50), 'errors' => $errors];
        if ($errors !== []) {
            $this->loginFailed($feedback);
            return;
        }

        try {
            $id = $this->auth->attempt($username, $password, $_SERVER['REMOTE_ADDR'] ?? '');
        } catch (LoginRateLimited $error) {
            header('Retry-After: ' . $error->retryAfter);
            $feedback['alert'] = [
                'tone' => 'warning', 'title' => 'Terlalu banyak percobaan masuk.',
                'message' => 'Coba lagi dalam ' . (int) ceil($error->retryAfter / 60) . ' menit.',
                'urgent' => true,
            ];
            $this->renderLogin($feedback, 429);
            return;
        }

        if ($id === null) {
            $feedback['alert'] = ['tone' => 'danger', 'title' => self::INVALID, 'urgent' => true];
            $this->loginFailed($feedback);
            return;
        }

        $this->session->signIn($id);
        WebResponse::redirect('/dashboard', 303);
    }

    public function logout(): void
    {
        $this->session->destroy();
        WebResponse::redirect('/login', 303);
    }

    private function loginFailed(array $feedback): void
    {
        $this->session->put('loginFeedback', $feedback);
        WebResponse::redirect('/login', 303);
    }

    private function renderLogin(array $feedback, int $status = 200): void
    {
        http_response_code($status);
        View::render('layouts/base', [
            'title' => 'Masuk',
            'appName' => $this->appName,
            'layout' => 'pages/login',
            'script' => '/assets/js/login.js',
            'bodyData' => $feedback + ['appName' => $this->appName, 'token' => $this->csrf->token()],
        ]);
    }
}
