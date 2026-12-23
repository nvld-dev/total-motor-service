<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;

$header = $receipt['transaksi'];
$balance = $receipt['ringkasan'];
$refund = $receipt['refund'];
$date = static fn (string $value): string => date('d/m/Y H:i', strtotime($value)) . ' WIB';
$money = static fn (?string $value): string => $value === null ? 'Perlu pemeriksaan' : Rupiah::formatDecimal($value);
$paymentStatus = match ($balance['status_pembayaran']) {
    'belum_bayar' => 'Belum Bayar',
    'sebagian' => 'Sebagian',
    'lunas' => 'Lunas',
    default => 'Perlu pemeriksaan',
};
View::render('components/page-header', [
    'title' => 'Preview Nota', 'description' => $header['no_nota'],
    'secondaryAction' => ['label' => 'Kembali', 'icon' => 'arrow-left', 'variant' => 'secondary',
        'href' => '/transaksi/detail?id_transaksi=' . $header['id_transaksi']],
    'action' => ['label' => 'Cetak Nota', 'icon' => 'printer', 'controls' => ['print-receipt' => '']],
]);
?>
<article class="thermal-receipt" aria-labelledby="receipt-number">
    <header class="thermal-receipt__heading">
        <p class="thermal-receipt__workshop"><?= View::e($workshopName) ?></p>
        <?php if ($workshopAddress !== ''): ?>
            <p><?= View::e($workshopAddress) ?></p>
        <?php endif; ?>
        <?php if ($workshopWhatsApp !== ''): ?>
            <p>WhatsApp: <?= View::e($workshopWhatsApp) ?></p>
        <?php endif; ?>
        <h2 id="receipt-number"><?= View::e($header['no_nota']) ?></h2>
        <?php if ($refund !== null): ?><p class="thermal-receipt__canceled">BATAL</p><?php endif; ?>
    </header>

    <dl class="thermal-receipt__rows thermal-receipt__identity thermal-receipt__section">
        <div><dt>Tanggal</dt><dd><?= View::e($date($header['tanggal'])) ?></dd></div>
        <?php if ($header['tanggal_selesai'] !== null): ?>
            <div><dt>Selesai</dt><dd><?= View::e($date($header['tanggal_selesai'])) ?></dd></div>
        <?php endif; ?>
        <?php if ($header['tanggal_batal'] !== null): ?>
            <div><dt>Dibatalkan</dt><dd><?= View::e($date($header['tanggal_batal'])) ?></dd></div>
        <?php endif; ?>
        <div><dt>Administrator</dt><dd><?= View::e($receipt['administrator']) ?></dd></div>
        <div><dt>Jenis</dt><dd><?= View::e(ucfirst($header['jenis'])) ?></dd></div>
        <?php if ($header['nama_pelanggan'] !== null): ?>
            <div><dt>Pelanggan</dt><dd><?= View::e($header['nama_pelanggan']) ?></dd></div>
        <?php endif; ?>
        <?php if ($header['jenis'] === 'servis'): ?>
            <div><dt>No. polisi</dt><dd><?= View::e(View::plate($header['no_polisi'])) ?></dd></div>
        <?php endif; ?>
    </dl>

    <section class="thermal-receipt__section" aria-labelledby="receipt-items">
        <h3 id="receipt-items">Rincian Item</h3>
        <ul class="thermal-receipt__entries">
            <?php foreach ($receipt['items'] as $item): ?>
                <li>
                    <p><?= View::e($item['nama_item']) ?></p>
                    <div class="thermal-receipt__line">
                        <span><?= View::e($item['tipe'] === 'jasa' ? 'Jasa' : 'Suku cadang') ?> · <?= View::e($item['qty']) ?> × <span class="thermal-receipt__amount"><?= View::e($money($item['harga'])) ?></span></span>
                        <strong><?= View::e($money($item['subtotal'])) ?></strong>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <dl class="thermal-receipt__rows thermal-receipt__section">
        <div><dt>Subtotal</dt><dd><?= View::e($money($header['subtotal'])) ?></dd></div>
        <div><dt>Diskon</dt><dd><?= View::e($money($header['diskon'])) ?></dd></div>
        <div><dt><strong>Total tagihan</strong></dt><dd><strong><?= View::e($money($header['total'])) ?></strong></dd></div>
    </dl>

    <section class="thermal-receipt__section" aria-labelledby="receipt-payments">
        <h3 id="receipt-payments">Pembayaran</h3>
        <?php if ($receipt['riwayat'] !== []): ?>
            <ul class="thermal-receipt__entries">
                <?php foreach ($receipt['riwayat'] as $entry): ?>
                    <li>
                        <p><?= View::e($date($entry['tanggal'])) ?></p>
                        <div class="thermal-receipt__line">
                            <span><?= $entry['jenis'] === 'refund' ? 'Refund · ' : '' ?><?= View::e(ucfirst($entry['metode'])) ?></span>
                            <strong><?= View::e($money($entry['jumlah'])) ?></strong>
                        </div>
                        <?php if ($entry['jenis'] === 'pembayaran' && $entry['metode'] === 'tunai' && $entry['uang_diterima'] !== null): ?>
                            <dl class="thermal-receipt__rows">
                                <div><dt>Uang diterima</dt><dd><?= View::e($money($entry['uang_diterima'])) ?></dd></div>
                                <div><dt>Kembalian</dt><dd><?= View::e($money($entry['kembalian'])) ?></dd></div>
                            </dl>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <dl class="thermal-receipt__rows">
            <div>
                <dt><?= $refund === null ? 'Total dibayar' : 'Dibayar sebelum batal' ?></dt>
                <dd><?= View::e($money($balance['total_pembayaran'])) ?></dd>
            </div>
            <?php if ($refund === null): ?>
                <div><dt>Sisa tagihan</dt><dd><?= View::e($money($balance['sisa_tagihan'])) ?></dd></div>
            <?php endif; ?>
            <div><dt>Status transaksi</dt><dd><?= View::e(ucfirst($header['status_transaksi'])) ?></dd></div>
            <div>
                <dt><?= $refund === null ? 'Status pembayaran' : 'Status bayar saat batal' ?></dt>
                <dd><?= View::e($paymentStatus) ?></dd>
            </div>
        </dl>
    </section>

    <?php if ($refund !== null): ?>
        <section class="thermal-receipt__section" aria-labelledby="receipt-refund">
            <h3 id="receipt-refund">Ringkasan Refund</h3>
            <dl class="thermal-receipt__rows">
                <div><dt>Disepakati</dt><dd><?= View::e($money($refund['refund_disepakati'])) ?></dd></div>
                <div><dt>Sudah direalisasikan</dt><dd><?= View::e($money($refund['refund_aktual'])) ?></dd></div>
                <div><dt>Sisa kewajiban refund</dt><dd><?= View::e($money($refund['sisa_refund'])) ?></dd></div>
                <div><dt>Status refund</dt><dd><?= View::e($refund['status']) ?></dd></div>
            </dl>
        </section>
    <?php endif; ?>

    <footer class="thermal-receipt__section thermal-receipt__heading">Terima kasih.</footer>
</article>
