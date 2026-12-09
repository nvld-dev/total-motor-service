<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class LoginRateLimited extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('Batas percobaan masuk tercapai.');
    }
}
