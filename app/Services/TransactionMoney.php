<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Rupiah;

final class TransactionMoney
{
    private const MAX_MINOR = 999999999999999;

    public static function amount(mixed $value, string $field): string
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A([0-9]{1,13})(?:\.([0-9]{1,2}))?\z/', (string) $value, $parts)) {
            throw TransactionInput::invalid($field, 'Gunakan nilai nonnegatif, maksimal 13 digit dan dua angka desimal.');
        }
        return (int) $parts[1] . '.' . str_pad($parts[2] ?? '', 2, '0');
    }

    public static function line(string $price, int $quantity): string
    {
        return Rupiah::decimalProduct($price, $quantity)
            ?? throw TransactionInput::invalid('items', 'Subtotal item melebihi kapasitas penyimpanan.');
    }

    public static function discount(mixed $type, mixed $value): array
    {
        if ($type !== null) {
            $type = TransactionInput::choice($type, ['nominal', 'persen'], 'tipe_diskon');
        }
        $value = self::amount($value ?? 0, 'nilai_diskon');
        if (($type === null && $value !== '0.00') || ($type === 'persen' && self::minor($value) > 10000)) {
            throw TransactionInput::invalid('nilai_diskon', 'Isi jenis diskon yang sesuai dan gunakan persentase 0 sampai 100.');
        }
        return ['tipe_diskon' => $type, 'nilai_diskon' => $value];
    }

    public static function totals(array $details, array $discount): array
    {
        $subtotal = 0;
        foreach ($details as $detail) {
            $line = self::minor($detail['subtotal']);
            if ($line > self::MAX_MINOR - $subtotal) {
                throw TransactionInput::invalid('items', 'Subtotal transaksi melebihi kapasitas penyimpanan.');
            }
            $subtotal += $line;
        }
        $value = self::minor($discount['nilai_diskon']);
        $whole = match ($discount['tipe_diskon']) {
            'nominal' => intdiv($value + 50, 100),
            'persen' => intdiv($subtotal, 1000000) * $value
                + intdiv(($subtotal % 1000000) * $value + 500000, 1000000),
            default => 0,
        };
        $deduction = $whole * 100;
        if (($discount['tipe_diskon'] === 'nominal' && $value > $subtotal) || $deduction > $subtotal) {
            throw TransactionInput::invalid('nilai_diskon', 'Diskon setelah pembulatan dan nilai nominal harus berada dalam subtotal.');
        }
        return ['tipe_diskon' => $discount['tipe_diskon'], 'nilai_diskon' => $discount['nilai_diskon'],
            'subtotal' => self::decimal($subtotal), 'diskon' => self::decimal($deduction), 'total' => self::decimal($subtotal - $deduction)];
    }

    public static function verifyBill(array $header, array $details): void
    {
        if ($details === []) {
            throw new TransactionProblem(409, 'Transaksi harus memiliki minimal satu item.');
        }
        foreach ($details as $line) {
            if (($header['jenis'] === 'retail' && $line['tipe'] !== 'sparepart')
                || self::line($line['harga'], $line['qty']) !== $line['subtotal']) {
                throw new TransactionProblem(409, 'Detail tersimpan tidak konsisten dengan transaksi.');
            }
        }
        $totals = self::totals($details, $header);
        foreach (['subtotal', 'diskon', 'total'] as $field) {
            if ($totals[$field] !== $header[$field]) {
                throw new TransactionProblem(409, 'Rincian tagihan tersimpan tidak konsisten.');
            }
        }
    }

    public static function minor(string $amount): int
    {
        [$whole, $fraction] = explode('.', $amount, 2);
        return (int) $whole * 100 + (int) $fraction;
    }

    public static function decimal(int $amount): string
    {
        return sprintf('%d.%02d', intdiv($amount, 100), $amount % 100);
    }
}
