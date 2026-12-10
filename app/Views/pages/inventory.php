<?php
declare(strict_types=1);

use App\Helpers\View;

View::render('components/page-header', [
    'title' => 'Persediaan',
    'description' => 'Kelola stok dan pergerakan persediaan suku cadang.',
    'action' => ['label' => 'Stok Masuk', 'icon' => 'plus', 'controls' => ['open-dialog' => 'inventory-receipt-dialog']],
    'secondaryAction' => ['label' => 'Stok Keluar', 'variant' => 'secondary', 'controls' => ['open-dialog' => 'inventory-issue-dialog']],
]);
?>
<nav class="inventory-navigation" aria-label="Bagian persediaan">
    <a href="#ringkasan-stok">Ringkasan Stok</a>
    <a href="/persediaan" <?= $listing['batches'] ? '' : 'aria-current="page"' ?>>Mutasi Stok</a>
    <a href="/persediaan?tab=batch" <?= $listing['batches'] ? 'aria-current="page"' : '' ?>>Batch Persediaan</a>
</nav>
<div id="inventory-results" class="master-listing">
    <?php View::render('pages/inventory-data', $listing); ?>
</div>
<?php
View::render('pages/inventory-receipt');
View::render('pages/inventory-issue');
View::render('components/dialog', [
    'id' => 'inventory-detail-dialog', 'title' => 'Detail Persediaan',
    'body' => '<p class="field-error" data-inventory-detail-error role="alert" hidden></p><div data-inventory-detail aria-live="polite"></div>',
]);
