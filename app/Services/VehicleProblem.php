<?php
declare(strict_types=1);

namespace App\Services;

final class VehicleProblem extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
