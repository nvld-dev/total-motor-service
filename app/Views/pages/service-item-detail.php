<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;
?>
<div class="customer-detail service-item-detail">
    <dl class="customer-detail-values">
        <div><dt>Nama Jasa Servis</dt><dd><?= View::e($item['nama_jasa']) ?></dd></div>
        <div><dt>Harga Berlaku</dt><dd><?= View::e(Rupiah::formatDecimal($item['harga'])) ?></dd></div>
        <div><dt>Status</dt><dd><?php View::render('components/badge', ['status' => $item['is_active'] ? 'aktif' : 'nonaktif']); ?></dd></div>
        <div><dt>Jumlah Transaksi</dt><dd><?= View::e(number_format($item['transactions'], 0, ',', '.')) ?></dd></div>
    </dl>
    <?php if (!$item['can_delete']): ?>
        <?php View::render('components/alert', [
            'tone' => 'info', 'title' => 'Penghapusan tidak tersedia', 'message' => $item['delete_reason'],
        ]); ?>
    <?php endif; ?>
</div>
