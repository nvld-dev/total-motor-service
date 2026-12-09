<?php
declare(strict_types=1);

use App\Helpers\View;
?>
<dialog id="mobile-drawer" class="mobile-drawer" aria-label="Menu aplikasi" data-overlay>
    <div class="drawer-header">
        <?php View::render('partials/wordmark', compact('appName')); ?>
        <?php View::render('components/button', ['label' => 'Tutup menu', 'icon' => 'x', 'variant' => 'icon', 'controls' => ['close-dialog' => ''], 'autofocus' => true]); ?>
    </div>
    <?php View::render('partials/module-navigation', compact('navigation', 'active', 'navigationUrls', 'csrfToken')); ?>
</dialog>
