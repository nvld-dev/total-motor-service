<?php
declare(strict_types=1);

namespace App\Helpers;

final class Rupiah
{
    private const MAX_WHOLE = 9999999999999;

    public static function wholeDecimal(mixed $value): ?string
    {
        if ((!is_string($value) && !is_int($value))
            || !preg_match('/\A0*([0-9]{1,13})(?:\.([0-9]{1,2}))?\z/', (string) $value, $matches)) {
            return null;
        }

        $amount = (int) $matches[1] + (int) (($matches[2][0] ?? '0') >= '5');
        return $amount <= self::MAX_WHOLE ? $amount . '.00' : null;
    }

    public static function formatDecimal(string $amount): string
    {
        [$whole, $fraction] = explode('.', $amount, 2);
        $grouped = preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', '.', $whole);
        return 'Rp' . $grouped . ($fraction === '00' ? '' : ',' . $fraction);
    }

    public static function wholeProductFits(string $unitPrice, int $quantity): bool
    {
        return (int) $unitPrice <= intdiv(self::MAX_WHOLE, $quantity);
    }

    public static function decimalProduct(string $unitPrice, int $quantity): ?string
    {
        [$whole, $fraction] = explode('.', $unitPrice, 2);
        $minor = (int) $whole * 100 + (int) $fraction;
        if ($minor > intdiv(self::MAX_WHOLE * 100 + 99, $quantity)) {
            return null;
        }
        $total = $minor * $quantity;
        return intdiv($total, 100) . '.' . sprintf('%02d', $total % 100);
    }

    /** Sum individually bounded DECIMAL(15,2) subtotals without limiting the displayed total to one column. */
    public static function sumSubtotals(array $amounts): string
    {
        $base = 1000000000000;
        $high = $low = 0;
        foreach ($amounts as $amount) {
            [$whole, $fraction] = explode('.', $amount, 2);
            $minor = (int) $whole * 100 + (int) $fraction;
            $low += $minor % $base;
            $high += intdiv($minor, $base) + intdiv($low, $base);
            $low %= $base;
        }
        $minorDigits = $high ? $high . sprintf('%012d', $low) : sprintf('%03d', $low);
        return substr($minorDigits, 0, -2) . '.' . substr($minorDigits, -2);
    }

    /** Add signed, fixed-scale decimals without converting the whole amount to a PHP integer. */
    public static function sumDecimals(string ...$amounts): string
    {
        $columns = [0, 0, 0];
        foreach ($amounts as $amount) {
            $sign = str_starts_with($amount, '-') ? -1 : 1;
            $digits = strrev(str_replace('.', '', ltrim($amount, '-')));
            foreach (str_split($digits) as $place => $digit) {
                $columns[$place] = ($columns[$place] ?? 0) + $sign * (int) $digit;
            }
        }

        [$digits, $carry] = self::decimalColumns($columns, 1);
        $negative = $carry < 0;
        if ($negative) {
            [$digits, $carry] = self::decimalColumns($columns, -1);
        }
        $minor = str_pad(ltrim($carry . strrev($digits), '0'), 3, '0', STR_PAD_LEFT);
        return ($negative ? '-' : '') . substr($minor, 0, -2) . '.' . substr($minor, -2);
    }

    private static function decimalColumns(array $columns, int $sign): array
    {
        $digits = '';
        $carry = 0;
        foreach ($columns as $column) {
            $value = $sign * $column + $carry;
            $digit = ($value % 10 + 10) % 10;
            $digits .= $digit;
            $carry = intdiv($value - $digit, 10);
        }
        return [$digits, $carry];
    }
}
