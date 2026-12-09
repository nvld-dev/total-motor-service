<?php
declare(strict_types=1);

use App\Helpers\View;

$feedback = '<p class="field-error vehicle-form-feedback" role="alert" data-vehicle-error hidden></p>';
$loading = '<div data-vehicle-loading hidden>' . View::capture('components/data-state', [
    'state' => 'loading', 'title' => 'Memuat data kendaraan',
]) . '</div>';

ob_start();
?>
<form id="vehicle-form" class="customer-form" method="dialog" novalidate hidden>
    <fieldset>
        <div data-owner-selector-wrap>
            <?php View::render('components/customer-selector', ['id' => 'vehicle-owner', 'label' => 'Pemilik Kendaraan']); ?>
        </div>
        <dl class="customer-detail-values" hidden data-edit-owner>
            <div><dt>Pemilik saat ini</dt><dd data-owner-name></dd></div>
        </dl>
        <?php foreach ([
            ['name' => 'no_polisi', 'label' => 'Nomor Polisi', 'required' => true, 'placeholder' => 'Contoh B 1234 XYZ'],
            ['name' => 'merek', 'label' => 'Merek', 'required' => true],
            ['name' => 'model', 'label' => 'Model', 'required' => true],
            ['name' => 'tahun', 'label' => 'Tahun', 'type' => 'number', 'placeholder' => '1901–' . $maximumYear],
        ] as $field): ?>
            <?php View::render('components/field', $field + ['id' => 'vehicle-' . $field['name'], 'inlineValidation' => true]); ?>
        <?php endforeach; ?>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'vehicle-form-dialog', 'title' => 'Tambah Kendaraan', 'body' => $loading . $feedback . ob_get_clean(),
    'action' => ['label' => 'Simpan', 'loadingLabel' => 'Menyimpan…', 'type' => 'submit', 'form' => 'vehicle-form'],
]);
View::render('components/dialog', [
    'id' => 'vehicle-detail-dialog', 'title' => 'Detail Kendaraan',
    'body' => $loading . $feedback . '<div data-vehicle-detail></div>',
]);

ob_start();
?>
<form id="vehicle-transfer-form" class="customer-form" method="dialog" novalidate hidden>
    <fieldset>
        <dl class="customer-detail-values">
            <div><dt>Nomor Polisi</dt><dd data-vehicle-plate></dd></div>
            <div><dt>Kendaraan</dt><dd data-vehicle-name></dd></div>
            <div><dt>Pemilik saat ini</dt><dd data-owner-name></dd></div>
        </dl>
        <?php View::render('components/customer-selector', ['id' => 'transfer-owner', 'label' => 'Pemilik Baru']); ?>
        <?php View::render('components/alert', [
            'tone' => 'warning', 'title' => 'Jadwal servis lama',
            'message' => 'Perpindahan kepemilikan tidak mengubah riwayat transaksi sebelumnya. Jadwal servis aktif milik kendaraan akan dinonaktifkan untuk mencegah pengingat dikirim kepada pemilik lama.',
        ]); ?>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'vehicle-transfer-dialog', 'title' => 'Pindah Pemilik Kendaraan', 'body' => $loading . $feedback . ob_get_clean(),
    'action' => ['label' => 'Konfirmasi Pindah Pemilik', 'loadingLabel' => 'Memproses…', 'type' => 'submit', 'form' => 'vehicle-transfer-form'],
]);
View::render('components/confirmation', [
    'id' => 'vehicle-confirmation', 'title' => 'Konfirmasi perubahan kendaraan', 'message' => '',
    'extra' => $loading . $feedback . '<form id="vehicle-confirm-form" method="dialog"></form>',
    'action' => ['label' => 'Konfirmasi', 'loadingLabel' => 'Memproses…', 'type' => 'submit', 'form' => 'vehicle-confirm-form'],
]);
