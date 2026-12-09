<?php
declare(strict_types=1);

use App\Helpers\View;

$addVehicle = [
    'label' => 'Tambah Kendaraan', 'icon' => 'plus',
    'controls' => ['open-dialog' => 'vehicle-form-dialog', 'vehicle-action' => 'create'],
];
View::render('components/page-header', [
    'title' => 'Data Kendaraan',
    'description' => 'Kelola informasi kendaraan pelanggan bengkel.',
    'action' => $addVehicle,
]);
?>
<div id="vehicle-results" class="master-listing">
    <?php View::render('pages/vehicles-data', $listing); ?>
</div>
<?php
View::render('pages/vehicle-dialogs', compact('maximumYear'));
