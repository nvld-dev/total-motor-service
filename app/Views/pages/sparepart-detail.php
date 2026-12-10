<?php
declare(strict_types=1);

use App\Helpers\View;
use App\Models\Sparepart;
?>
<div class="customer-detail sparepart-detail">
    <dl class="customer-detail-values">
        <?php foreach ([
            'Kode' => $part['kode_sparepart'], 'Nama Suku Cadang' => $part['nama_sparepart'],
            'Kategori' => $part['kategori'] ?? '—', 'Satuan' => $part['satuan'],
            'Harga Beli Terbaru' => $part['has_receipt'] ? Sparepart::latestCost($part) : 'Belum ada penerimaan stok tercatat',
            'Harga Jual Berlaku' => Sparepart::rupiah($part['harga_jual']),
            'Jumlah Stok' => number_format((int) $part['stok'], 0, ',', '.'),
        ] as $label => $value): ?>
            <div><dt><?= View::e($label) ?></dt><dd><?= View::e($value) ?></dd></div>
        <?php endforeach; ?>
        <div><dt>Kondisi Stok</dt><dd><?php View::render('components/badge', ['status' => Sparepart::stockCondition((int) $part['stok'])]); ?></dd></div>
        <div><dt>Status</dt><dd><?php View::render('components/badge', ['status' => $part['is_active'] ? 'aktif' : 'nonaktif']); ?></dd></div>
    </dl>
    <?php View::render('components/button', [
        'label' => 'Pengelolaan Harga', 'icon' => 'tags', 'variant' => 'secondary',
        'href' => '/pengelolaan-harga?q=' . rawurlencode($part['kode_sparepart']),
    ]); ?>
    <?php if (array_sum($part['history']) > 0): ?>
        <section>
            <h3>Ringkasan Riwayat</h3>
            <dl class="customer-detail-values">
                <?php foreach (['mutations' => 'Mutasi stok', 'batches' => 'Batch stok', 'prices' => 'Riwayat harga', 'items' => 'Item transaksi'] as $key => $label): ?>
                    <div><dt><?= View::e($label) ?></dt><dd><?= View::e(number_format((int) $part['history'][$key], 0, ',', '.')) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </section>
    <?php endif; ?>
    <?php if (!$part['can_delete']): ?>
        <?php View::render('components/alert', [
            'tone' => 'info', 'title' => 'Penghapusan tidak tersedia', 'message' => $part['delete_reason'],
        ]); ?>
    <?php endif; ?>
</div>
