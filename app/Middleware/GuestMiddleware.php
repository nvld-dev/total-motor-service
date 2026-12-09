<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Helpers\WebResponse;

final class GuestMiddleware
{
    public function allows(?array $account, string $method): bool
    {
        if ($account === null) {
            return true;
        }
        WebResponse::redirect('/dashboard', $method === 'POST' ? 303 : 302);
        return false;
    }
}
