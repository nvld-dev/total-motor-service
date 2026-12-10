<?php
declare(strict_types=1);

use App\Helpers\View;

$history = $listing['history'];
View::render('components/page-header', [
    'title' => $history ? 'Riwayat Harga' : 'Pengelolaan Harga',
    'description' => $history ? 'Telusuri perubahan harga beli dan jual suku cadang.'
        : 'Kelola harga jual dan pantau perubahan harga suku cadang.',
    'action' => $history
        ? ['label' => 'Pengelolaan Harga', 'icon' => 'tags', 'href' => '/pengelolaan-harga']
        : ['label' => 'Riwayat Harga', 'icon' => 'history', 'href' => '/pengelolaan-harga/riwayat'],
]);
?>
<div id="price-results" class="master-listing">
    <?php View::render('pages/prices-data', $listing); ?>
</div>
<?php
View::render('components/dialog', [
    'id' => 'price-detail-dialog',
    'title' => $history ? 'Detail Perubahan Harga' : 'Detail Harga',
    'body' => View::capture('pages/price-loading', []) . '<p class="field-error" data-price-error role="alert" hidden></p>
        <div data-price-record aria-live="polite"></div>',
]);
if ($history) {
    return;
}
ob_start();
View::render('pages/price-loading');
?>
<p class="field-error" data-price-error role="alert" hidden></p>
<div data-price-record aria-live="polite"></div>
<form id="price-form" class="customer-form" novalidate hidden>
    <fieldset class="customer-form-fields">
        <?php View::render('components/field', [
            'id' => 'price-harga_jual', 'name' => 'harga_jual', 'label' => 'Harga Jual Baru', 'prefix' => 'Rp',
            'type' => 'currency', 'allowFraction' => true, 'required' => true, 'inlineValidation' => true,
            'autocomplete' => 'off', 'placeholder' => 'Contoh 125.000',
        ]); ?>
        <?php View::render('components/field', [
            'id' => 'price-keterangan', 'name' => 'keterangan', 'label' => 'Keterangan (opsional)',
            'type' => 'textarea', 'inlineValidation' => true,
        ]); ?>
        <dl class="customer-detail-values price-preview" aria-label="Pratinjau perubahan harga">
            <?php foreach (['lama' => 'Harga Jual Lama', 'baru' => 'Harga Jual Baru', 'perubahan' => 'Selisih Perubahan',
                'estimasi' => 'Estimasi Selisih terhadap Harga Beli'] as $key => $label): ?>
                <div><dt><?= View::e($label) ?></dt><dd data-price-preview="<?= View::e($key) ?>">—</dd></div>
            <?php endforeach; ?>
        </dl>
        <div class="price-warning" data-price-warning hidden>
            <p>Harga jual baru di bawah harga beli terbaru.</p>
            <?php View::render('components/choice', [
                'name' => 'confirmed_cost', 'label' => 'Saya menyetujui harga jual di bawah harga beli terbaru.',
            ]); ?>
        </div>
    </fieldset>
</form>
<?php
View::render('components/dialog', [
    'id' => 'price-edit-dialog', 'title' => 'Ubah Harga Jual', 'body' => ob_get_clean(),
    'action' => ['label' => 'Simpan Perubahan', 'type' => 'submit', 'form' => 'price-form',
        'loadingLabel' => 'Menyimpan', 'disabled' => true],
]);
