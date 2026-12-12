<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;

$header = $record['transaksi'];
$id = $header['id_transaksi'];
$inProgress = $header['status_transaksi'] === 'proses';
$retail = $header['jenis'] === 'retail';
$mayComplete = $inProgress && $record['alasan_penyerahan'] === null && $record['items'] !== [];
$parts = array_filter($record['items'], static fn (array $line): bool => $line['tipe'] === 'sparepart');
$remaining = array_filter($parts, static fn (array $line): bool => $line['qty'] > $line['qty_digunakan']);
$date = static fn (?string $date): string => $date === null ? '—' : date('d/m/Y H:i', strtotime($date)) . ' WIB';
$proof = $record['pembayaran'] !== [];
View::render('components/page-header', [
    'title' => $header['no_nota'], 'description' => 'Detail transaksi ' . $header['jenis'],
    'secondaryAction' => ['label' => 'Daftar Transaksi', 'href' => '/transaksi', 'icon' => 'arrow-left', 'variant' => 'secondary'],
    'action' => !$record['edit_terkunci'] ? [
        'label' => 'Edit Transaksi', 'icon' => 'pencil', 'href' => '/transaksi/' . $header['jenis'] . '/edit?id_transaksi=' . $id,
    ] : null,
]);
View::render('components/transaction-recovery', compact('accountId'));
?>
<div class="transaction-stack" data-transaction-detail data-id="<?= View::e($id) ?>" data-version="<?= View::e($record['versi']) ?>">
    <section class="card transaction-panel" data-server-review hidden>
        <h2>Periksa Total Tersimpan</h2><p data-server-review-message role="status"></p>
        <button class="button button--secondary" type="button" data-server-review-confirm>Sudah Ditinjau</button>
    </section>
    <section class="card transaction-panel" aria-labelledby="transaction-info">
        <h2 id="transaction-info">Informasi Transaksi</h2>
        <dl class="transaction-facts">
            <div><dt>Tanggal transaksi</dt><dd><?= View::e($date($header['tanggal'])) ?></dd></div>
            <div><dt>Administrator</dt><dd><?= View::e($record['administrator']) ?></dd></div>
            <div><dt>Jenis transaksi</dt><dd><?= View::e(ucfirst($header['jenis'])) ?></dd></div>
            <div><dt>Pelanggan</dt><dd><?= View::e($header['nama_pelanggan'] ?? 'Tanpa Pelanggan') ?></dd></div>
            <?php if (!$retail): ?><div><dt>Nomor polisi</dt><dd><?= View::e($header['no_polisi'] ?? '—') ?></dd></div><?php endif; ?>
            <?php if ($header['tanggal_selesai'] !== null): ?>
                <div><dt>Tanggal selesai</dt><dd><?= View::e($date($header['tanggal_selesai'])) ?></dd></div>
            <?php endif; ?>
            <div><dt>Status transaksi</dt><dd><?php View::render('components/badge', ['status' => $header['status_transaksi']]); ?></dd></div>
            <div><dt>Status pembayaran</dt><dd><?php View::render('components/badge', ['status' => $header['status_pembayaran']]); ?></dd></div>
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
        <?php if ($mayComplete): ?>
            <div class="transaction-actions">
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
            </div>
        <?php endif; ?>
    </section>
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
                                <div><dt>Tersisa</dt><dd><?= View::e($line['qty'] - $line['qty_digunakan']) ?></dd></div>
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
    <section class="card transaction-panel" aria-labelledby="transaction-payments">
        <h2 id="transaction-payments">Riwayat Pembayaran</h2>
        <?php if (!$proof): ?>
            <p class="caption"><?= $header['total'] === '0.00' ? 'Total Rp0. Status Lunas otomatis.' : 'Belum ada catatan pembayaran.' ?></p>
        <?php else: ?>
            <ul class="transaction-history">
                <?php foreach ($record['pembayaran'] as $payment): ?>
                    <li><span><?= View::e(ucfirst($payment['jenis']) . ' · ' . ucfirst($payment['metode'])) ?>
                        <small class="caption"><?= View::e($date($payment['tanggal'])) ?></small></span>
                        <strong><?= View::e(Rupiah::formatDecimal($payment['jumlah'])) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php if ($record['alokasi'] !== []): ?>
        <section class="card transaction-panel" aria-labelledby="transaction-history">
            <h2 id="transaction-history"><?= $retail ? 'Riwayat Penyerahan' : 'Histori Pemakaian Stok' ?></h2>
            <?php $names = array_column($record['items'], 'nama_item', 'id_detail'); ?>
            <ul class="transaction-history">
                <?php foreach ($record['alokasi'] as $allocation): ?>
                    <li><span><?= View::e($names[$allocation['id_detail']] . ' · ' . ucfirst($allocation['jenis'])) ?>
                        <small class="caption"><?= View::e($date($allocation['tanggal']) . ' · Batch #' . $allocation['id_batch']) ?></small></span>
                        <strong><?= View::e($allocation['jumlah']) ?> × <?= View::e(Rupiah::formatDecimal($allocation['harga_modal'])) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
<?php
if (!$retail && $inProgress && $remaining !== []) {
    View::render('pages/transaction-stock-dialog', compact('record', 'header', 'parts') + ['completing' => false]);
}
if ($mayComplete) {
    View::render('pages/transaction-stock-dialog', compact('record', 'header', 'parts') + ['completing' => true]);
}
?>
