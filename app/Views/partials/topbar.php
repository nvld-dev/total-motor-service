<?php
declare(strict_types=1);

use App\Helpers\View;

$isAuthenticated = isset($csrfToken);
preg_match('/\p{L}/u', $accountName, $initial);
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
        <?php View::render('partials/theme-toggle'); ?>
        <?php if (!$isAuthenticated): ?><?php View::render('components/dropdown', [
            'label' => 'Notifikasi', 'icon' => 'bell', 'iconOnly' => true,
            'heading' => 'Notifikasi demo', 'items' => $notifications,
        ]); ?><?php endif; ?>
        <span class="topbar-divider"></span>
        <?php View::render('components/dropdown', [
            'label' => $accountName, 'avatar' => $isAuthenticated ? strtoupper($initial[0] ?? 'A') : 'AD', 'heading' => $accountName,
            'items' => $isAuthenticated ? [
                ['text' => 'Keluar', 'icon' => 'log-out', 'dialog' => 'logout-confirmation', 'form' => 'logout-form'],
            ] : [
                ['text' => 'Akun demonstrasi'],
                ['text' => 'Keluar', 'icon' => 'log-out', 'module' => 'Keluar'],
            ],
        ]); ?>
    </div>
</header>
