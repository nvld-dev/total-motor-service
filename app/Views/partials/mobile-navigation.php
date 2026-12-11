<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<nav class="bottom-navigation" aria-label="Navigasi cepat">
    <?php foreach ([
        'dashboard' => ['Beranda', 'house', 'Dashboard'],
        'transaksi' => ['Transaksi', 'receipt-text', 'Transaksi'],
        'transaksi-baru' => ['Baru', 'plus', 'Transaksi Baru'],
        'pengingat' => ['Pengingat', 'calendar-clock', 'Pengingat Servis'],
    ] as $key => [$label, $icon, $module]): ?>
        <?php
        $href = $navigationUrls[$key] ?? null;
        $tag = $href === null ? 'button' : 'a';
        ?>
        <<?= $tag ?> class="<?= $key === 'transaksi-baru' ? 'nav-new' : '' ?>"
            <?php if ($href === null): ?>type="button" data-module="<?= View::e($module) ?>" aria-haspopup="dialog"
            <?php else: ?>href="<?= View::e($href) ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>
                <?= $key === 'transaksi-baru' ? 'aria-label="Transaksi Baru"' : '' ?><?php endif; ?>>
            <span><?php View::icon($icon); ?></span> <?= View::e($label) ?>
        </<?= $tag ?>>
    <?php endforeach; ?>
    <button type="button" aria-haspopup="dialog" aria-controls="mobile-drawer" data-open-dialog="mobile-drawer"
        <?= in_array($active, ['dashboard', 'transaksi', 'transaksi-baru', 'pengingat'], true) ? '' : 'aria-current="page"' ?>>
        <?php View::icon('menu'); ?> Menu
    </button>
</nav>
