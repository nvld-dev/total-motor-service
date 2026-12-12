<?php
declare(strict_types=1);

use App\Helpers\View;

View::render('components/page-header', [
    'title' => 'Transaksi Baru', 'description' => 'Pilih jenis transaksi.',
    'secondaryAction' => ['label' => 'Daftar Transaksi', 'href' => '/transaksi', 'icon' => 'arrow-left', 'variant' => 'secondary'],
]);
View::render('components/transaction-recovery', compact('accountId'));
?>
<div class="transaction-types">
    <section class="card transaction-panel">
        <h2>Servis</h2>
        <p>Pilih pelanggan dan kendaraan untuk mencatat jasa dan suku cadang.</p>
        <?php View::render('components/button', ['label' => 'Transaksi Servis', 'href' => '/transaksi/servis/baru', 'icon' => 'wrench']); ?>
    </section>
    <section class="card transaction-panel">
        <h2>Retail</h2>
        <p>Jual suku cadang tanpa pekerjaan servis. Kendaraan tidak diperlukan.</p>
        <?php View::render('components/button', ['label' => 'Transaksi Retail', 'href' => '/transaksi/retail/baru', 'icon' => 'package']); ?>
    </section>
</div>
