<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;

['header' => $header, 'items' => $items, 'payment' => $payment] = $record;
$id = $header['id_transaksi'];
$date = static fn (string $date): string => date('d/m/Y H:i', strtotime($date)) . ' WIB';
View::render('components/page-header', [
    'title' => $header['no_nota'], 'description' => 'Detail riwayat servis',
    'secondaryAction' => ['label' => 'Daftar Riwayat Servis', 'href' => '/riwayat-servis', 'icon' => 'arrow-left', 'variant' => 'secondary'],
    'action' => ['label' => 'Cetak Nota', 'href' => '/transaksi/nota?id_transaksi=' . $id, 'icon' => 'printer'],
]);
?>
<div class="transaction-stack service-history-detail">
    <section class="card transaction-panel" aria-labelledby="service-history-info">
        <h2 id="service-history-info">Informasi Servis</h2>
        <dl class="transaction-facts">
            <div><dt>Tanggal transaksi</dt><dd><?= View::e($date($header['tanggal'])) ?></dd></div>
            <div><dt>Tanggal selesai</dt><dd><?= View::e($date($header['tanggal_selesai'])) ?></dd></div>
            <div><dt>Administrator</dt><dd><?= View::e($header['administrator']) ?></dd></div>
            <div><dt>Pelanggan historis</dt><dd><?= View::e($header['nama_pelanggan']) ?></dd></div>
            <div><dt>Nomor polisi historis</dt><dd><?= View::e(View::plate($header['no_polisi'])) ?></dd></div>
            <div><dt>Kendaraan saat ini</dt><dd><?= View::e(trim($header['merek'] . ' ' . $header['model'] . ' ' . ($header['tahun'] ?? '')) ?: '—') ?></dd></div>
            <div><dt>Status transaksi</dt><dd><?php View::render('components/badge', ['status' => $header['status_transaksi']]); ?></dd></div>
        </dl>
        <div class="transaction-actions">
            <?php View::render('components/button', [
                'label' => 'Lihat Riwayat Kendaraan', 'href' => '/riwayat-servis?id_kendaraan=' . $header['id_kendaraan'],
                'icon' => 'history', 'variant' => 'secondary',
            ]); ?>
            <?php View::render('components/button', [
                'label' => 'Detail Transaksi', 'href' => '/transaksi/detail?id_transaksi=' . $id, 'icon' => 'receipt-text', 'variant' => 'secondary',
            ]); ?>
        </div>
    </section>
    <?php View::render('pages/service-schedule-detail', ['schedule' => $record['schedule'], 'showReminderHistory' => true]); ?>
    <section class="card transaction-panel" aria-labelledby="service-history-items">
        <h2 id="service-history-items">Rincian Item</h2>
        <?php foreach (['jasa' => 'Jasa', 'sparepart' => 'Suku Cadang'] as $type => $label): ?>
            <section aria-label="<?= View::e($label) ?>">
                <h3 class="payment-history-title"><?= View::e($label) ?></h3>
                <?php $lines = array_filter($items, static fn (array $line): bool => $line['tipe'] === $type); ?>
                <?php if ($lines === []): ?>
                    <p class="caption">Tidak ada item.</p>
                <?php else: ?>
                    <ul class="transaction-detail-lines">
                        <?php foreach ($lines as $line): ?>
                            <li>
                                <strong><?= View::e($line['nama_item']) ?></strong>
                                <dl class="transaction-facts">
                                    <div><dt>Harga satuan</dt><dd><?= View::e(Rupiah::formatDecimal($line['harga'])) ?></dd></div>
                                    <div><dt>Qty tagihan</dt><dd><?= View::e($line['qty']) ?></dd></div>
                                    <div><dt>Subtotal</dt><dd><?= View::e(Rupiah::formatDecimal($line['subtotal'])) ?></dd></div>
                                </dl>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
        <dl class="transaction-totals transaction-detail-totals">
            <div><dt>Subtotal</dt><dd><?= View::e(Rupiah::formatDecimal($header['subtotal'])) ?></dd></div>
            <div><dt>Diskon</dt><dd><?= View::e(Rupiah::formatDecimal($header['diskon'])) ?></dd></div>
            <div><dt>Total Transaksi</dt><dd><?= View::e(Rupiah::formatDecimal($header['total'])) ?></dd></div>
        </dl>
    </section>
    <?php View::render('pages/transaction-payment-summary', [
        'balance' => $payment['ringkasan'], 'payment' => $payment, 'refund' => null, 'readOnly' => true,
    ]); ?>
</div>
