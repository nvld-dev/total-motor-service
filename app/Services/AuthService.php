<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;

final class AuthService
{
    // A bcrypt hash with the PHP 8.3 default cost, used to verify unknown accounts at the same cost.
    private const DUMMY_HASH = '$2y$10$7Rlj4xFZgxatX9TVzcl/FOTuMDgQc820BWOJNtErBDQMRNJKRUh/i';

    public function __construct(
        private readonly UserRepository $users,
        private readonly LoginRateLimiter $limiter,
    ) {
    }

    public function attempt(string $username, #[\SensitiveParameter] string $password, string $address): ?int
    {
        return $this->limiter->authenticate($username, $address, function () use ($username, $password): ?int {
            $user = $this->users->credentials($username);
            $matches = password_verify($password, $user['password'] ?? self::DUMMY_HASH);
            return $matches && $user !== null && (int) $user['is_active'] === 1 ? (int) $user['id_user'] : null;
        });
    }
}
