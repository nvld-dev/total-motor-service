<?php
declare(strict_types=1);

namespace App\Services;

final class Csrf
{
    public function __construct(private readonly Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get('csrf');
        if ($token === null) {
            $token = bin2hex(random_bytes(32));
            $this->session->put('csrf', $token);
        }
        return $token;
    }

    public function matches(#[\SensitiveParameter] mixed $candidate): bool
    {
        $token = $this->session->get('csrf');
        return is_string($token) && is_string($candidate) && hash_equals($token, $candidate);
    }
}
