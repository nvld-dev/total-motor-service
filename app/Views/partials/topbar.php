<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<header class="topbar">
    <div class="topbar-start">
        <button type="button" class="button button--icon desktop-toggle" id="sidebar-toggle" aria-controls="desktop-sidebar" aria-expanded="true" aria-label="Ringkas sidebar">
            <?php View::icon('panel-left'); ?>
        </button>
        <div class="topbar-brand"><?php View::icon('wrench', 18); ?></div>
        <span class="topbar-divider"></span>
        <span class="topbar-title"><?= View::e($title) ?></span>
        <span class="topbar-title topbar-title--compact"><?= View::e($compactTitle) ?></span>
    </div>
    <div class="topbar-actions">
        <button type="button" class="button button--icon theme-toggle" id="theme-toggle" aria-label="Tema gelap" aria-pressed="false">
            <span class="theme-light"><?php View::icon('moon', 19); ?></span>
            <span class="theme-dark"><?php View::icon('sun', 19); ?></span>
        </button>
        <?php View::render('components/dropdown', [
            'label' => 'Notifikasi', 'icon' => 'bell', 'iconOnly' => true,
            'heading' => 'Notifikasi demo', 'items' => $notifications,
        ]); ?>
        <span class="topbar-divider"></span>
        <?php View::render('components/dropdown', [
            'label' => $accountName, 'avatar' => 'AD', 'heading' => $accountName,
            'items' => [
                ['text' => 'Akun demonstrasi'],
                ['text' => 'Keluar', 'icon' => 'log-out', 'module' => 'Keluar'],
            ],
        ]); ?>
    </div>
</header>
