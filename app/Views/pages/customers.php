<?php
declare(strict_types=1);

use App\Helpers\View;

$add = [
    'label' => 'Tambah Pelanggan', 'icon' => 'plus',
    'controls' => ['open-dialog' => 'customer-form-dialog', 'customer-action' => 'create'],
];
View::render('components/page-header', [
    'title' => 'Data Pelanggan',
    'description' => 'Kelola informasi pelanggan bengkel.',
    'action' => $add,
]);
?>
<div id="customer-refresh-error" hidden>
    <?php View::render('components/alert', [
        'tone' => 'warning', 'title' => 'Daftar pelanggan belum dapat diperbarui.',
        'message' => 'Muat ulang halaman untuk melihat data terbaru.', 'urgent' => true,
    ]); ?>
    <button class="button button--secondary" type="button" data-customer-reload>Muat Ulang</button>
</div>
<p id="customer-results-status" class="sr-only" role="status"></p>
<div id="customer-results" class="customer-results">
    <?php View::render('pages/customers-data', $listing); ?>
</div>
<?php
View::render('pages/customer-dialogs');
