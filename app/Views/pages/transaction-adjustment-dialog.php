<?php
declare(strict_types=1);

use App\Helpers\View;

$id = 'transaction-' . $operation . '-dialog';
[$title, $submit, $confirmation] = match ($operation) {
    'cancel' => ['Batalkan Transaksi', 'Konfirmasi Pembatalan', 'Saya menyetujui pembatalan dan telah memeriksa barang yang dikembalikan.'],
    'refund' => ['Catat Refund', 'Simpan Refund', 'Saya sudah mengembalikan uang kepada pelanggan.'],
    'increase' => ['Koreksi Tambah Pemakaian', 'Simpan Koreksi', 'Saya mengonfirmasi bahwa barang ini sudah digunakan.'],
    'return' => ['Koreksi Retur Pemakaian', 'Simpan Koreksi', 'Saya mengonfirmasi barang ini layak dan sudah dikembalikan.'],
};
ob_start();
?>
<form id="<?= View::e($id) ?>-form" class="payment-form" data-adjustment="<?= View::e($operation) ?>" novalidate>
    <p class="caption" data-adjustment-loading hidden role="status">
        <span class="spinner" aria-hidden="true"><?php View::icon('loader-circle', 16); ?></span> Memuat data transaksi…
    </p>
    <p class="field-error" data-adjustment-error role="alert" tabindex="-1" hidden></p>
    <button class="button button--secondary" type="button" data-adjustment-refresh hidden>Muat Data Terbaru</button>
    <fieldset disabled>
        <dl class="transaction-facts">
            <div><dt>Nomor nota</dt><dd data-adjustment-value="no_nota">—</dd></div>
            <?php if ($operation === 'cancel'): ?>
                <div><dt>Jenis transaksi</dt><dd data-adjustment-value="jenis">—</dd></div>
                <div><dt>Pelanggan</dt><dd data-adjustment-value="nama_pelanggan">—</dd></div>
                <div><dt>Total transaksi</dt><dd data-adjustment-value="total">—</dd></div>
                <div><dt>Total pembayaran aktual</dt><dd data-adjustment-value="total_pembayaran">—</dd></div>
            <?php elseif ($operation === 'refund'): ?>
                <div><dt>Sisa kewajiban refund</dt><dd data-adjustment-value="sisa_refund">—</dd></div>
            <?php endif; ?>
        </dl>
        <?php if ($operation === 'refund'): ?>
            <div class="field">
                <label for="refund-method">Metode refund</label>
                <select id="refund-method" name="metode"><option value="tunai">Tunai</option><option value="transfer">Transfer</option></select>
            </div>
            <div class="payment-amount-row">
                <div class="field"><label for="refund-amount">Nominal refund (Rp)</label>
                    <input id="refund-amount" name="jumlah" inputmode="decimal" autocomplete="off"></div>
                <button class="button button--secondary" type="button" data-adjustment-full>Isi Seluruh Sisa</button>
            </div>
            <p class="caption" data-adjustment-fractional hidden>Sisa mengandung pecahan. Masukkan nominal rupiah utuh sesuai saldo.</p>
        <?php endif; ?>
        <?php $noteLabel = match ($operation) { 'cancel' => 'Alasan pembatalan', 'refund' => 'Keterangan (opsional)', default => 'Alasan koreksi' }; ?>
        <div class="field">
            <label for="<?= View::e($id) ?>-note"><?= View::e($noteLabel) ?></label>
            <textarea id="<?= View::e($id) ?>-note" name="<?= $operation === 'refund' ? 'keterangan' : 'alasan' ?>" rows="2" maxlength="500"
                <?= $operation === 'refund' ? '' : ' required' ?>></textarea>
        </div>
        <?php if ($operation === 'increase' || $operation === 'return'): ?>
            <div class="field"><label for="<?= View::e($id) ?>-item">Detail suku cadang</label>
                <select id="<?= View::e($id) ?>-item" name="id_detail"></select></div>
            <?php if ($operation === 'increase'): ?>
                <div class="field"><label for="correct-quantity">Jumlah pemakaian tambahan</label>
                    <input id="correct-quantity" name="jumlah" inputmode="numeric" autocomplete="off" required></div>
            <?php endif; ?>
            <label class="choice transaction-adjustment-check"><input type="checkbox" name="sesuaikan_tagihan"> Sesuaikan qty tagihan dengan harga snapshot</label>
            <p class="caption">Jika pilihan ini kosong, qty tagihan dan sisa rencana tetap mengikuti tagihan tersimpan. Qty tagihan minimal satu.</p>
        <?php endif; ?>
        <?php if ($operation === 'cancel' || $operation === 'return'): ?>
            <div class="transaction-adjustment-stock">
                <h3><?= $operation === 'cancel' ? 'Suku Cadang dan Alokasi Asal' : 'Alokasi Asal' ?></h3>
                <div data-adjustment-origins></div>
            </div>
        <?php endif; ?>
        <?php if ($operation === 'cancel'): ?>
            <div class="field"><label for="cancel-agreement">Refund disepakati (Rp)</label>
                <input id="cancel-agreement" name="refund_disepakati" inputmode="decimal" value="0" autocomplete="off" required></div>
            <p class="transaction-notice">Pembatalan mengunci transaksi dan tidak dapat dibuka kembali melalui alur biasa.</p>
        <?php endif; ?>
        <?php if ($operation === 'cancel' || $operation === 'refund'): ?>
            <dl class="transaction-facts payment-preview">
                <?php if ($operation === 'cancel'): ?>
                    <div><dt>Perkiraan HPP neto</dt><dd data-adjustment-cost>—</dd></div>
                    <div><dt>Pembayaran yang dipertahankan</dt><dd data-adjustment-retained>—</dd></div>
                <?php endif; ?>
                <div><dt>Perkiraan sisa kewajiban refund</dt><dd data-adjustment-remaining>—</dd></div>
            </dl>
        <?php endif; ?>
        <label class="choice transaction-adjustment-check"><input type="checkbox" name="konfirmasi" required> <?= View::e($confirmation) ?></label>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => $id, 'title' => $title, 'body' => ob_get_clean(),
    'action' => ['label' => $submit, 'type' => 'submit', 'form' => $id . '-form', 'variant' => $operation === 'cancel' ? 'danger' : 'primary',
        'loadingLabel' => 'Menyimpan…', 'controls' => ['adjustment-submit' => ''], 'disabled' => true],
]);
