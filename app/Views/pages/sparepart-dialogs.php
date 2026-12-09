<?php
declare(strict_types=1);

use App\Helpers\View;

$feedback = '<p class="field-error sparepart-feedback" role="alert" data-sparepart-error hidden></p>';
$loading = '<div data-sparepart-loading hidden>' . View::capture('components/data-state', [
    'state' => 'loading', 'title' => 'Memuat data suku cadang',
]) . '</div>';

ob_start();
?>
<?= $loading . $feedback ?>
<form id="sparepart-form" class="customer-form" method="dialog" novalidate>
    <fieldset>
        <?php foreach ([
            ['name' => 'kode_sparepart', 'label' => 'Kode Suku Cadang', 'required' => true, 'autocomplete' => 'off'],
            ['name' => 'nama_sparepart', 'label' => 'Nama Suku Cadang', 'required' => true],
            ['name' => 'kategori', 'label' => 'Kategori'],
            ['name' => 'satuan', 'label' => 'Satuan', 'required' => true, 'placeholder' => 'Contoh pcs atau liter'],
        ] as $field): ?>
            <?php View::render('components/field', $field + ['id' => 'sparepart-' . $field['name'], 'inlineValidation' => true]); ?>
        <?php endforeach; ?>
        <div data-sparepart-initial>
            <?php View::render('components/field', [
                'id' => 'sparepart-harga_jual', 'name' => 'harga_jual', 'label' => 'Harga Jual Awal', 'type' => 'currency',
                'prefix' => 'Rp', 'required' => true, 'inlineValidation' => true, 'placeholder' => 'Contoh 75000',
            ]); ?>
            <p class="caption sparepart-note">Stok awal dicatat melalui modul Persediaan.</p>
        </div>
        <p class="caption" data-sparepart-edit-note hidden>Pengelolaan stok dilakukan melalui Persediaan dan perubahan harga melalui Pengelolaan Harga.</p>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'sparepart-form-dialog', 'title' => 'Tambah Suku Cadang', 'body' => ob_get_clean(),
    'action' => ['label' => 'Simpan', 'loadingLabel' => 'Menyimpan…', 'type' => 'submit', 'form' => 'sparepart-form'],
]);
View::render('components/dialog', [
    'id' => 'sparepart-detail-dialog', 'title' => 'Detail Suku Cadang',
    'body' => $loading . $feedback . '<div data-sparepart-detail></div>',
]);
View::render('components/confirmation', [
    'id' => 'sparepart-confirmation', 'title' => 'Konfirmasi perubahan suku cadang', 'message' => '',
    'extra' => $loading . $feedback . '<form id="sparepart-confirm-form" method="dialog"></form>',
    'action' => ['label' => 'Konfirmasi', 'loadingLabel' => 'Memproses…', 'type' => 'submit', 'form' => 'sparepart-confirm-form'],
]);
