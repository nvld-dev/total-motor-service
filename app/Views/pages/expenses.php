<?php
declare(strict_types=1);

use App\Helpers\View;
use App\Services\ExpenseService;

View::render('components/page-header', [
    'title' => 'Pengeluaran',
    'action' => ['label' => 'Tambah Pengeluaran', 'icon' => 'plus', 'controls' => [
        'open-dialog' => 'expense-dialog', 'expense-form' => '',
    ]],
]);
?>
<div id="expense-results" class="master-listing">
    <?php View::render('pages/expenses-data', $listing); ?>
</div>
<?php ob_start(); ?>
<div data-expense-loading role="status" hidden>
    <span class="spinner" aria-hidden="true"><?php View::icon('loader-circle', 18); ?></span>
    Memuat formulir
</div>
<p class="field-error" data-expense-error role="alert" hidden></p>
<form id="expense-form" class="customer-form" novalidate hidden>
    <fieldset class="customer-form-fields">
        <?php foreach ([
            ['name' => 'nama_pengeluaran', 'label' => 'Nama Pengeluaran'],
            ['name' => 'kategori', 'label' => 'Kategori'],
            ['name' => 'tanggal', 'label' => 'Tanggal (WIB)', 'type' => 'date'],
            ['name' => 'jumlah', 'label' => 'Nominal', 'type' => 'currency', 'prefix' => 'Rp',
                'allowFraction' => true, 'placeholder' => 'Contoh 125.000'],
            ['name' => 'metode', 'label' => 'Metode Pembayaran', 'type' => 'select',
                'options' => ['' => 'Pilih metode'] + ExpenseService::METHODS],
            ['name' => 'keterangan', 'label' => 'Keterangan (opsional)', 'type' => 'textarea', 'required' => false],
        ] as $field): ?>
            <?php View::render('components/field', $field + ['id' => 'expense-field-' . $field['name'],
                'required' => true, 'inlineValidation' => true, 'autocomplete' => 'off']); ?>
        <?php endforeach; ?>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'expense-dialog', 'title' => 'Tambah Pengeluaran', 'body' => ob_get_clean(),
    'action' => ['label' => 'Simpan', 'type' => 'submit', 'form' => 'expense-form', 'loadingLabel' => 'Menyimpan', 'disabled' => true],
]);
