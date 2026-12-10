<?php
declare(strict_types=1);

namespace App\Models;

final class Inventory
{
    public const MAX_STOCK = 2147483647;
    public const TYPES = ['masuk' => 'Masuk', 'keluar' => 'Keluar', 'pengembalian' => 'Pengembalian'];
    public const SOURCES = [
        'stok_awal' => 'Stok Awal', 'pembelian' => 'Pembelian', 'transaksi' => 'Transaksi',
        'pengeluaran_manual' => 'Pengeluaran Manual', 'pengembalian' => 'Pengembalian',
    ];
    public const PAYMENTS = ['tunai' => 'Tunai', 'transfer' => 'Transfer'];
}
