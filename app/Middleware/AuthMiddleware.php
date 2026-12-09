<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\WebResponse;
use App\Repositories\UserRepository;
use App\Services\Session;

final class AuthMiddleware
{
    public function __construct(
        private readonly Session $session,
        private readonly UserRepository $users,
    ) {
    }

    public function account(): ?array
    {
        $id = $this->session->userId();
        if ($id === null) {
            return null;
        }
        $account = $this->users->activeAccount($id);
        if ($account === null) {
            $this->session->requireSignIn();
        }
        return $account;
    }

    public function allows(?array $account): bool
    {
        if ($account !== null) {
            return true;
        }
        if (WebResponse::expectsJson()) {
            WebResponse::problem(401, 'Silakan masuk untuk melanjutkan.');
        } else {
            WebResponse::redirect('/login');
        }
        return false;
    }
}
