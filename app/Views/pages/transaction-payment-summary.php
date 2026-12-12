<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;

$money = static fn (?string $value): string => $value === null ? '—' : Rupiah::formatDecimal($value);
?>
<section class="card transaction-panel" id="pembayaran" aria-labelledby="transaction-payment-summary">
    <h2 id="transaction-payment-summary">Ringkasan Pembayaran</h2>
    <dl class="transaction-facts">
        <div><dt>Total transaksi</dt><dd><?= View::e($money($balance['total'])) ?></dd></div>
        <div><dt>Total pembayaran aktual</dt><dd><?= View::e($money($balance['total_pembayaran'])) ?></dd></div>
        <div><dt>Sisa tagihan</dt><dd><?= View::e($money($balance['sisa_tagihan'])) ?></dd></div>
        <div><dt>Status pembayaran</dt><dd>
            <?php if ($balance['status_pembayaran'] === null): ?>Belum dapat ditentukan
            <?php else: ?><?php View::render('components/badge', ['status' => $balance['status_pembayaran']]); ?><?php endif; ?>
        </dd></div>
    </dl>
    <?php if ($balance['boleh_bayar']): ?>
        <div class="transaction-actions">
            <?php View::render('components/button', [
                'label' => 'Catat Pembayaran', 'icon' => 'wallet',
                'controls' => ['payment-open' => ''],
            ]); ?>
        </div>
    <?php elseif ($balance['sisa_tagihan'] !== '0.00'): ?>
        <p class="transaction-notice"><?= View::e($balance['alasan']) ?></p>
    <?php endif; ?>
    <h3 class="payment-history-title">Riwayat Pembayaran</h3>
    <?php if ($payment['riwayat'] === []): ?>
        <p class="caption"><?= $balance['total'] === '0.00' ? 'Total Rp0. Status Lunas otomatis.' : 'Belum ada catatan pembayaran.' ?></p>
    <?php else: ?>
        <ul class="payment-history" aria-label="Riwayat Pembayaran">
            <?php foreach ($payment['riwayat'] as $entry): ?>
                <li>
                    <div class="payment-history-heading">
                        <strong><?= View::e(ucfirst($entry['jenis']) . ' · ' . ucfirst($entry['metode'])) ?></strong>
                        <strong><?= View::e(($entry['jenis'] === 'refund' ? '−' : '') . $money($entry['jumlah'])) ?></strong>
                    </div>
                    <dl class="transaction-facts">
                        <div><dt>Waktu</dt><dd><?= View::e(date('d/m/Y H:i:s', strtotime($entry['tanggal']))) ?> WIB</dd></div>
                        <div><dt>Administrator</dt><dd><?= View::e($entry['administrator']) ?></dd></div>
                        <div><dt>Uang diterima</dt><dd><?= View::e($money($entry['uang_diterima'])) ?></dd></div>
                        <div><dt>Kembalian</dt><dd><?= View::e($money($entry['kembalian'])) ?></dd></div>
                    </dl>
                    <?php if ($entry['keterangan'] !== null): ?>
                        <p class="payment-history-note"><span class="caption">Keterangan</span> <span><?= View::e($entry['keterangan']) ?></span></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
