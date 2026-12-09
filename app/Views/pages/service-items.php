<?php
declare(strict_types=1);

use App\Helpers\View;

$add = [
    'label' => 'Tambah Jasa Servis', 'icon' => 'plus',
    'controls' => ['open-dialog' => 'service-item-form-dialog', 'service-item-action' => 'create'],
];
View::render('components/page-header', [
    'title' => 'Data Jasa Servis',
    'description' => 'Kelola jenis dan harga jasa servis bengkel.',
    'action' => $add,
]);
?>
<div id="service-item-results" class="master-listing">
    <?php View::render('pages/service-items-data', $listing); ?>
</div>
<?php View::render('pages/service-item-dialogs'); ?>
