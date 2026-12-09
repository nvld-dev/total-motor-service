<?php
declare(strict_types=1);

namespace App\Models;

final class LicensePlate
{
    private const WHITESPACE = '/[\p{Z}\x09-\x0D\x{0085}]+/u';
    private const COMMON_FORMAT = '/\A(?!C[CD] ?[0-9])([A-Z]{1,2}) ?([0-9]{1,4})(?: ?([A-Z]{1,3}))?\z/';
    public const MAX_LENGTH = 15;

    public static function format(string $value): string
    {
        $normalized = mb_strtoupper(trim(preg_replace(self::WHITESPACE, ' ', $value) ?? '', ' '), 'UTF-8');
        if (preg_match(self::COMMON_FORMAT, $normalized, $parts)) {
            return $parts[1] . ' ' . $parts[2] . (isset($parts[3]) ? ' ' . $parts[3] : '');
        }
        return $normalized;
    }

    public static function canonical(string $value): string
    {
        return mb_strtoupper(preg_replace(self::WHITESPACE, '', $value) ?? '', 'UTF-8');
    }

    public static function isValid(string $formatted): bool
    {
        return $formatted !== '' && mb_strlen($formatted, 'UTF-8') <= self::MAX_LENGTH
            && preg_match('/\p{C}/u', $formatted) === 0;
    }
}
