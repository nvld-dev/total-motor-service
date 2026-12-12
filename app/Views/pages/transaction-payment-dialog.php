<?php
declare(strict_types=1);

use App\Helpers\View;

ob_start();
?>
<form id="transaction-payment-form" class="payment-form" novalidate>
    <dl class="transaction-facts" aria-label="Tagihan terkini">
        <div><dt>Nomor nota</dt><dd data-payment-value="no_nota"></dd></div>
        <?php if ($customer !== null): ?><div><dt>Pelanggan</dt><dd><?= View::e($customer) ?></dd></div><?php endif; ?>
        <div><dt>Total transaksi</dt><dd data-payment-value="total"></dd></div>
        <div><dt>Sudah dibayar</dt><dd data-payment-value="total_pembayaran"></dd></div>
        <div><dt>Sisa tagihan</dt><dd data-payment-value="sisa_tagihan"></dd></div>
    </dl>
    <p class="caption" data-payment-loading role="status" hidden>Memuat saldo terkini…</p>
    <p class="field-error" data-payment-error role="alert" tabindex="-1" hidden></p>
    <button class="button button--secondary" type="button" data-payment-refresh hidden>Muat Saldo Terbaru</button>
    <fieldset data-payment-fields disabled>
        <div class="field">
            <label for="payment-method">Metode pembayaran</label>
            <select id="payment-method" name="metode">
                <option value="tunai">Tunai</option>
                <option value="transfer">Transfer</option>
            </select>
        </div>
        <div class="payment-amount-row">
            <div class="field">
                <label for="payment-amount">Nominal pembayaran (Rp)</label>
                <input id="payment-amount" name="jumlah" inputmode="decimal" autocomplete="off" aria-describedby="payment-amount-error payment-fractional">
                <span class="field-error" id="payment-amount-error" data-payment-field-error="jumlah" hidden></span>
            </div>
            <button class="button button--secondary" type="button" data-payment-full>Bayar Lunas</button>
        </div>
        <p class="caption" id="payment-fractional" hidden>Sisa tagihan mengandung pecahan. Masukkan nominal rupiah utuh sesuai batas saldo.</p>
        <div class="field" data-payment-cash>
            <label for="payment-received">Uang diterima (Rp)</label>
            <input id="payment-received" name="uang_diterima" inputmode="decimal" autocomplete="off" aria-describedby="payment-received-error">
            <span class="field-error" id="payment-received-error" data-payment-field-error="uang_diterima" hidden></span>
        </div>
        <p class="transaction-notice" data-payment-transfer hidden>Pastikan dana transfer sudah diterima sebelum menyimpan pembayaran.</p>
        <div class="field">
            <label for="payment-note">Keterangan <span class="caption">(opsional)</span></label>
            <textarea id="payment-note" name="keterangan" rows="2" maxlength="500" autocomplete="off" aria-describedby="payment-note-error"></textarea>
            <span class="field-error" id="payment-note-error" data-payment-field-error="keterangan" hidden></span>
        </div>
        <dl class="transaction-facts payment-preview" aria-label="Perkiraan setelah pembayaran">
            <div data-payment-change-row><dt>Perkiraan kembalian</dt><dd data-payment-change>—</dd></div>
            <div><dt>Perkiraan sisa tagihan</dt><dd data-payment-remaining>—</dd></div>
            <div><dt>Perkiraan status</dt><dd data-payment-status>—</dd></div>
        </dl>
    </fieldset>
    <p class="caption">Jika hasil pembayaran sebelumnya belum diketahui dan tab asal hilang, periksa Riwayat Pembayaran sebelum mencatat lagi.</p>
</form>
<?php
$body = ob_get_clean();
View::render('components/dialog', [
    'id' => 'transaction-payment-dialog', 'title' => 'Catat Pembayaran', 'body' => $body,
    'action' => ['label' => 'Simpan Pembayaran', 'type' => 'submit', 'form' => 'transaction-payment-form',
        'loadingLabel' => 'Menyimpan…', 'controls' => ['payment-submit' => ''], 'disabled' => true],
]);
