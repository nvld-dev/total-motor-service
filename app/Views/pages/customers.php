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
<div id="customer-results" class="master-listing">
    <?php View::render('pages/customers-data', $listing); ?>
</div>
<?php
View::render('pages/customer-dialogs');
