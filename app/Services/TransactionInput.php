<?php
declare(strict_types=1);

namespace App\Services;

final class TransactionInput
{
    public static function positiveInt(mixed $value, string $field): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A[0-9]{1,10}\z/', (string) $value)
            || (int) $value < 1 || (int) $value > 2147483647) {
            throw self::invalid($field, 'Masukkan bilangan bulat positif yang valid.');
        }
        return (int) $value;
    }

    public static function choice(mixed $value, array $choices, string $field): string
    {
        if (!in_array($value, $choices, true)) {
            throw self::invalid($field, 'Pilihan tidak valid.');
        }
        return $value;
    }

    public static function fingerprint(mixed $value, string $field): string
    {
        if (!is_string($value) || !preg_match('/\A[0-9a-f]{64}\z/', $value)) {
            throw self::invalid($field, 'Gunakan sidik data yang diterbitkan server.');
        }
        return $value;
    }

    public static function entries(mixed $value, string $field): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === []) {
            throw self::invalid($field, 'Isi minimal satu baris.');
        }
        foreach ($value as $entry) {
            if (!is_array($entry) || array_is_list($entry)) {
                throw self::invalid($field, 'Setiap baris harus berupa objek.');
            }
        }
        return $value;
    }

    public static function text(mixed $value, string $field, int $length, bool $required = false): string
    {
        if (!is_string($value) || !preg_match('/\A.{0,' . $length . '}\z/us', trim($value)) || ($required && trim($value) === '')) {
            throw self::invalid($field, "Isi teks yang valid dengan maksimal {$length} karakter.");
        }
        return trim($value);
    }

    public static function date(mixed $value, string $field): string
    {
        if (!is_string($value) || !preg_match('/\A([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})\z/', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw self::invalid($field, 'Gunakan tanggal valid dengan format YYYY-MM-DD.');
        }
        return $value;
    }

    public static function invalid(string $field, string $message): TransactionProblem
    {
        return new TransactionProblem(422, 'Periksa data transaksi.', [$field => $message]);
    }
}
