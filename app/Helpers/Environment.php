<?php
declare(strict_types=1);

namespace App\Helpers;

use RuntimeException;

final class Environment
{
    public static function get(string $name): ?string
    {
        $value = getenv($name);
        if ($value !== false) {
            return $value;
        }

        static $fileConfig;
        if ($fileConfig === null) {
            $file = dirname(__DIR__, 2) . '/.env';
            $fileConfig = is_file($file) ? @parse_ini_file($file, false, INI_SCANNER_RAW) : [];
        }
        if ($fileConfig === false) {
            throw new RuntimeException('Konfigurasi .env tidak dapat dibaca.');
        }

        $value = $fileConfig[$name] ?? null;
        if ($value !== null && !is_string($value)) {
            throw new RuntimeException('Nilai konfigurasi environment harus berupa teks.');
        }

        return $value;
    }
}
