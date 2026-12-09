<?php
declare(strict_types=1);

use App\Helpers\View;

$add = [
    'label' => 'Tambah Suku Cadang', 'icon' => 'plus',
    'controls' => ['open-dialog' => 'sparepart-form-dialog', 'sparepart-action' => 'create'],
];
View::render('components/page-header', [
    'title' => 'Data Suku Cadang',
    'description' => 'Kelola informasi suku cadang bengkel.',
    'action' => $add,
]);
?>
<div id="sparepart-refresh-error" hidden>
    <?php View::render('components/alert', [
        'tone' => 'warning', 'title' => 'Daftar suku cadang belum dapat diperbarui.',
        'message' => 'Muat ulang halaman untuk melihat data terbaru.', 'urgent' => true,
    ]); ?>
    <a class="button button--secondary" href="/suku-cadang">Muat Ulang</a>
</div>
<p id="sparepart-results-status" class="sr-only" role="status"></p>
<div id="sparepart-results" class="customer-results">
    <?php View::render('pages/spareparts-data', $listing); ?>
</div>
<?php View::render('pages/sparepart-dialogs'); ?>
