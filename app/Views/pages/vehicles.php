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
<div id="vehicle-refresh-error" hidden>
    <?php View::render('components/alert', [
        'tone' => 'warning', 'title' => 'Daftar kendaraan belum dapat diperbarui.',
        'message' => 'Muat ulang halaman untuk melihat data terbaru.', 'urgent' => true,
    ]); ?>
    <a class="button button--secondary" href="/kendaraan">Muat Ulang</a>
</div>
<p id="vehicle-results-status" class="sr-only" role="status"></p>
<div id="vehicle-results" class="customer-results">
    <?php View::render('pages/vehicles-data', $listing); ?>
</div>
<?php
View::render('pages/vehicle-dialogs', compact('maximumYear'));
