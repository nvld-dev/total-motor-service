<?php
declare(strict_types=1);

use App\Helpers\View;

$feedback = '<p class="field-error" role="alert" data-customer-error hidden></p>';
$loading = View::capture('components/data-state', [
    'state' => 'loading', 'title' => 'Memuat data pelanggan',
]);

ob_start();
?>
<div data-customer-loading hidden><?= $loading ?></div>
<?= $feedback ?>
<form id="customer-form" class="customer-form" method="dialog" novalidate>
    <fieldset>
        <?php foreach ([
            ['name' => 'nama_pelanggan', 'label' => 'Nama Pelanggan', 'required' => true, 'autocomplete' => 'name'],
            ['name' => 'no_whatsapp', 'label' => 'Nomor WhatsApp', 'required' => true, 'type' => 'tel',
                'autocomplete' => 'tel', 'placeholder' => '08…, 62…, atau +62…'],
            ['name' => 'alamat', 'label' => 'Alamat', 'type' => 'textarea'],
        ] as $field): ?>
            <?php View::render('components/field', $field + ['id' => 'customer-' . $field['name'], 'inlineValidation' => true]); ?>
        <?php endforeach; ?>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'customer-form-dialog', 'title' => 'Tambah Pelanggan', 'body' => ob_get_clean(),
    'action' => ['label' => 'Simpan', 'loadingLabel' => 'Menyimpan…', 'type' => 'submit', 'form' => 'customer-form'],
]);
View::render('components/dialog', [
    'id' => 'customer-detail-dialog', 'title' => 'Detail Pelanggan',
    'body' => '<div data-customer-loading hidden>' . $loading . '</div>' . $feedback . '<div data-customer-detail></div>',
]);
View::render('components/confirmation', [
    'id' => 'customer-confirmation', 'title' => 'Konfirmasi perubahan pelanggan', 'message' => '',
    'extra' => '<div data-customer-loading hidden>' . $loading . '</div>' . $feedback . '<form id="customer-confirm-form" method="dialog"></form>',
    'action' => ['label' => 'Konfirmasi', 'loadingLabel' => 'Memproses…', 'type' => 'submit', 'form' => 'customer-confirm-form'],
]);
