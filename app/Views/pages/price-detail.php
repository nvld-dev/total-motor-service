<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;
use App\Services\PriceService;

$money = static fn (?string $amount): string => $amount === null ? 'Belum tersedia' : Rupiah::formatDecimal($amount);
$part = $record ?? $entry;
$details = ['Kode' => $part['kode_sparepart'], 'Nama Suku Cadang' => $part['nama_sparepart']];
if (isset($entry)) {
    $details += [
        'Jenis Perubahan' => PriceService::TYPES[$entry['jenis']],
        'Tanggal dan Waktu (WIB)' => $entry['tanggal'],
        'Harga Lama' => $money($entry['harga_lama']), 'Harga Baru' => $money($entry['harga_baru']),
        'Selisih Perubahan' => $money($entry['selisih']), 'Administrator' => $entry['administrator'],
        'Keterangan' => $entry['keterangan'] ?? '—',
    ];
} else {
    if (!$edit) {
        $details += ['Kategori' => $part['kategori'] ?? '—', 'Satuan' => $part['satuan']];
    }
    $details += [
        'Harga Beli Terbaru' => $money($part['biaya_tersedia']), 'Harga Jual Berlaku' => $money($part['harga_jual']),
        'Stok Saat Ini' => number_format((int) $part['stok'], 0, ',', '.') . ' ' . $part['satuan'],
        'Status' => $part['is_active'] ? 'Aktif' : 'Nonaktif',
    ];
    if (!$edit) {
        $details += ['Selisih Harga' => $money($part['selisih']),
            'Estimasi Margin' => $part['margin'] === null ? 'Belum tersedia' : str_replace('.', ',', $part['margin']) . '%'];
    }
}
?>
<div class="customer-detail price-detail">
    <dl class="customer-detail-values">
        <?php foreach ($details as $label => $value): ?>
            <div><dt><?= View::e($label) ?></dt><dd><?= View::e($value) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php if (isset($record) && !$edit): ?>
        <?php if ($part['selisih'] !== null && str_starts_with($part['selisih'], '-')): ?>
            <p class="price-warning">Harga jual berada di bawah harga beli terbaru.</p>
        <?php endif; ?>
        <p class="caption">Estimasi margin menggunakan harga beli terbaru per unit. HPP FIFO mengikuti modal batch yang terpakai.</p>
        <section>
            <h3>Perubahan Harga Terakhir</h3>
            <?php if ($part['lastChange'] === null): ?>
                <p class="caption">Belum ada riwayat perubahan harga.</p>
            <?php else: ?>
                <?php $change = $part['lastChange']; ?>
                <p><?= View::e(PriceService::TYPES[$change['jenis']] . ' · ' . $change['tanggal'] . ' WIB') ?></p>
                <p><?= View::e($money($change['harga_lama']) . ' → ' . $money($change['harga_baru'])) ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
