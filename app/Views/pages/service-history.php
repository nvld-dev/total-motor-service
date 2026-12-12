<?php
declare(strict_types=1);

use App\Helpers\View;

View::render('components/page-header', [
    'title' => 'Riwayat Servis', 'description' => 'Telusuri servis kendaraan yang telah selesai.',
]);
?>
<div id="service-history-results" class="master-listing">
    <?php View::render('pages/service-history-data', $listing); ?>
</div>
