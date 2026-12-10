<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;
use App\Models\Inventory;

$number = static fn (int $value): string => number_format($value, 0, ',', '.') . ' ' . $record['satuan'];
$money = static fn (?string $value): string => $value === null ? '—' : Rupiah::formatDecimal($value);
$allocations = $record['allocations'];
$allocationMovement = !$batch && $record['jenis'] !== 'masuk';
$details = [
    'Kode' => $record['kode_sparepart'], 'Nama Suku Cadang' => $record['nama_sparepart'],
    'Harga Jual Berlaku' => $money($record['harga_jual']),
    'Tanggal dan Waktu (WIB)' => $batch ? $record['tanggal_masuk'] : $record['tanggal'],
    'Sumber Mutasi' => Inventory::SOURCES[$record['sumber_mutasi']],
] + ($batch ? [
    'Jumlah Awal' => $number((int) $record['jumlah_awal']),
    'Jumlah Tersisa' => $number((int) $record['jumlah_sisa']),
    'Modal per Unit' => $money($record['harga_modal']), 'Nilai Persediaan Tersisa' => $money($record['remaining_value']),
] : ([
    'Jenis Mutasi' => Inventory::TYPES[$record['jenis']],
    ($record['jenis'] === 'keluar' ? 'Jumlah Keluar' : 'Jumlah') => $number((int) $record['jumlah']),
] + ($allocationMovement ? [
    ($record['jenis'] === 'keluar' ? 'Total Biaya FIFO' : 'Nilai Pengembalian') => $allocations === [] ? '—'
        : $money(Rupiah::sumSubtotals(array_column($allocations, 'subtotal_hpp'))),
] : [
    'Modal per Unit' => $money($record['harga_beli']), 'Nilai Penerimaan' => $money($record['receipt_value']),
    'Metode Pembayaran' => Inventory::PAYMENTS[$record['metode_pembayaran']] ?? '—',
]) + [
    'Administrator' => $record['administrator'], 'Keterangan' => $record['keterangan'] ?? '—',
]));
?>
<div class="customer-detail sparepart-detail inventory-detail">
    <dl class="customer-detail-values">
        <?php foreach ($details as $label => $value): ?>
            <div><dt><?= View::e($label) ?></dt><dd><?= View::e($value) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php View::render('components/button', [
        'label' => 'Pengelolaan Harga', 'icon' => 'tags', 'variant' => 'secondary',
        'href' => '/pengelolaan-harga?q=' . rawurlencode($record['kode_sparepart']),
    ]); ?>
    <?php if ($batch || $record['id_batch'] !== null): ?>
        <?php View::render('components/button', [
            'label' => $batch ? 'Lihat Mutasi' : 'Lihat Batch',
            'variant' => 'secondary', 'icon' => 'eye',
            'controls' => ['inventory-detail-type' => $batch ? 'mutasi' : 'batch',
                'inventory-id' => $batch ? $record['id_persediaan'] : $record['id_batch']],
        ]); ?>
    <?php endif; ?>
    <?php if ($batch || $allocationMovement): ?>
        <section class="inventory-allocation-history">
            <h3><?= $batch ? 'Riwayat Alokasi dan Pengembalian' : 'Rincian Batch' ?></h3>
            <?php if ($allocations === []): ?>
                <p class="caption">Belum ada alokasi untuk <?= $batch ? 'batch' : 'mutasi' ?> ini.</p>
            <?php else: ?>
                <ul>
                    <?php foreach ($allocations as $line): ?>
                        <li>
                            <p><strong><?= $batch ? View::e(Inventory::TYPES[$line['jenis']] . ' · ' . $line['tanggal'])
                                : View::e('Batch #' . $line['id_batch'] . ' · ' . $line['tanggal_masuk']) ?></strong></p>
                            <?php if ($batch): ?><p class="caption"><?= View::e(Inventory::SOURCES[$line['sumber_mutasi']]) ?></p><?php endif; ?>
                            <p><?= View::e($number((int) $line['jumlah']) . ' × ' . $money($line['harga_modal']) . ' = ' . $money($line['subtotal_hpp'])) ?></p>
                            <?php View::render('components/button', [
                                'label' => $batch ? 'Lihat Mutasi' : 'Lihat Batch', 'variant' => 'ghost', 'icon' => 'eye',
                                'controls' => ['inventory-detail-type' => $batch ? 'mutasi' : 'batch',
                                    'inventory-id' => $batch ? $line['id_persediaan'] : $line['id_batch']],
                            ]); ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
