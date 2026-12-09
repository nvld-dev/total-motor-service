<?php
declare(strict_types=1);

use App\Helpers\View;

$feedback = '<p class="field-error service-item-feedback" role="alert" data-service-item-error hidden></p>';
$loading = '<div data-service-item-loading hidden>' . View::capture('components/data-state', [
    'state' => 'loading', 'title' => 'Memuat data jasa servis',
]) . '</div>';

ob_start();
?>
<?= $loading . $feedback ?>
<form id="service-item-form" class="customer-form" method="dialog" novalidate>
    <fieldset>
        <?php View::render('components/field', [
            'id' => 'service-item-nama_jasa', 'name' => 'nama_jasa', 'label' => 'Nama Jasa Servis',
            'required' => true, 'inlineValidation' => true, 'autocomplete' => 'off',
        ]); ?>
        <?php View::render('components/field', [
            'id' => 'service-item-harga', 'name' => 'harga', 'label' => 'Harga Jasa (Rp)', 'type' => 'currency',
            'prefix' => 'Rp', 'required' => true, 'inlineValidation' => true, 'placeholder' => 'Contoh 75000',
            'allowFraction' => true,
        ]); ?>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'service-item-form-dialog', 'title' => 'Tambah Jasa Servis', 'body' => ob_get_clean(),
    'action' => ['label' => 'Simpan', 'loadingLabel' => 'Menyimpan…', 'type' => 'submit', 'form' => 'service-item-form'],
]);
View::render('components/dialog', [
    'id' => 'service-item-detail-dialog', 'title' => 'Detail Jasa Servis',
    'body' => $loading . $feedback . '<div data-service-item-detail></div>',
]);
View::render('components/confirmation', [
    'id' => 'service-item-confirmation', 'title' => 'Konfirmasi perubahan jasa servis', 'message' => '',
    'extra' => $loading . $feedback . '<form id="service-item-confirm-form" method="dialog"></form>',
    'action' => ['label' => 'Konfirmasi', 'loadingLabel' => 'Memproses…', 'type' => 'submit', 'form' => 'service-item-confirm-form'],
]);
