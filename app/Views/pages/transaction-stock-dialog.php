<?php
declare(strict_types=1);

use App\Helpers\Rupiah;
use App\Helpers\View;

$mode = $completing ? 'complete' : 'usage';
$retail = $header['jenis'] === 'retail';
$title = $retail ? 'Serahkan Barang' : ($completing ? 'Selesaikan Transaksi' : 'Catat Pemakaian');
$form = 'transaction-' . $mode . '-form';
ob_start();
?>
<form id="<?= View::e($form) ?>" class="transaction-stock-form" data-stock-operation="<?= View::e($mode) ?>" <?= $retail ? 'data-retail' : '' ?> novalidate>
    <fieldset data-operation-fields>
        <p><strong><?= View::e($header['no_nota']) ?></strong>
            <span><?= View::e(Rupiah::formatDecimal($header['total'])) ?></span>
            <?php View::render('components/badge', ['status' => $header['status_pembayaran']]); ?></p>
        <?php if ($retail): ?>
            <p>Serahkan seluruh sisa barang berikut kepada <?= View::e($header['nama_pelanggan'] ?? 'pembeli') ?>. Konfirmasi mencatat stok keluar dan menyelesaikan transaksi.</p>
            <?php if ($header['id_pelanggan'] === null && $header['total'] === '0.00'): ?>
                <p class="caption">Total Rp0. Konfirmasi penyerahan tanpa pembayaran.</p>
            <?php endif; ?>
        <?php elseif ($completing): ?>
            <p>Status berubah menjadi Selesai setelah pekerjaan dikonfirmasi. Isi jumlah aktual untuk setiap sisa pemakaian yang akan dibukukan.</p>
        <?php else: ?>
            <p>Isi tambahan yang benar-benar telah dipakai. Stok akan dicatat sesuai urutan FIFO.</p>
        <?php endif; ?>
        <div class="transaction-stock-lines">
            <?php foreach ($parts as $line): ?>
                <?php
                $left = $line['qty'] - $line['qty_digunakan'];
                if (!$completing && $left <= 0) {
                    continue;
                }
                $stock = $record['stok'][$line['id_sparepart']] ?? [];
                $input = $form . '-' . $line['id_detail'];
                ?>
                <section>
                    <h3><?= View::e($line['nama_item']) ?></h3>
                    <p class="caption">Rencana <?= View::e($line['qty']) ?> · <?= $retail ? 'Sudah diserahkan' : 'Terpakai' ?> <?= View::e($line['qty_digunakan']) ?>
                        · Sisa <?= View::e($left) ?> · Stok <span data-stock-balance="<?= View::e($line['id_sparepart']) ?>"><?= View::e($stock['stok'] ?? '—') ?></span>
                        <?= View::e($stock['satuan'] ?? '') ?></p>
                    <?php if ($left > 0): ?>
                        <div class="field">
                            <label for="<?= View::e($input) ?>"><?= $retail ? 'Jumlah diserahkan sekarang' : ($completing ? 'Jumlah aktual terakhir' : 'Jumlah tambahan') ?><span class="sr-only"> <?= View::e($line['nama_item']) ?></span></label>
                            <input class="transaction-number" id="<?= View::e($input) ?>" inputmode="numeric" maxlength="10"
                                <?php if ($retail): ?>readonly value="<?= View::e($left) ?>"<?php endif; ?>
                                data-detail-id="<?= View::e($line['id_detail']) ?>" data-remaining="<?= View::e($left) ?>" <?= $completing ? 'required' : 'placeholder="0"' ?>>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
        <p class="caption" data-stock-loading role="status" hidden>Memuat stok terbaru…</p>
        <?php if ($completing && !$retail): ?>
            <div class="field">
                <label for="transaction-complete-interval">Interval servis berikutnya (bulan)</label>
                <input class="transaction-number" id="transaction-complete-interval" name="interval_bulan" inputmode="numeric"
                    maxlength="10" aria-describedby="transaction-complete-schedule-preview" data-schedule-interval>
                <p class="caption" id="transaction-complete-schedule-preview" data-schedule-preview role="status">Opsional. Kosongkan jika tidak membuat jadwal baru.</p>
            </div>
        <?php endif; ?>
        <label class="transaction-check">
            <input type="checkbox" name="confirmed" required>
            <?= $retail ? 'Saya mengonfirmasi seluruh barang di atas benar-benar diserahkan.' : ($completing ? 'Saya mengonfirmasi pekerjaan telah selesai dan jumlah di atas benar-benar dipakai.' : 'Saya mengonfirmasi jumlah di atas benar-benar dipakai.') ?>
        </label>
        <p class="field-error" data-stock-error tabindex="-1" role="alert" hidden></p>
        <p data-stock-stale hidden><a href="" data-stock-refresh>Muat detail terbaru</a></p>
    </fieldset>
</form>
<?php
$body = ob_get_clean();
View::render('components/dialog', [
    'id' => 'transaction-' . $mode . '-dialog', 'title' => $title, 'body' => $body,
    'action' => [
        'label' => $completing ? 'Konfirmasi Selesai' : 'Simpan Pemakaian', 'type' => 'submit',
        'form' => $form, 'loadingLabel' => 'Menyimpan…', 'controls' => ['stock-submit' => ''], 'disabled' => true,
    ],
]);
