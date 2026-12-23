<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<nav class="bottom-navigation" aria-label="Navigasi cepat">
    <?php foreach ([
        'dashboard' => ['Beranda', 'house'],
        'transaksi' => ['Transaksi', 'receipt-text'],
        'transaksi-baru' => ['Baru', 'plus'],
        'pengingat' => ['Pengingat', 'calendar-clock'],
    ] as $key => [$label, $icon]): ?>
        <a class="<?= $key === 'transaksi-baru' ? 'nav-new' : '' ?>"
            href="<?= View::e($navigationUrls[$key]) ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>
            <?= $key === 'transaksi-baru' ? 'aria-label="Transaksi Baru"' : '' ?>>
            <span><?php View::icon($icon); ?></span> <?= View::e($label) ?>
        </a>
    <?php endforeach; ?>
    <button type="button" aria-haspopup="dialog" aria-controls="mobile-drawer" data-open-dialog="mobile-drawer"
        <?= in_array($active, ['dashboard', 'transaksi', 'transaksi-baru', 'pengingat'], true) ? '' : 'aria-current="page"' ?>>
        <?php View::icon('menu'); ?> Menu
    </button>
</nav>
