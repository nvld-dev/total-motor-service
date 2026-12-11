<?php
declare(strict_types=1);

use App\Helpers\View;

View::render('components/page-header', [
    'title' => 'Transaksi', 'description' => 'Kelola transaksi servis dan lihat riwayat transaksi bengkel.',
    'action' => ['label' => 'Transaksi Baru', 'icon' => 'plus', 'href' => '/transaksi/servis/baru'],
]);
View::render('components/transaction-recovery', compact('accountId'));
?>
<div id="transaction-results" class="master-listing">
    <?php View::render('pages/transactions-data', $listing); ?>
</div>
