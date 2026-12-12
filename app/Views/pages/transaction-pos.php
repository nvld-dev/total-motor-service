<?php
declare(strict_types=1);

use App\Helpers\View;

$header = $record['transaksi'] ?? null;
$id = $header['id_transaksi'] ?? null;
$retail = $kind === 'retail';
$kindName = ucfirst($kind);
$back = $id === null ? '/transaksi' : '/transaksi/detail?id_transaksi=' . $id;
View::render('components/page-header', [
    'title' => $id === null ? "Transaksi $kindName Baru" : "Edit Transaksi $kindName",
    'description' => $header['no_nota'] ?? ($retail ? 'Tambahkan suku cadang untuk penjualan retail.' : 'Pilih pelanggan, kendaraan, dan item servis.'),
    'secondaryAction' => ['label' => 'Kembali', 'href' => $back, 'icon' => 'arrow-left', 'variant' => 'secondary'],
]);
View::render('components/transaction-recovery', compact('accountId'));
$initial = $record === null ? null : [
    'versi' => $record['versi'], 'id' => $id, 'items' => $record['items'], 'stok' => $record['stok'],
    'diskon' => $header['tipe_diskon'], 'nilai' => $header['nilai_diskon'],
];
?>
<form class="transaction-pos" data-transaction-pos="<?= View::e($kind) ?>" data-initial="<?= View::e(json_encode($initial, JSON_THROW_ON_ERROR)) ?>" novalidate>
    <fieldset class="transaction-pos-fields" data-operation-fields disabled>
        <div class="transaction-stack">
            <section class="card transaction-panel" aria-labelledby="transaction-identities">
                <h2 id="transaction-identities"><?= $retail ? 'Pelanggan' : 'Pelanggan dan Kendaraan' ?></h2>
                <?php if ($header !== null): ?>
                    <dl class="transaction-facts">
                        <div><dt>Pelanggan</dt><dd><?= View::e($header['nama_pelanggan'] ?? 'Tanpa Pelanggan') ?></dd></div>
                        <?php if (!$retail): ?><div><dt>Nomor polisi</dt><dd><?= View::e(View::plate($header['no_polisi'])) ?></dd></div><?php endif; ?>
                    </dl>
                <?php else: ?>
                    <?php View::render('components/customer-selector', ['id' => 'pos-customer', 'label' => $retail ? 'Pelanggan (opsional)' : 'Pelanggan',
                        'customerLink' => false, 'required' => !$retail]); ?>
                    <?php if ($retail): ?>
                        <button class="button button--secondary" type="button" data-clear-customer>Tanpa Pelanggan</button>
                        <p class="caption">Transaksi yang belum lunas hanya dapat diselesaikan untuk pelanggan terdaftar.</p>
                    <?php else: ?>
                        <?php View::render('components/searchable-selector', [
                            'id' => 'pos-vehicle', 'name' => 'id_kendaraan', 'label' => 'Kendaraan', 'marker' => 'transaction',
                            'placeholder' => 'Cari nomor polisi, merek, atau model', 'disabled' => true,
                        ]); ?>
                        <div class="transaction-master-links">
                            <a href="/pelanggan" target="_blank" rel="noopener">Buka Data Pelanggan</a>
                            <a href="/kendaraan" target="_blank" rel="noopener">Buka Data Kendaraan</a>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
            <section class="card transaction-panel" aria-labelledby="transaction-items">
                <h2 id="transaction-items">Pilih Item</h2>
                <?php if ($retail): ?>
                    <div class="field">
                        <label for="pos-barcode">Barcode atau kode SKU</label>
                        <div class="transaction-scan">
                            <input type="text" id="pos-barcode" autocomplete="off" spellcheck="false" placeholder="Pindai atau ketik kode SKU">
                            <button type="button" class="button button--secondary" data-scan>Tambahkan</button>
                        </div>
                        <p class="caption" role="status" data-scan-status></p>
                        <ul class="field-error" aria-live="polite" data-scan-errors></ul>
                    </div>
                <?php else: ?>
                    <fieldset id="pos-item-type" class="transaction-item-type">
                        <legend>Jenis item</legend>
                        <div class="transaction-item-segments">
                            <label>
                                <input class="sr-only" type="radio" name="item_type" value="jasa" checked>
                                <span><?php View::icon('wrench', 17); ?> Jasa</span>
                            </label>
                            <label>
                                <input class="sr-only" type="radio" name="item_type" value="sparepart">
                                <span><?php View::icon('package', 17); ?> Suku Cadang</span>
                            </label>
                        </div>
                    </fieldset>
                <?php endif; ?>
                <?php View::render('components/searchable-selector', [
                    'id' => 'pos-item', 'name' => 'item_lookup', 'label' => 'Cari dan tambahkan item',
                    'marker' => 'transaction', 'placeholder' => $retail ? 'Cari kode atau nama suku cadang' : 'Cari nama jasa', 'required' => false,
                ]); ?>
                <p class="caption" data-stock-note <?= $retail ? '' : 'hidden' ?>>Jumlah rencana boleh melebihi stok saat ini. Stok diperiksa saat <?= $retail ? 'barang diserahkan' : 'pemakaian dicatat' ?>.</p>
            </section>
            <section class="card transaction-panel" aria-labelledby="transaction-cart">
                <h2 id="transaction-cart">Keranjang</h2>
                <p class="caption" data-cart-empty><?= $retail ? 'Pindai atau pilih suku cadang untuk mengisi keranjang.' : 'Pilih jasa atau suku cadang untuk menambah item servis.' ?></p>
                <ul class="transaction-cart" data-cart></ul>
                <?php if ($retail): ?><p class="caption" data-stock-shortage role="status"></p><?php endif; ?>
                <p class="field-error" data-cart-error role="alert" hidden></p>
                <template data-cart-line>
                    <li class="transaction-cart-line">
                        <div><strong data-line-name></strong><p class="caption" data-line-description></p></div>
                        <div class="transaction-quantity">
                            <button class="button button--icon" type="button" data-quantity-step="-1"><?php View::icon('minus', 17); ?></button>
                            <input class="transaction-number" inputmode="numeric" maxlength="10" value="1" data-quantity>
                            <button class="button button--icon" type="button" data-quantity-step="1"><?php View::icon('plus', 17); ?></button>
                        </div>
                        <output class="transaction-money" data-line-total></output>
                        <button class="button button--icon" type="button" data-remove-line><?php View::icon('trash-2', 17); ?></button>
                    </li>
                </template>
            </section>
        </div>
        <div class="transaction-summary-column">
            <section class="card transaction-panel transaction-summary" aria-labelledby="transaction-summary">
                <h2 id="transaction-summary">Ringkasan Transaksi</h2>
                <div class="transaction-discount">
                    <?php View::render('components/field', [
                        'type' => 'select', 'id' => 'pos-discount-type', 'name' => 'tipe_diskon', 'label' => 'Diskon',
                        'options' => ['' => 'Tanpa Diskon', 'nominal' => 'Nominal', 'persen' => 'Persentase'],
                    ]); ?>
                    <div class="field" data-discount-value hidden>
                        <label for="pos-discount-value" data-discount-label>Nilai Diskon</label>
                        <div class="field-control field-control--adorned">
                            <span class="field-prefix" aria-hidden="true" data-discount-prefix>Rp</span>
                            <input id="pos-discount-value" name="nilai_diskon" inputmode="decimal" maxlength="20"
                                autocomplete="off" aria-describedby="pos-discount-value-error" placeholder="0">
                        </div>
                        <p class="field-error" id="pos-discount-value-error" data-discount-error hidden></p>
                    </div>
                </div>
                <dl class="transaction-totals" aria-live="polite">
                    <div><dt>Jumlah item</dt><dd data-summary-items>0</dd></div>
                    <div><dt>Subtotal</dt><dd data-summary-subtotal>Rp0</dd></div>
                    <div><dt>Diskon</dt><dd data-summary-discount>Rp0</dd></div>
                    <div><dt>Total Transaksi</dt><dd data-summary-total>Rp0</dd></div>
                </dl>
                <p class="field-error" tabindex="-1" data-pos-error role="alert" hidden></p>
                <?php if ($id !== null): ?>
                    <p data-pos-stale hidden><a href="<?= View::e($back) ?>" target="_blank" rel="noopener">Lihat detail terbaru di tab baru</a></p>
                <?php endif; ?>
                <?php View::render('components/button', [
                    'label' => 'Simpan Transaksi', 'loadingLabel' => 'Menyimpan…', 'type' => 'submit',
                    'controls' => ['pos-save' => ''], 'disabled' => true,
                ]); ?>
            </section>
        </div>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'transaction-price-conflict', 'title' => 'Harga Item Berubah',
    'body' => '<p data-price-comparison></p><p>Gunakan harga terbaru untuk memperbarui ringkasan. Tinjau total sebelum menyimpan kembali.</p>',
    'action' => ['label' => 'Gunakan Harga Terbaru', 'controls' => ['accept-transaction-price' => '']],
]);
?>
