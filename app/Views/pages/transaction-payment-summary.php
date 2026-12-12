<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;

$money = static fn (?string $value): string => $value === null ? '—' : Rupiah::formatDecimal($value);
$showPaymentAction = $refund === null && empty($readOnly) && $balance['boleh_bayar'];
?>
<section class="card transaction-panel" id="pembayaran" aria-labelledby="transaction-payment-summary">
    <div class="transaction-panel-header">
        <h2 id="transaction-payment-summary"><?= $refund === null ? 'Ringkasan Pembayaran' : 'Ringkasan Refund' ?></h2>
        <?php if ($showPaymentAction): ?>
            <div class="transaction-actions">
                <?php View::render('components/button', [
                    'label' => 'Catat Pembayaran', 'icon' => 'wallet',
                    'controls' => ['payment-open' => ''],
                ]); ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($refund !== null): ?>
        <dl class="transaction-facts">
            <?php foreach (['total_pembayaran' => 'Total pembayaran sebelumnya', 'refund_disepakati' => 'Refund disepakati',
                'refund_aktual' => 'Refund sudah dibayarkan', 'sisa_refund' => 'Sisa kewajiban refund',
                'dana_ditahan' => 'Pembayaran yang dipertahankan', 'kas_bersih' => 'Kas bersih pelanggan'] as $field => $label): ?>
                <div><dt><?= View::e($label) ?></dt><dd data-refund-summary="<?= View::e($field) ?>"><?= View::e($money($refund[$field])) ?></dd></div>
            <?php endforeach; ?>
            <div><dt>Status pembayaran saat batal</dt><dd><?php View::render('components/badge', ['status' => $balance['status_pembayaran']]); ?></dd></div>
            <div><dt>Status realisasi</dt><dd><?= View::e($refund['status']) ?></dd></div>
        </dl>
        <?php if (empty($readOnly) && $refund['boleh_refund']): ?>
            <div class="transaction-actions">
                <?php View::render('components/button', ['label' => 'Catat Refund', 'icon' => 'wallet', 'controls' => ['adjustment-open' => 'refund']]); ?>
            </div>
        <?php elseif ($refund['alasan'] !== null): ?>
            <p class="transaction-notice"><?= View::e($refund['alasan']) ?></p>
        <?php endif; ?>
    <?php else: ?>
    <dl class="transaction-facts">
        <div><dt>Total transaksi</dt><dd><?= View::e($money($balance['total'])) ?></dd></div>
        <div><dt>Total pembayaran aktual</dt><dd><?= View::e($money($balance['total_pembayaran'])) ?></dd></div>
        <div><dt>Sisa tagihan</dt><dd><?= View::e($money($balance['sisa_tagihan'])) ?></dd></div>
        <div><dt>Status pembayaran</dt><dd>
            <?php if ($balance['status_pembayaran'] === null): ?>Belum dapat ditentukan
            <?php else: ?><?php View::render('components/badge', ['status' => $balance['status_pembayaran']]); ?><?php endif; ?>
        </dd></div>
    </dl>
    <?php if (!$showPaymentAction && $balance['sisa_tagihan'] !== '0.00' && $balance['alasan'] !== null): ?>
        <p class="transaction-notice"><?= View::e($balance['alasan']) ?></p>
    <?php endif; ?>
    <?php endif; ?>
    <h3 class="payment-history-title"><?= $refund === null ? 'Riwayat Pembayaran' : 'Riwayat Pembayaran dan Refund' ?></h3>
    <?php if ($payment['riwayat'] === []): ?>
        <p class="caption"><?= $refund === null && $balance['total'] === '0.00' ? 'Total Rp0. Status Lunas otomatis.' : 'Belum ada catatan pembayaran.' ?></p>
    <?php else: ?>
        <ul class="payment-history" aria-label="Riwayat Pembayaran">
            <?php foreach ($payment['riwayat'] as $entry): ?>
                <li<?= $entry['jenis'] === 'refund' ? ' class="payment-history-refund"' : '' ?>>
                    <div class="payment-history-heading">
                        <strong><?= View::e(ucfirst($entry['jenis']) . ' · ' . ucfirst($entry['metode'])) ?></strong>
                        <strong><?= View::e(($entry['jenis'] === 'refund' ? '−' : '') . $money($entry['jumlah'])) ?></strong>
                    </div>
                    <dl class="transaction-facts">
                        <div><dt>Waktu</dt><dd><?= View::e(date('d/m/Y H:i:s', strtotime($entry['tanggal']))) ?> WIB</dd></div>
                        <div><dt>Administrator</dt><dd><?= View::e($entry['administrator']) ?></dd></div>
                        <?php if ($entry['jenis'] === 'pembayaran'): ?>
                            <div><dt>Uang diterima</dt><dd><?= View::e($money($entry['uang_diterima'])) ?></dd></div>
                            <div><dt>Kembalian</dt><dd><?= View::e($money($entry['kembalian'])) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                    <?php if ($entry['keterangan'] !== null): ?>
                        <p class="payment-history-note"><span class="caption">Keterangan</span> <span><?= View::e($entry['keterangan']) ?></span></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
