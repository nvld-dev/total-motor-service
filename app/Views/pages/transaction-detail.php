<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;
use App\Services\ReceiptService;

$header = $record['transaksi'];
$id = $header['id_transaksi'];
$inProgress = $header['status_transaksi'] === 'proses';
$retail = $header['jenis'] === 'retail';
$mayComplete = $inProgress && $record['alasan_penyerahan'] === null && $record['items'] !== [];
$parts = array_filter($record['items'], static fn (array $line): bool => $line['tipe'] === 'sparepart');
$remaining = array_filter($parts, static fn (array $line): bool => $line['qty'] > $line['qty_digunakan']);
$date = static fn (?string $date): string => $date === null ? '—' : date('d/m/Y H:i', strtotime($date)) . ' WIB';
$proof = $record['pembayaran'] !== [];
$payment = $record['informasi_pembayaran'];
$balance = $payment['ringkasan'];
$refund = $record['ringkasan_refund'];
$mayCancel = $inProgress && $record['alasan_tidak_bisa_batal'] === null;
$mayCorrect = $mayCancel && $record['alasan_penyerahan'] === null && $record['asal_retur'] !== [];
$mayReturn = $mayCorrect && max(array_column($record['asal_retur'], 'dapat_kembali')) > 0;
View::render('components/page-header', [
    'title' => $header['no_nota'], 'description' => 'Detail transaksi ' . $header['jenis'],
    'secondaryAction' => ['label' => 'Daftar Transaksi', 'href' => '/transaksi', 'icon' => 'arrow-left', 'variant' => 'secondary'],
    'action' => !$record['edit_terkunci'] ? [
        'label' => 'Edit Transaksi', 'icon' => 'pencil', 'href' => '/transaksi/' . $header['jenis'] . '/edit?id_transaksi=' . $id,
    ] : (ReceiptService::canPrint($header['status_transaksi']) ? [
        'label' => 'Cetak Nota', 'icon' => 'printer', 'href' => '/transaksi/nota?id_transaksi=' . $id,
    ] : null),
]);
View::render('components/transaction-recovery', compact('accountId'));
?>
<div class="transaction-stack" data-transaction-detail data-id="<?= View::e($id) ?>" data-version="<?= View::e($record['versi']) ?>">
    <section class="card transaction-panel" data-server-review hidden>
        <h2>Periksa Total Tersimpan</h2><p data-server-review-message role="status"></p>
        <button class="button button--secondary" type="button" data-server-review-confirm>Sudah Ditinjau</button>
    </section>
    <section class="card transaction-panel" aria-labelledby="transaction-info">
        <div class="transaction-panel-header">
            <h2 id="transaction-info">Informasi Transaksi</h2>
            <?php if ($mayComplete || $mayCancel): ?>
                <div class="transaction-actions"<?= $mayCancel ? ' id="batal"' : '' ?>>
                    <?php if ($mayComplete): ?>
                        <?php if (!$retail && $remaining !== []): ?>
                            <?php View::render('components/button', [
                                'label' => 'Catat Pemakaian', 'icon' => 'package', 'variant' => 'secondary',
                                'controls' => ['open-dialog' => 'transaction-usage-dialog'],
                            ]); ?>
                        <?php endif; ?>
                        <?php View::render('components/button', [
                            'label' => $retail ? 'Serahkan Barang' : 'Selesaikan Transaksi', 'icon' => 'circle-check',
                            'controls' => ['open-dialog' => 'transaction-complete-dialog'],
                        ]); ?>
                    <?php endif; ?>
                    <?php if ($mayCancel): ?>
                        <?php View::render('components/button', ['label' => 'Batalkan Transaksi', 'icon' => 'x', 'variant' => 'danger',
                            'controls' => ['adjustment-open' => 'cancel']]); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <dl class="transaction-facts">
            <div><dt>Tanggal transaksi</dt><dd><?= View::e($date($header['tanggal'])) ?></dd></div>
            <div><dt>Administrator</dt><dd><?= View::e($record['administrator']) ?></dd></div>
            <div><dt>Jenis transaksi</dt><dd><?= View::e(ucfirst($header['jenis'])) ?></dd></div>
            <div><dt>Pelanggan</dt><dd><?= View::e($header['nama_pelanggan'] ?? 'Tanpa Pelanggan') ?></dd></div>
            <?php if (!$retail): ?><div><dt>Nomor polisi</dt><dd><?= View::e(View::plate($header['no_polisi'])) ?></dd></div><?php endif; ?>
            <?php if ($header['tanggal_selesai'] !== null): ?>
                <div><dt>Tanggal selesai</dt><dd><?= View::e($date($header['tanggal_selesai'])) ?></dd></div>
            <?php endif; ?>
            <?php if ($header['tanggal_batal'] !== null): ?>
                <div><dt>Tanggal batal</dt><dd><?= View::e($date($header['tanggal_batal'])) ?></dd></div>
                <div><dt>Alasan pembatalan</dt><dd class="payment-history-note"><?= View::e($header['alasan_batal']) ?></dd></div>
            <?php endif; ?>
            <div><dt>Status transaksi</dt><dd><?php View::render('components/badge', ['status' => $header['status_transaksi']]); ?></dd></div>
        </dl>
        <?php if ($record['edit_terkunci']): ?>
            <p class="transaction-notice"><?php View::icon('lock', 16); ?>
                <?php if ($header['status_transaksi'] !== 'proses'): ?>
                    Edit terkunci karena transaksi berstatus <?= View::e(ucfirst($header['status_transaksi'])) ?>.
                <?php else: ?>
                    Edit terkunci karena sudah ada <?= View::e($proof ? 'catatan pembayaran' : 'pemakaian stok') ?>.
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if ($inProgress && $record['alasan_penyerahan'] !== null): ?>
            <p id="selesai" class="transaction-notice"><?= View::e($record['alasan_penyerahan']) ?></p>
        <?php endif; ?>
        <?php if (!$mayCancel && $inProgress): ?>
            <p class="transaction-notice"><?= View::e($record['alasan_tidak_bisa_batal']) ?></p>
        <?php endif; ?>
    </section>
    <?php if (!$retail && $header['status_transaksi'] === 'selesai'): ?>
        <?php View::render('pages/service-schedule-detail', ['schedule' => $record['jadwal']]); ?>
    <?php endif; ?>
    <?php View::render('pages/transaction-payment-summary', compact('balance', 'payment', 'refund')); ?>
    <section class="card transaction-panel" aria-labelledby="transaction-lines">
        <h2 id="transaction-lines">Rincian Item</h2>
        <?php if ($record['items'] === []): ?>
            <p class="caption">Belum ada item tercatat.</p>
        <?php else: ?>
            <ul class="transaction-detail-lines">
                <?php foreach ($record['items'] as $line): ?>
                    <?php $unit = $record['stok'][$line['id_sparepart']]['satuan'] ?? ''; ?>
                    <li>
                        <div><strong><?= View::e($line['nama_item']) ?></strong>
                            <p class="caption"><?= $line['tipe'] === 'jasa' ? 'Jasa' : 'Suku cadang' ?> · <?= View::e(Rupiah::formatDecimal($line['harga'])) ?> per unit</p></div>
                        <dl class="transaction-facts">
                            <div><dt><?= $line['tipe'] === 'jasa' ? 'Jumlah' : 'Rencana' ?></dt><dd><?= View::e(trim($line['qty'] . ' ' . $unit)) ?></dd></div>
                            <?php if ($line['tipe'] === 'sparepart'): ?>
                                <div><dt><?= $retail ? 'Diserahkan' : 'Terpakai neto' ?></dt><dd><?= View::e($line['qty_digunakan']) ?></dd></div>
                                <?php if ($inProgress): ?><div><dt>Sisa rencana</dt><dd><?= View::e($line['qty'] - $line['qty_digunakan']) ?></dd></div><?php endif; ?>
                                <?php if ($line['qty_kembali'] > 0): ?><div><dt>Dikembalikan</dt><dd><?= View::e($line['qty_kembali']) ?></dd></div><?php endif; ?>
                                <?php if ($line['qty_keluar'] > 0): ?><div><dt>HPP aktual</dt><dd><?= View::e(Rupiah::formatDecimal($line['total_hpp'])) ?></dd></div><?php endif; ?>
                            <?php endif; ?>
                            <div><dt>Subtotal</dt><dd><?= View::e(Rupiah::formatDecimal($line['subtotal'])) ?></dd></div>
                        </dl>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <dl class="transaction-totals transaction-detail-totals">
            <div><dt>Subtotal</dt><dd><?= View::e(Rupiah::formatDecimal($header['subtotal'])) ?></dd></div>
            <div><dt>Diskon</dt><dd><?= View::e(Rupiah::formatDecimal($header['diskon'])) ?></dd></div>
            <div><dt>Total Transaksi</dt><dd><?= View::e(Rupiah::formatDecimal($header['total'])) ?></dd></div>
        </dl>
    </section>
    <?php if ($record['alokasi'] !== []): ?>
        <section class="card transaction-panel" aria-labelledby="transaction-history">
            <h2 id="transaction-history"><?= $retail ? 'Riwayat Penyerahan' : 'Histori Pemakaian Stok' ?></h2>
            <?php if ($mayCorrect): ?>
                <div class="transaction-actions">
                    <?php View::render('components/button', ['label' => 'Koreksi Tambah Pemakaian', 'variant' => 'secondary',
                        'controls' => ['adjustment-open' => 'increase']]); ?>
                    <?php if ($mayReturn): ?>
                        <?php View::render('components/button', ['label' => 'Koreksi Retur Pemakaian', 'variant' => 'secondary',
                            'controls' => ['adjustment-open' => 'return']]); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php $names = array_column($record['items'], 'nama_item', 'id_detail'); ?>
            <ul class="transaction-history">
                <?php foreach ($record['alokasi'] as $allocation): ?>
                    <li><span><?= View::e($names[$allocation['id_detail']] . ' · ' . ucfirst($allocation['jenis'])) ?>
                        <small class="caption"><?= View::e($date($allocation['tanggal']) . ' · Batch #' . $allocation['id_batch']) ?></small></span>
                        <div><strong><?= View::e($allocation['jumlah']) ?> × <?= View::e(Rupiah::formatDecimal($allocation['harga_modal'])) ?></strong>
                            <small class="caption"><?= View::e('Alokasi #' . $allocation['id_alokasi']
                                . ($allocation['id_alokasi_asal'] === null ? '' : ' · Asal #' . $allocation['id_alokasi_asal'])) ?></small>
                            <?php if ($allocation['keterangan'] !== null): ?><small class="caption payment-history-note"><?= View::e($allocation['keterangan']) ?></small><?php endif; ?>
                        </div></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
    <?php if ($record['koreksi_tagihan'] !== []): ?>
        <section class="card transaction-panel" aria-labelledby="transaction-billing-history">
            <h2 id="transaction-billing-history">Riwayat Koreksi Tagihan</h2>
            <ul class="payment-history">
                <?php foreach ($record['koreksi_tagihan'] as $entry): ?>
                    <li>
                        <strong><?= View::e($names[$entry['id_detail']]) ?></strong>
                        <p class="caption"><?= View::e($date($entry['tanggal']) . ' · ' . $entry['administrator']) ?></p>
                        <p class="payment-history-note"><?= View::e($entry['keterangan']) ?></p>
                        <dl class="transaction-facts">
                            <?php foreach (['sebelum' => 'Sebelum', 'sesudah' => 'Sesudah'] as $key => $label): ?>
                                <div><dt><?= $label ?></dt><dd><?= View::e($entry[$key]['qty'] . ' unit · Total ' . Rupiah::formatDecimal($entry[$key]['total'])) ?></dd></div>
                            <?php endforeach; ?>
                            <div><dt>Harga per unit</dt><dd><?= View::e(Rupiah::formatDecimal($entry['harga'])) ?></dd></div>
                        </dl>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
<?php
if ($balance['boleh_bayar']) {
    View::render('pages/transaction-payment-dialog', ['customer' => $header['nama_pelanggan']]);
}
if (!$retail && $inProgress && $remaining !== []) {
    View::render('pages/transaction-stock-dialog', compact('record', 'header', 'parts') + ['completing' => false]);
}
if ($mayComplete) {
    View::render('pages/transaction-stock-dialog', compact('record', 'header', 'parts') + ['completing' => true]);
}
foreach (['cancel' => $mayCancel, 'refund' => $refund['boleh_refund'] ?? false, 'increase' => $mayCorrect, 'return' => $mayReturn] as $operation => $available) {
    if ($available) {
        View::render('pages/transaction-adjustment-dialog', compact('operation'));
    }
}
?>
