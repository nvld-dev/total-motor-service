<?php
declare(strict_types=1);

use App\Helpers\View;
use App\Models\Inventory;

ob_start();
?>
<p class="field-error inventory-receipt-feedback" role="alert" data-receipt-error hidden></p>
<p role="status" class="caption" data-receipt-state hidden></p>
<form id="inventory-receipt-form" class="customer-form inventory-receipt-form" method="dialog" novalidate>
    <fieldset disabled>
        <?php View::render('components/searchable-selector', [
            'id' => 'receipt-part', 'label' => 'Suku Cadang', 'name' => 'id_sparepart', 'placeholder' => 'Cari kode atau nama',
            'marker' => 'inventory',
        ]); ?>
        <dl class="customer-detail-values inventory-preview" data-receipt-part hidden>
            <?php foreach ([
                'kode_sparepart' => 'Kode', 'nama_sparepart' => 'Nama Suku Cadang', 'satuan' => 'Satuan',
                'stok' => 'Stok Saat Ini', 'harga_beli' => 'Harga Beli Terbaru', 'harga_jual' => 'Harga Jual Berlaku',
            ] as $key => $label): ?>
                <div><dt><?= View::e($label) ?></dt><dd data-part-field="<?= View::e($key) ?>"></dd></div>
            <?php endforeach; ?>
        </dl>
        <?php View::render('components/field', [
            'id' => 'receipt-source', 'name' => 'sumber_mutasi', 'label' => 'Sumber Penerimaan',
            'type' => 'select', 'required' => true, 'inlineValidation' => true,
            'options' => ['' => 'Pilih sumber', 'stok_awal' => Inventory::SOURCES['stok_awal'], 'pembelian' => Inventory::SOURCES['pembelian']],
        ]); ?>
        <p class="caption" data-opening-note hidden>Stok awal hanya dapat dicatat sebelum mutasi pertama SKU dan tidak tercatat sebagai kas keluar.</p>
        <div class="form-grid">
            <?php View::render('components/field', [
                'id' => 'receipt-quantity', 'name' => 'jumlah', 'label' => 'Jumlah', 'type' => 'number',
                'required' => true, 'inlineValidation' => true,
            ]); ?>
            <?php View::render('components/field', [
                'id' => 'receipt-cost', 'name' => 'harga_beli', 'label' => 'Harga Modal per Unit', 'type' => 'currency',
                'prefix' => 'Rp', 'allowFraction' => true, 'required' => true, 'inlineValidation' => true,
            ]); ?>
            <div data-receipt-payment hidden>
                <?php View::render('components/field', [
                    'id' => 'receipt-payment', 'name' => 'metode_pembayaran', 'label' => 'Metode Pembayaran',
                    'type' => 'select', 'required' => true, 'inlineValidation' => true, 'options' => ['' => 'Pilih metode'] + Inventory::PAYMENTS,
                ]); ?>
            </div>
            <div>
                <?php View::render('components/field', [
                    'id' => 'receipt-date', 'name' => 'tanggal', 'label' => 'Tanggal dan Waktu (WIB)', 'type' => 'datetime-local',
                    'inlineValidation' => true,
                ]); ?>
                <p class="caption">Kosongkan untuk memakai waktu pencatatan.</p>
            </div>
        </div>
        <?php View::render('components/field', [
            'id' => 'receipt-note', 'name' => 'keterangan', 'label' => 'Keterangan', 'type' => 'textarea', 'inlineValidation' => true,
        ]); ?>
        <dl class="customer-detail-values inventory-preview">
            <div><dt>Total Nilai Penerimaan</dt><dd data-receipt-total>—</dd></div>
            <div><dt>Perkiraan Stok Setelah Penerimaan</dt><dd data-receipt-stock>—</dd></div>
        </dl>
        <p class="caption">Harga jual tetap mengikuti harga yang berlaku di Data Suku Cadang.</p>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'inventory-receipt-dialog', 'title' => 'Stok Masuk', 'body' => ob_get_clean(),
    'action' => ['label' => 'Simpan', 'loadingLabel' => 'Menyimpan…', 'type' => 'submit', 'form' => 'inventory-receipt-form', 'disabled' => true],
]);
