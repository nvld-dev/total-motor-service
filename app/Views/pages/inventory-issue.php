<?php
declare(strict_types=1);

use App\Helpers\View;

ob_start();
?>
<p class="field-error" role="alert" data-issue-error hidden></p>
<p class="caption" role="status" data-issue-state hidden></p>
<form id="inventory-issue-form" class="customer-form" method="dialog" novalidate>
    <fieldset disabled>
        <p class="caption" id="inventory-issue-description">Pengeluaran manual digunakan untuk barang di luar penjualan, seperti barang rusak, hilang, atau dipakai bengkel. Tanggal dan waktu dicatat otomatis dalam WIB.</p>
        <?php View::render('components/searchable-selector', [
            'id' => 'issue-part', 'label' => 'Suku Cadang', 'name' => 'id_sparepart', 'placeholder' => 'Cari kode atau nama',
            'marker' => 'inventory',
        ]); ?>
        <dl class="customer-detail-values inventory-preview" data-issue-part hidden>
            <?php foreach ([
                'kode_sparepart' => 'Kode', 'nama_sparepart' => 'Nama Suku Cadang', 'satuan' => 'Satuan',
                'is_active' => 'Status SKU', 'stok' => 'Stok Tersedia',
            ] as $key => $label): ?>
                <div><dt><?= View::e($label) ?></dt><dd data-part-field="<?= View::e($key) ?>"></dd></div>
            <?php endforeach; ?>
        </dl>
        <?php View::render('components/field', [
            'id' => 'issue-quantity', 'name' => 'jumlah', 'label' => 'Jumlah Keluar', 'type' => 'number',
            'required' => true, 'inlineValidation' => true,
        ]); ?>
        <?php View::render('components/field', [
            'id' => 'issue-note', 'name' => 'keterangan', 'label' => 'Keterangan', 'type' => 'textarea',
            'required' => true, 'inlineValidation' => true,
        ]); ?>
        <section class="inventory-issue-estimate" aria-live="polite" data-issue-estimate hidden>
            <h3>Estimasi Pengeluaran FIFO</h3>
            <p class="caption">Stok diperkirakan diambil dari batch tertua yang masih tersedia. Ketersediaan diperiksa kembali saat disimpan.</p>
            <ul data-issue-lines></ul>
            <dl class="customer-detail-values inventory-preview">
                <div><dt>Jumlah Keluar</dt><dd data-issue-quantity></dd></div>
                <div><dt>Perkiraan Stok Tersisa</dt><dd data-issue-remaining></dd></div>
                <div><dt>Estimasi Biaya FIFO</dt><dd data-issue-total></dd></div>
            </dl>
        </section>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'inventory-issue-dialog', 'title' => 'Stok Keluar', 'body' => ob_get_clean(), 'descriptionId' => 'inventory-issue-description',
    'action' => ['label' => 'Simpan', 'loadingLabel' => 'Menyimpan…', 'type' => 'submit', 'form' => 'inventory-issue-form', 'disabled' => true],
]);
