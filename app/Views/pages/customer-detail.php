<?php
declare(strict_types=1);

use App\Helpers\View;

$format = static fn (int $number): string => number_format($number, 0, ',', '.');
?>
<div class="customer-detail">
    <dl class="customer-detail-values">
        <div><dt>Nama Pelanggan</dt><dd><?= View::e($customer['nama_pelanggan']) ?></dd></div>
        <div><dt>Nomor WhatsApp</dt><dd><?= View::e($customer['no_whatsapp']) ?></dd></div>
        <div><dt>Alamat</dt><dd class="customer-address"><?= View::e($customer['alamat'] ?? '—') ?></dd></div>
        <div><dt>Status</dt><dd><?php View::render('components/badge', ['status' => $customer['is_active'] ? 'aktif' : 'nonaktif']); ?></dd></div>
    </dl>
    <section>
        <h3>Kendaraan Terkait (<?= View::e($format(count($customer['vehicles']))) ?>)</h3>
        <?php if ($customer['vehicles'] === []): ?>
            <?php View::render('components/data-state', [
                'state' => 'empty', 'title' => 'Belum ada kendaraan',
            ]); ?>
        <?php else: ?>
            <ul class="customer-vehicles">
                <?php foreach ($customer['vehicles'] as $vehicle): ?>
                    <li>
                        <div>
                            <strong><?= View::e($vehicle['no_polisi']) ?></strong>
                            <p class="caption"><?= View::e(trim($vehicle['merek'] . ' ' . $vehicle['model'] . ' ' . ($vehicle['tahun'] ?? ''))) ?></p>
                        </div>
                        <?php View::render('components/badge', ['status' => $vehicle['is_active'] ? 'aktif' : 'nonaktif']); ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <section>
        <h3>Riwayat Pelanggan</h3>
        <dl class="customer-detail-values">
            <?php foreach (['transactions' => 'Transaksi', 'completed_services' => 'Servis selesai', 'reminders' => 'Pengingat terkonfirmasi dari transaksi pelanggan'] as $key => $label): ?>
                <div><dt><?= View::e($label) ?></dt><dd><?= View::e($format((int) $customer['history'][$key])) ?></dd></div>
            <?php endforeach; ?>
        </dl>
    </section>
    <?php if (!$customer['can_delete']): ?>
        <?php View::render('components/alert', [
            'tone' => 'info', 'title' => 'Penghapusan tidak tersedia', 'message' => $customer['delete_reason'],
        ]); ?>
    <?php endif; ?>
</div>
