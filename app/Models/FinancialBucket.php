<?php
declare(strict_types=1);

namespace App\Models;

enum FinancialBucket: string
{
    case Day = 'harian';
    case Month = 'bulanan';

    public function sqlDate(string $column): string
    {
        return match ($this) {
            self::Day => "DATE($column)",
            self::Month => "DATE_FORMAT($column, '%Y-%m-01')",
        };
    }
}
