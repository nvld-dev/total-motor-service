<?php
declare(strict_types=1);

namespace App\Models;

final class Sparepart
{
    public const LOW_STOCK_MAX = 5;

    public static function normalizeCode(string $value): string
    {
        return mb_strtoupper(preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value) ?? '');
    }

    public static function stockCondition(int $stock): string
    {
        return match (true) {
            $stock === 0 => 'habis',
            $stock <= self::LOW_STOCK_MAX => 'menipis',
            default => 'tersedia',
        };
    }

    public static function latestCost(array $part): string
    {
        return $part['has_receipt'] ? self::rupiah($part['harga_beli']) : 'Belum tersedia';
    }

    public static function rupiah(string $amount): string
    {
        $parts = explode('.', $amount, 2);
        $rounded = (int) $parts[0] + (int) (($parts[1][0] ?? '0') >= '5');
        return 'Rp' . (preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', '.', (string) $rounded) ?? $rounded);
    }
}
