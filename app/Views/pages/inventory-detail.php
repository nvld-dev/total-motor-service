<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;
use App\Models\Inventory;

$number = static fn (int $value): string => number_format($value, 0, ',', '.') . ' ' . $record['satuan'];
$money = static fn (?string $value): string => $value === null ? '—' : Rupiah::formatDecimal($value);
$details = [
    'Kode' => $record['kode_sparepart'], 'Nama Suku Cadang' => $record['nama_sparepart'],
    'Tanggal dan Waktu (WIB)' => $batch ? $record['tanggal_masuk'] : $record['tanggal'],
    'Sumber Mutasi' => Inventory::SOURCES[$record['sumber_mutasi']],
] + ($batch ? [
    'Jumlah Awal' => $number((int) $record['jumlah_awal']),
    'Jumlah Tersisa' => $number((int) $record['jumlah_sisa']),
    'Modal per Unit' => $money($record['harga_modal']), 'Nilai Persediaan Tersisa' => $money($record['remaining_value']),
] : [
    'Jenis Mutasi' => Inventory::TYPES[$record['jenis']], 'Jumlah' => $number((int) $record['jumlah']),
    'Modal per Unit' => $money($record['harga_beli']), 'Nilai Penerimaan' => $money($record['receipt_value']),
    'Metode Pembayaran' => Inventory::PAYMENTS[$record['metode_pembayaran']] ?? '—',
    'Administrator' => $record['administrator'], 'Keterangan' => $record['keterangan'] ?? '—',
]);
?>
<div class="customer-detail sparepart-detail inventory-detail">
    <dl class="customer-detail-values">
        <?php foreach ($details as $label => $value): ?>
            <div><dt><?= View::e($label) ?></dt><dd><?= View::e($value) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php if ($batch || $record['id_batch'] !== null): ?>
        <?php View::render('components/button', [
            'label' => $batch ? 'Lihat Mutasi' : 'Lihat Batch',
            'variant' => 'secondary', 'icon' => 'eye',
            'controls' => ['inventory-detail-type' => $batch ? 'mutasi' : 'batch',
                'inventory-id' => $batch ? $record['id_persediaan'] : $record['id_batch']],
        ]); ?>
    <?php endif; ?>
</div>
