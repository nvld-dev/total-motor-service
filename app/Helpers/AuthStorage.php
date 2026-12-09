<?php
declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

final class AuthStorage
{
    public static function prepare(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Direktori autentikasi tidak tersedia.');
        }
    }
}
